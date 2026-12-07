<?php

namespace App\Support\Games;

use App\Models\GameAttempt;
use App\Models\GameChallenge;
use App\Models\GameRound;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * Staff striking a result out, and putting one back.
 *
 * A struck-out result is on no board and earns nothing, but the run is still
 * there, still with its recording, and still counts against the limit of the
 * round it was started in: voiding takes a result away, it does not hand the
 * attempt back.
 *
 * If the round has already been settled, it is worked out again in the same
 * transaction as the change, so there is never a moment when the result is gone
 * and its points are not. A round still being played needs nothing done: its
 * board is read from the runs and is right the next time anybody looks.
 */
class ResultVoider
{
    public function __construct(private readonly RoundSettler $settler)
    {
    }

    /**
     * @return bool  whether a settled round was worked out again
     *
     * @throws VoidRefused
     */
    public function void(GameAttempt $attempt, User $by, string $reason, DateTimeInterface $now): bool
    {
        return DB::transaction(function () use ($attempt, $by, $reason, $now) {
            $locked = GameAttempt::query()->whereKey($attempt->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->isVoided()) {
                throw new VoidRefused('That result has already been voided.');
            }

            if (! $locked->counts()) {
                throw new VoidRefused('Only a result that is on the board can be voided. That run did not count to begin with.');
            }

            $this->mustNotBeConfirmed($locked);

            $locked->forceFill([
                'voided_at' => $now,
                'voided_by' => $by->getKey(),
                'void_reason' => $reason,
            ])->save();

            $attempt->setRawAttributes($locked->getAttributes(), true);

            return $this->settler->resettle($locked->round);
        });
    }

    /**
     * @return bool  whether a settled round was worked out again
     *
     * @throws VoidRefused
     */
    public function restore(GameAttempt $attempt): bool
    {
        return DB::transaction(function () use ($attempt) {
            $locked = GameAttempt::query()->whereKey($attempt->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->isVoided()) {
                throw new VoidRefused('That result is not voided.');
            }

            $this->mustNotBeConfirmed($locked);

            $locked->forceFill([
                'voided_at' => null,
                'voided_by' => null,
                'void_reason' => null,
            ])->save();

            $attempt->setRawAttributes($locked->getAttributes(), true);

            return $this->settler->resettle($locked->round);
        });
    }

    /**
     * Refuse while the prizes this result could change are on record.
     *
     * The round's winners, because the result decides who is in them; the
     * overall winners, because it is in the totals. Both rows are locked, so a
     * confirmation cannot land between this check and the change.
     *
     * @throws VoidRefused
     */
    private function mustNotBeConfirmed(GameAttempt $attempt): void
    {
        $round = GameRound::query()->whereKey($attempt->game_round_id)->lockForUpdate()->first();

        if ($round?->winnersConfirmed()) {
            throw new VoidRefused(sprintf(
                'Round %d\'s winners have been confirmed, so its results are locked. Withdraw the confirmation on the Winners screen, make the correction, then confirm again.',
                $round->sequence,
            ));
        }

        $challenge = GameChallenge::query()->whereKey($attempt->game_challenge_id)->lockForUpdate()->first();

        if ($challenge?->overallConfirmed()) {
            throw new VoidRefused('The overall winners of this challenge have been confirmed, so its results are locked. Withdraw that confirmation on the Winners screen, make the correction, then confirm again.');
        }
    }
}
