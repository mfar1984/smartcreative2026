<?php

namespace App\Support\Games;

use App\Models\GameAttempt;

/**
 * A run that has ended, and what its player is told about it.
 *
 * Deliberately holds no reason. Why a result did not count is on the attempt,
 * for staff; none of it is ever on its way to the browser.
 */
final class FinishedAttempt
{
    public function __construct(
        public readonly GameAttempt $attempt,
        /** Whether this run's result is on the board. */
        public readonly bool $counted,
        /** Where the player stands in the round, by their best result. */
        public readonly ?int $place,
        /** Whether this run is that best result. */
        public readonly bool $isBest,
        /** The player's best result in the round. */
        public readonly ?int $bestValue,
        /** Runs the player still has in this round. */
        public readonly int $attemptsLeft,
    ) {
    }

    public function expired(): bool
    {
        return $this->attempt->status === GameAttempt::STATUS_EXPIRED;
    }
}
