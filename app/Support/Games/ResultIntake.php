<?php

namespace App\Support\Games;

use App\Games\GameRegistry;
use App\Games\Verdict;
use App\Models\Game;
use App\Models\GameAttempt;
use App\Models\GameAttemptTrace;
use App\Models\GameRoundSetup;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Takes the result of a run and decides whether to believe it.
 *
 * Reached with nothing but the run's token: no session, no sign-in. A run of a
 * minute and a half plus the time it took to load can outlast a session, and a
 * "page expired" at that moment would throw away a result somebody earned. The
 * token was handed to one browser, once, and that is the proof of whose run it
 * is.
 *
 * THE OFFICIAL RESULT IS WHAT THE BROWSER REPORTED. The server's own clock also
 * measures the run, but its measurement includes the loading and the countdown
 * and a few hundred milliseconds of network that differ from one phone to the
 * next; ranking by it would punish a cheap phone. So the server's clock is only
 * ever a fence: the reported time may not be longer than the time that really
 * passed, and may not be shorter than the stage can be driven.
 *
 * What is checked here is everything that can be checked without knowing which
 * game it is. What a believable RUN looks like is then the game's own question.
 */
class ResultIntake
{
    public const REASON_LATE = 'late';
    public const REASON_MALFORMED = 'malformed';
    public const REASON_FASTER_THAN_CLOCK = 'faster_than_clock';
    public const REASON_BELOW_FLOOR = 'below_floor';
    public const REASON_CHECK_FAILED = 'check_failed';

    /** No result can be larger than this: a day, in milliseconds. */
    private const LARGEST_RESULT = 86_400_000;

    public function __construct(private readonly AttemptLedger $ledger)
    {
    }

    /**
     * @param  array<string, mixed>  $payload  `result`, and whatever else the game's client sent
     *
     * @throws ResultRefused  when the token is unknown or its run is no longer running
     */
    public function finish(string $token, array $payload, CarbonInterface $now): FinishedAttempt
    {
        $now = CarbonImmutable::instance($now);

        $attempt = DB::transaction(function () use ($token, $payload, $now) {
            // Locked, so the same token arriving twice at once (a retry that
            // crossed with the answer to the first try) is taken exactly once.
            $attempt = $this->find($token, lock: true);

            if (! $attempt->isRunning()) {
                throw new ResultRefused(ResultRefused::SPENT, 'This run has already been recorded.');
            }

            $elapsed = $attempt->elapsedMsAt($now);

            // Out of time. Not a rejection: nothing was claimed in time to reject.
            if ($attempt->hasRunOut($now)) {
                $attempt->forceFill([
                    'status' => GameAttempt::STATUS_EXPIRED,
                    'finished_at' => $now,
                    'server_elapsed_ms' => $elapsed,
                ])->save();

                return $attempt;
            }

            $verdict = $this->judge($attempt, $payload, $elapsed, $now);
            $result = self::wholeNumber($payload['result'] ?? null);

            $attempt->forceFill([
                'status' => GameAttempt::STATUS_FINISHED,
                'finished_at' => $now,
                'server_elapsed_ms' => $elapsed,
                'result_value' => $result,
                'splits' => self::splits($payload['splits'] ?? null),
                'verdict' => $verdict->status,
                'verdict_reasons' => $verdict->reasons === [] ? null : $verdict->reasons,
            ])->save();

            // Kept whatever the verdict. A rejected run is exactly the one
            // somebody will want to look at again.
            if (is_array($payload['trace'] ?? null)) {
                GameAttemptTrace::updateOrCreate(
                    ['game_attempt_id' => $attempt->getKey()],
                    ['trace' => $payload['trace']],
                );
            }

            return $attempt;
        });

        return $this->describe($attempt);
    }

    /**
     * The player gave up, restarted or left the page.
     *
     * The run was spent when it started, so this takes nothing from them. It
     * only frees them to start their next one without waiting for this one's
     * time to run out.
     *
     * @throws ResultRefused  when the token is unknown
     */
    public function abandon(string $token, CarbonInterface $now): GameAttempt
    {
        return DB::transaction(function () use ($token, $now) {
            $attempt = $this->find($token, lock: true);

            if ($attempt->isRunning()) {
                $attempt->forceFill([
                    'status' => $attempt->hasRunOut($now) ? GameAttempt::STATUS_EXPIRED : GameAttempt::STATUS_ABANDONED,
                    'finished_at' => $now,
                    'server_elapsed_ms' => $attempt->elapsedMsAt($now),
                ])->save();
            }

            return $attempt;
        });
    }

    /* ---------------------------------------------------------------------
     | Judging
     * ------------------------------------------------------------------ */

    /**
     * The platform's own checks in order, then the game's.
     *
     * The first thing that fails is the verdict; nothing after it is asked.
     */
    private function judge(GameAttempt $attempt, array $payload, int $elapsed, CarbonImmutable $now): Verdict
    {
        $round = $attempt->round;
        $game = $attempt->game;

        // After the round, plus the few seconds a result may take to arrive.
        // Only reachable when a round was cut short: a run's own deadline
        // otherwise falls inside its round.
        $lastMoment = CarbonImmutable::instance($round->ends_at)->addSeconds(GameSettings::networkGraceSeconds());

        if ($now->greaterThan($lastMoment)) {
            return Verdict::rejected(self::REASON_LATE);
        }

        $result = self::wholeNumber($payload['result'] ?? null);

        if ($result === null) {
            return Verdict::rejected(self::REASON_MALFORMED);
        }

        $setup = GameRoundSetup::query()
            ->where('game_round_id', $round->getKey())
            ->where('game_id', $game->getKey())
            ->first();

        if ($setup === null) {
            return Verdict::rejected(self::REASON_CHECK_FAILED);
        }

        /*
         | The two fences, for a game whose result is a time. A game scored in
         | points has neither: a score is not bounded by how long it took, and
         | what a believable one looks like is entirely that game's to say.
         */
        if ($game->result_kind === Game::TIME_ASC) {
            // A time longer than the time that really passed can only come from
            // a clock that was slowed down.
            if ($result > $elapsed + GameSettings::timeToleranceMs()) {
                return Verdict::rejected(self::REASON_FASTER_THAN_CLOCK);
            }

            if ($result < (int) $setup->floor_value) {
                return Verdict::rejected(self::REASON_BELOW_FLOOR);
            }
        }

        try {
            return GameRegistry::for($game)->verify($setup->toRoundSetup(), $payload, $elapsed);
        } catch (Throwable $exception) {
            // A game's check that falls over has not vouched for the run. It is
            // reported, because it is a fault of ours and not of the player.
            report($exception);

            return Verdict::rejected(self::REASON_CHECK_FAILED);
        }
    }

    /* ---------------------------------------------------------------------
     | Telling the player
     * ------------------------------------------------------------------ */

    /** How a run that has just ended stands, for the screen that follows it. */
    public function describe(GameAttempt $attempt): FinishedAttempt
    {
        $attempt->loadMissing(['round', 'game', 'player', 'challenge']);

        $left = max(0, (int) $attempt->challenge->attempts_per_round
            - $this->ledger->usedBy($attempt->player, $attempt->round, $attempt->game));

        if (! $attempt->counts()) {
            return new FinishedAttempt($attempt, false, null, false, null, $left);
        }

        $best = $this->ledger->bestOf($attempt->player, $attempt->round, $attempt->game);
        $bestValue = $best?->result_value ?? $attempt->result_value;

        return new FinishedAttempt(
            $attempt,
            true,
            $this->ledger->placeOf($bestValue, $attempt->round, $attempt->game, $attempt->player),
            $best?->is($attempt) ?? true,
            $bestValue,
            $left,
        );
    }

    /* ---------------------------------------------------------------------
     | Reading
     * ------------------------------------------------------------------ */

    private function find(string $token, bool $lock = false): GameAttempt
    {
        // A token is 64 letters and digits. Anything else was never one of ours
        // and is not worth a query.
        if (! preg_match('/^[A-Za-z0-9]{64}$/', $token)) {
            throw new ResultRefused(ResultRefused::UNKNOWN, 'This run is not known.');
        }

        $attempt = GameAttempt::query()
            ->where('token_hash', GameAttempt::hashToken($token))
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->first();

        if ($attempt === null) {
            throw new ResultRefused(ResultRefused::UNKNOWN, 'This run is not known.');
        }

        return $attempt;
    }

    /** A whole number of at least 1, or null for anything else at all. */
    private static function wholeNumber(mixed $value): ?int
    {
        if (is_string($value) && preg_match('/^\d{1,9}$/', $value)) {
            $value = (int) $value;
        }

        if (! is_int($value) || $value < 1 || $value > self::LARGEST_RESULT) {
            return null;
        }

        return $value;
    }

    /**
     * Sector times as they are stored: a short list of whole numbers, or nothing.
     *
     * @return array<int, int>|null
     */
    private static function splits(mixed $splits): ?array
    {
        if (! is_array($splits) || $splits === [] || count($splits) > 32) {
            return null;
        }

        $clean = [];

        foreach ($splits as $split) {
            if (($split = self::wholeNumber($split)) === null) {
                return null;
            }

            $clean[] = $split;
        }

        return $clean;
    }
}
