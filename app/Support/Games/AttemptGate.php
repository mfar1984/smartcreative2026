<?php

namespace App\Support\Games;

use App\Models\Game;
use App\Models\GameAttempt;
use App\Models\GameChallenge;
use App\Models\GamePlayer;
use App\Models\GameRound;
use App\Models\GameRoundSetup;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Decides whether a player may start a run, and hands one out.
 *
 * Six questions, asked in a fixed order, and the first one that fails is the
 * answer the player is given. The order matters to them: somebody who is out of
 * runs in a challenge that is also paused should be told it is paused, because
 * that is the thing that is true for everybody at the booth.
 *
 * A RUN IS SPENT THE MOMENT IT IS HANDED OUT. The row is written here, before
 * the player has turned a wheel, and nothing that happens afterwards takes it
 * back. A limit that was only counted when a result arrived would not be a
 * limit: closing the tab on a bad run would be a free retry.
 */
class AttemptGate
{
    /**
     * Seconds allowed on top of a run's own time limit before it is given up on.
     *
     * For the scene to load and the countdown to run. A challenge's run limit is
     * this much shorter than its entry cut-off (GameChallenge::runLimitMs), so a
     * run handed out in the last second entries are open has a deadline that
     * still falls on or before the end of its round.
     */
    public const LOAD_ALLOWANCE_SECONDS = 20;

    public function __construct(
        private readonly AttemptLedger $ledger,
        private readonly RoundSettler $settler,
    ) {
    }

    /**
     * @throws AttemptRefused
     */
    public function start(GamePlayer $player, GameChallenge $challenge, Game $game, Request $request): StartedAttempt
    {
        $now = CarbonImmutable::instance(now());

        /*
         | Before anything is asked: rank any round that has ended. Somebody
         | pressing Start in a new round is very often the first request since
         | the last one finished, and nothing else on this hosting will do it.
         | It also closes a challenge whose window is over, so the answer below
         | is "finished" and not "the last round has ended" for ever.
         */
        $this->settler->settleDueQuietly($challenge, $now);

        // 1. The module is on and the challenge is open.
        $this->mustBeOpen($challenge);

        // 2. The clock is inside a round.
        $moment = $this->mustBeLive($challenge, $now);

        // 3. That round is still taking entries.
        if (! $moment->entriesOpen) {
            throw self::entriesClosed($moment);
        }

        // 4. The player may play, and has joined.
        $this->mustBeAllowed($player, $challenge);

        [$round, $setup] = $this->whatIsPlayed($challenge, $game, $moment);

        try {
            $outcome = DB::transaction(function () use ($player, $challenge, $game, $request, $now, $moment, $round, $setup) {
                /*
                 | The lock. Everything below reads this player's runs and then
                 | writes one, and two tabs pressing Start in the same instant
                 | would otherwise both read "two used" and both write a third.
                 | Holding the player's own row makes the second wait for the
                 | first to finish, and then it reads three.
                 */
                $locked = GamePlayer::query()->whereKey($player->getKey())->lockForUpdate()->first();

                // Asked again of the row just read: a ban made a moment ago holds.
                if ($locked === null || $locked->isBanned() || $locked->isAnonymised()) {
                    return self::banned();
                }

                // 5. No run of theirs is still in progress.
                if (($inProgress = $this->runInProgress($player, $now)) !== null) {
                    return new AttemptRefused(
                        AttemptRefused::IN_PROGRESS,
                        sprintf(
                            'You already have a run in progress. Finish it first; if it was on another screen, it runs out at %s.',
                            self::clock($inProgress->deadline_at, withSeconds: true),
                        ),
                        $inProgress->deadline_at,
                    );
                }

                // 6. They have runs left in this round.
                $used = $this->ledger->usedBy($player, $round, $game);
                $allowed = (int) $challenge->attempts_per_round;

                if ($used >= $allowed) {
                    return self::noneLeft($allowed, $moment);
                }

                $token = Str::random(64);

                $attempt = GameAttempt::create([
                    'game_challenge_id' => $challenge->getKey(),
                    'game_round_id' => $round->getKey(),
                    'game_id' => $game->getKey(),
                    'game_player_id' => $player->getKey(),
                    'sequence' => $this->ledger->nextSequence($player, $round, $game),
                    'token_hash' => GameAttempt::hashToken($token),
                    'status' => GameAttempt::STATUS_RUNNING,
                    'started_at' => $now,
                    'deadline_at' => $now
                        ->addMilliseconds((int) $setup->limit_value)
                        ->addSeconds(self::LOAD_ALLOWANCE_SECONDS),
                    'ip_address' => $request->ip(),
                    'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
                ]);

                return new StartedAttempt($attempt, $token, $setup, $moment, $allowed - $used - 1);
            });
        } catch (UniqueConstraintViolationException) {
            /*
             | The second net. If the lock above were ever lost (a replica, a
             | database that ignores it) two starts would both be writing the
             | same run number for the same player in the same round, and the
             | unique index lets exactly one of them through.
             */
            throw new AttemptRefused(
                AttemptRefused::BUSY,
                'Another run was started for you at the same moment. Finish that one first.',
            );
        }

        // Thrown out here, not inside: a refusal must not undo the tidying of
        // runs that had timed out, which happened in the same transaction.
        if ($outcome instanceof AttemptRefused) {
            throw $outcome;
        }

        return $outcome;
    }

    /**
     * What stands between this player and a run right now, or null for nothing.
     *
     * The same questions as start(), asked without spending anything, so a page
     * can say "Play" or say why not before the button is pressed. It is a
     * courtesy, never the check: start() asks them all again.
     */
    public function refusalFor(GamePlayer $player, GameChallenge $challenge, Game $game, ?CarbonInterface $now = null): ?AttemptRefused
    {
        $now = CarbonImmutable::instance($now ?? now());

        try {
            $this->mustBeOpen($challenge);
            $moment = $this->mustBeLive($challenge, $now);

            if (! $moment->entriesOpen) {
                return self::entriesClosed($moment);
            }

            $this->mustBeAllowed($player, $challenge);

            [$round] = $this->whatIsPlayed($challenge, $game, $moment);
        } catch (AttemptRefused $refused) {
            return $refused;
        }

        $allowed = (int) $challenge->attempts_per_round;

        if ($this->ledger->usedBy($player, $round, $game) >= $allowed) {
            return self::noneLeft($allowed, $moment);
        }

        return null;
    }

    /* ---------------------------------------------------------------------
     | The questions
     * ------------------------------------------------------------------ */

    private function mustBeOpen(GameChallenge $challenge): void
    {
        if (! GameSettings::enabled()) {
            throw new AttemptRefused(AttemptRefused::SWITCHED_OFF, 'Games are switched off at the moment.');
        }

        if ($challenge->isPaused()) {
            throw new AttemptRefused(
                AttemptRefused::PAUSED,
                'This challenge is paused for the moment. Nobody can start a run until the staff resume it.',
            );
        }

        if (! $challenge->isOpen()) {
            throw new AttemptRefused(AttemptRefused::CLOSED, 'This challenge has finished. Thank you for playing.');
        }
    }

    private function mustBeLive(GameChallenge $challenge, CarbonInterface $now): RoundMoment
    {
        $moment = RoundClock::at($challenge, $now);

        if ($moment->isBefore()) {
            throw new AttemptRefused(
                AttemptRefused::NOT_STARTED,
                $moment->nextRoundAt !== null
                    ? sprintf('This challenge has not started yet. The first round begins at %s.', self::clock($moment->nextRoundAt))
                    : 'This challenge has not started yet.',
                $moment->nextRoundAt,
            );
        }

        if (! $moment->isLive()) {
            throw new AttemptRefused(AttemptRefused::OVER, 'The last round has ended. Thank you for playing.');
        }

        return $moment;
    }

    private function mustBeAllowed(GamePlayer $player, GameChallenge $challenge): void
    {
        if ($player->isBanned() || $player->isAnonymised()) {
            throw self::banned();
        }

        if (! $player->hasJoined($challenge)) {
            throw new AttemptRefused(
                AttemptRefused::NOT_JOINED,
                'Join this challenge before playing. It takes one tick on the challenge page.',
            );
        }
    }

    /**
     * The round the clock is in, and what this game plays in it.
     *
     * @return array{0: GameRound, 1: GameRoundSetup}
     */
    private function whatIsPlayed(GameChallenge $challenge, Game $game, RoundMoment $moment): array
    {
        $round = $challenge->rounds()->where('sequence', $moment->sequence)->first();

        $setup = $round === null ? null : GameRoundSetup::query()
            ->where('game_round_id', $round->getKey())
            ->where('game_id', $game->getKey())
            ->first();

        if ($round === null || $setup === null || ! $game->is_active) {
            throw new AttemptRefused(AttemptRefused::NOT_PLAYED, 'This game is not being played in this round.');
        }

        return [$round, $setup];
    }

    /**
     * The player's run that is still in progress, if there is one.
     *
     * Any that have passed their deadline are closed off as expired on the way:
     * nothing else on this hosting will ever come along to do it.
     */
    private function runInProgress(GamePlayer $player, CarbonInterface $now): ?GameAttempt
    {
        $live = null;

        $running = GameAttempt::query()
            ->where('game_player_id', $player->getKey())
            ->where('status', GameAttempt::STATUS_RUNNING)
            ->orderBy('id')
            ->get();

        foreach ($running as $attempt) {
            if ($attempt->hasRunOut($now)) {
                $attempt->forceFill(['status' => GameAttempt::STATUS_EXPIRED])->save();
            } else {
                $live = $attempt;
            }
        }

        return $live;
    }

    private static function entriesClosed(RoundMoment $moment): AttemptRefused
    {
        return new AttemptRefused(
            AttemptRefused::ENTRIES_CLOSED,
            $moment->nextRoundAt !== null
                ? sprintf('Entries for this round have closed. The next round begins at %s.', self::clock($moment->nextRoundAt))
                : 'Entries for the last round have closed.',
            $moment->nextRoundAt,
        );
    }

    private static function noneLeft(int $allowed, RoundMoment $moment): AttemptRefused
    {
        return new AttemptRefused(
            AttemptRefused::NONE_LEFT,
            sprintf(
                'You have used %s in this round. %s',
                $allowed === 1 ? 'your one run' : sprintf('all %d of your runs', $allowed),
                $moment->nextRoundAt !== null
                    ? sprintf('The next round begins at %s, with a fresh set.', self::clock($moment->nextRoundAt))
                    : 'This was the last round.',
            ),
            $moment->nextRoundAt,
        );
    }

    private static function banned(): AttemptRefused
    {
        return new AttemptRefused(
            AttemptRefused::BANNED,
            'This player may no longer take part. If you think that is a mistake, speak to the staff at the booth.',
        );
    }

    /** A time on the office clock, the way the rest of the site writes one. */
    private static function clock(CarbonInterface $moment, bool $withSeconds = false): string
    {
        return LocalTime::format($moment, $withSeconds ? 'g:i:s a' : LocalTime::timeFormat());
    }
}
