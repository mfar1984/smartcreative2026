<?php

namespace App\Support\Games;

use App\Games\GameRegistry;
use App\Models\GameChallenge;
use App\Models\GameRound;
use App\Models\GameRoundSetup;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * Every change of a challenge's state: open, pause, resume, extend, close.
 *
 * Opening is the one that does real work. It writes every round of the window,
 * and for every round what each game will play in it, in one transaction: a
 * challenge is never open with half a timetable.
 *
 * Nothing here decides which round is current. Rounds are rows so staff can read
 * the day's timetable and so results have something to belong to; the current
 * one is RoundClock's answer, from the time.
 *
 * Each method refuses with a ChallengeNotReady carrying a sentence for the
 * screen, rather than returning false and leaving the caller to guess why.
 */
final class ChallengeOpener
{
    /**
     * draft → open.
     */
    public static function open(GameChallenge $challenge, DateTimeInterface $now): void
    {
        if (! $challenge->isDraft()) {
            throw new ChallengeNotReady(sprintf('Only a draft can be opened, and this challenge is %s.', strtolower($challenge->statusLabel())));
        }

        $challenge->load('games');

        foreach (ChallengeReadiness::check($challenge, $now) as $item) {
            if (! $item['ok']) {
                throw new ChallengeNotReady('It cannot be opened yet. ' . $item['detail']);
            }
        }

        DB::transaction(function () use ($challenge, $now) {
            self::writeRounds($challenge, 1);

            $challenge->update([
                'status' => GameChallenge::STATUS_OPEN,
                'opened_at' => $now,
            ]);
        });
    }

    /**
     * open → paused. No new runs; runs already started may finish. The round
     * clock keeps going: a pause is not a stoppage of time.
     */
    public static function pause(GameChallenge $challenge): void
    {
        if (! $challenge->isOpen()) {
            throw new ChallengeNotReady('Only an open challenge can be paused.');
        }

        $challenge->update(['status' => GameChallenge::STATUS_PAUSED]);
    }

    public static function resume(GameChallenge $challenge): void
    {
        if (! $challenge->isPaused()) {
            throw new ChallengeNotReady('Only a paused challenge can be resumed.');
        }

        $challenge->update(['status' => GameChallenge::STATUS_OPEN]);
    }

    /**
     * Move the end later by whole rounds, adding them to the timetable.
     *
     * Whole rounds only: an end moved by anything else would leave a last round
     * shorter than the others, with the same prize for less time to win it.
     */
    public static function extend(GameChallenge $challenge, int $rounds): void
    {
        if (! $challenge->isRunning()) {
            throw new ChallengeNotReady('Only a challenge that is open or paused can be extended.');
        }

        if ($rounds < 1 || $rounds > 48) {
            throw new ChallengeNotReady('Extend by between 1 and 48 rounds.');
        }

        DB::transaction(function () use ($challenge, $rounds) {
            $from = $challenge->roundCount() + 1;

            $challenge->update([
                'ends_at' => CarbonImmutable::instance($challenge->ends_at)->addSeconds($rounds * $challenge->roundSeconds()),
            ]);

            self::writeRounds($challenge, $from);
        });
    }

    /**
     * Throw the timetable away and write it again.
     *
     * For a challenge that is already open and has had its start, its round
     * length or its games changed before anybody played. Refused once a run has
     * been recorded, because that run belongs to a round this would delete.
     */
    public static function rebuild(GameChallenge $challenge): void
    {
        if (! $challenge->isRunning()) {
            return;
        }

        if ($challenge->hasAttempts()) {
            throw new ChallengeNotReady('Runs have been recorded, so the rounds can no longer be rebuilt.');
        }

        DB::transaction(function () use ($challenge) {
            $challenge->rounds()->delete();
            $challenge->unsetRelation('rounds');
            $challenge->load('games');

            self::writeRounds($challenge, 1);
        });
    }

    /**
     * → closed, by staff, before the window has run out.
     *
     * The round in progress ends now; rounds that had not started are removed,
     * since nobody played them and an empty round would otherwise sit in the
     * timetable looking as if it had been lost. Closed is final: the results are
     * what the prizes are given on.
     *
     * Every round that has ended is then settled on the spot, the one just cut
     * short included, without waiting out the grace a result is normally given
     * to arrive. Closed has to mean final in the same breath; a run still out on
     * the road at that moment is lost with the round.
     */
    public static function close(GameChallenge $challenge, DateTimeInterface $now): void
    {
        if ($challenge->isClosed()) {
            throw new ChallengeNotReady('This challenge is already closed.');
        }

        DB::transaction(function () use ($challenge, $now) {
            if ($challenge->isRunning()) {
                $moment = RoundClock::at($challenge, $now);

                if ($moment->isBefore()) {
                    $challenge->rounds()->delete();
                } elseif ($moment->isLive()) {
                    $challenge->rounds()->where('sequence', '>', $moment->sequence)->delete();

                    $current = $challenge->rounds()->where('sequence', $moment->sequence)->first();

                    if ($current !== null) {
                        $current->update([
                            'ends_at' => $now,
                            'entries_close_at' => min($current->entries_close_at, CarbonImmutable::instance($now)),
                        ]);
                    }
                }
            }

            $challenge->update([
                'status' => GameChallenge::STATUS_CLOSED,
                'closed_at' => $now,
            ]);

            app(RoundSettler::class)->settleEnded($challenge, $now);
        });
    }

    /**
     * Write the rounds from `$from` to the end of the window, with a setup for
     * every game in each.
     *
     * Each game is told what it set up for the round before, so it can avoid
     * repeating itself. For rounds added to a challenge already running, that is
     * read back from the last round already there.
     */
    private static function writeRounds(GameChallenge $challenge, int $from): void
    {
        $games = $challenge->games()->get();
        $previous = [];

        if ($from > 1) {
            $last = $challenge->rounds()->where('sequence', $from - 1)->with('setups')->first();

            foreach ($last?->setups ?? [] as $setup) {
                $previous[$setup->game_id] = $setup->setup;
            }
        }

        foreach (RoundClock::timetable($challenge) as $row) {
            if ($row['sequence'] < $from) {
                continue;
            }

            $round = GameRound::create([
                'game_challenge_id' => $challenge->id,
                'sequence' => $row['sequence'],
                'starts_at' => $row['starts_at'],
                'ends_at' => $row['ends_at'],
                'entries_close_at' => $row['entries_close_at'],
            ]);

            foreach ($games as $game) {
                $made = GameRegistry::for($game)->setupFor(
                    $challenge,
                    $row['sequence'],
                    $game->pivot->options ?? [],
                    $previous[$game->id] ?? null,
                );

                GameRoundSetup::create([
                    'game_round_id' => $round->id,
                    'game_id' => $game->id,
                    'setup' => $made->setup,
                    'floor_value' => $made->floorValue,
                    'limit_value' => $made->limitValue,
                ]);

                $previous[$game->id] = $made->setup;
            }
        }
    }
}
