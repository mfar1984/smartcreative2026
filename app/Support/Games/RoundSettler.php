<?php

namespace App\Support\Games;

use App\Models\Game;
use App\Models\GameAttempt;
use App\Models\GameChallenge;
use App\Models\GamePlayer;
use App\Models\GameRound;
use App\Models\GameRoundResult;
use App\Models\GameRoundSetup;
use App\Services\AdminLogger;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Turns a round that has ended into places and points.
 *
 * NOTHING RUNS THIS ON A TIMER. This hosting has no scheduled task and no
 * worker, so a round is settled by whichever ordinary request touches its
 * challenge first after it has ended: a player pressing Start in the next round,
 * somebody opening the challenge page, a staff member looking at the board. The
 * question "is anything due?" is one indexed query and is asked on all of them;
 * the work itself happens once per round.
 *
 * A round is due when it ended more than the network grace ago. That is the same
 * grace ResultIntake allows a result to arrive in, so by the time a round is
 * ranked no result that would be believed can still be on its way.
 *
 * Settling a round, in order:
 *
 *   1. lock the round and look again; if somebody else settled it, stop
 *   2. close off any run still marked as running: nothing will come of it now
 *   3. for each game, take every player's best result that stands, in order
 *   4. number them 1, 2, 3 with no shared places, and price each place
 *   5. write the rows, and stamp the round as settled
 *   6. if that was the last round and the window is over, close the challenge
 */
class RoundSettler
{
    /**
     * Settle every round of the challenge that is due, oldest first.
     *
     * @return int  how many rounds this call settled
     */
    public function settleDue(GameChallenge $challenge, DateTimeInterface $now): int
    {
        if (! $challenge->exists || ! $challenge->isRunning()) {
            return 0;
        }

        $now = CarbonImmutable::instance($now);

        return $this->settle($challenge, $now, $now->subSeconds(GameSettings::networkGraceSeconds()), strictlyBefore: true);
    }

    /**
     * The same, for the paths a player is on.
     *
     * A fault in working out round 2 must not be what stops somebody starting a
     * run in round 3, or reading the challenge page. It is reported, the round
     * stays unsettled, and the next staff screen that looks will show the fault.
     */
    public function settleDueQuietly(GameChallenge $challenge, DateTimeInterface $now): int
    {
        try {
            return $this->settleDue($challenge, $now);
        } catch (Throwable $exception) {
            report($exception);

            return 0;
        }
    }

    /**
     * Settle every round that has ended by now, without waiting out the grace.
     *
     * For a challenge being closed by staff: the round in progress was ended on
     * the spot, and "closed" has to mean its results are final in the same
     * breath. Runs still out on the road at that moment are lost with it.
     */
    public function settleEnded(GameChallenge $challenge, DateTimeInterface $now): int
    {
        if (! $challenge->exists) {
            return 0;
        }

        $now = CarbonImmutable::instance($now);

        return $this->settle($challenge, $now, $now, strictlyBefore: false);
    }

    /**
     * Work a settled round out again, after a result in it was struck out or put
     * back, or a player in it was banned or let back in.
     *
     * Its rows are removed and written afresh, in one transaction. No other
     * round is read or touched. A round that has not been settled yet has
     * nothing to redo: its board is read live from the runs.
     */
    public function resettle(GameRound $round): bool
    {
        return DB::transaction(function () use ($round) {
            $locked = GameRound::query()->whereKey($round->getKey())->lockForUpdate()->first();

            if ($locked === null || ! $locked->isSettled()) {
                return false;
            }

            GameRoundResult::query()->where('game_round_id', $locked->getKey())->delete();

            $this->writeResults($locked);

            return true;
        });
    }

    /**
     * Work out again every settled round this player has a result in.
     *
     * For a ban, which takes them out of rounds already ranked, and for a ban
     * lifted, which puts them back.
     *
     * @return int  how many rounds were worked out again
     */
    public function resettleFor(GamePlayer $player): int
    {
        $rounds = GameRound::query()
            ->whereNotNull('settled_at')
            ->whereIn('id', GameAttempt::query()
                ->where('game_player_id', $player->getKey())
                ->counted()
                ->select('game_round_id'))
            ->orderBy('id')
            ->get();

        $done = 0;

        foreach ($rounds as $round) {
            $done += $this->resettle($round) ? 1 : 0;
        }

        return $done;
    }

    /* ---------------------------------------------------------------------
     | The work
     * ------------------------------------------------------------------ */

    private function settle(GameChallenge $challenge, CarbonImmutable $now, CarbonImmutable $endedBy, bool $strictlyBefore): int
    {
        // The cheap question, asked on every request that comes this way. It
        // uses the index on (challenge, settled_at, ends_at) and nearly always
        // answers with nothing.
        $due = GameRound::query()
            ->where('game_challenge_id', $challenge->getKey())
            ->whereNull('settled_at')
            ->where('ends_at', $strictlyBefore ? '<' : '<=', $endedBy)
            ->orderBy('sequence')
            ->pluck('id');

        $settled = 0;

        foreach ($due as $roundId) {
            $settled += $this->settleRound((int) $roundId, $now) ? 1 : 0;
        }

        if ($settled > 0) {
            $this->closeIfOver($challenge, $now);
        }

        return $settled;
    }

    private function settleRound(int $roundId, CarbonImmutable $now): bool
    {
        try {
            return DB::transaction(function () use ($roundId, $now) {
                // 1. The lock. A second request arriving now waits here, and
                //    when it is let through it reads a round already settled.
                $round = GameRound::query()->whereKey($roundId)->lockForUpdate()->first();

                if ($round === null || $round->isSettled()) {
                    return false;
                }

                // 2. A run still "running" in a round that is over was never
                //    heard from again.
                GameAttempt::query()
                    ->where('game_round_id', $round->getKey())
                    ->where('status', GameAttempt::STATUS_RUNNING)
                    ->update(['status' => GameAttempt::STATUS_EXPIRED]);

                // 3, 4, 5.
                $this->writeResults($round);

                $round->forceFill(['settled_at' => $now])->save();

                return true;
            });
        } catch (UniqueConstraintViolationException) {
            /*
             | The second net. Where the lock above is not honoured, two requests
             | can both be writing this round's rows; the unique index lets one
             | finish and stops the other here, with everything it wrote undone.
             | One set of results either way.
             */
            return false;
        }
    }

    /** Rank each game of the round and write one row per player. */
    private function writeResults(GameRound $round): void
    {
        $round->loadMissing('challenge');

        $points = PointsTable::of($round->challenge);

        $games = Game::query()
            ->whereIn('id', GameRoundSetup::query()->where('game_round_id', $round->getKey())->select('game_id'))
            ->orderBy('id')
            ->get();

        foreach ($games as $game) {
            $rows = [];

            foreach (RoundStandings::of($round, $game) as $index => $attempt) {
                $rank = $index + 1;

                $rows[] = [
                    'game_challenge_id' => $round->game_challenge_id,
                    'game_round_id' => $round->getKey(),
                    'game_id' => $game->getKey(),
                    'game_player_id' => $attempt->game_player_id,
                    'game_attempt_id' => $attempt->getKey(),
                    'best_value' => $attempt->result_value,
                    'achieved_at' => $attempt->finished_at->format('Y-m-d H:i:s.v'),
                    'rank' => $rank,
                    'points' => $points->award($rank),
                ];
            }

            foreach (array_chunk($rows, 200) as $chunk) {
                GameRoundResult::query()->insert($chunk);
            }
        }
    }

    /**
     * 6. A challenge whose window is over and whose every round is settled has
     *    nothing left to happen in it. It closes itself, so the results become
     *    final without anybody having to remember to press a button.
     */
    private function closeIfOver(GameChallenge $challenge, CarbonInterface $now): void
    {
        if (! $challenge->isRunning() || ! RoundClock::at($challenge, $now)->isAfter()) {
            return;
        }

        $unsettled = GameRound::query()
            ->where('game_challenge_id', $challenge->getKey())
            ->whereNull('settled_at')
            ->exists();

        if ($unsettled) {
            return;
        }

        // Only from open or paused, and only once: a second request that got
        // here at the same moment changes no row and writes no log line.
        $closed = GameChallenge::query()
            ->whereKey($challenge->getKey())
            ->running()
            ->update(['status' => GameChallenge::STATUS_CLOSED, 'closed_at' => $now]);

        $challenge->refresh();

        if ($closed > 0) {
            AdminLogger::activity(
                'games.challenges.close',
                sprintf('The challenge "%s" closed itself: its window is over and its last round has been settled.', $challenge->name),
                actorLabel: 'Games (automatic)',
            );
        }
    }
}
