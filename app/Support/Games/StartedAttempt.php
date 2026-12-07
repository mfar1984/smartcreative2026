<?php

namespace App\Support\Games;

use App\Models\GameAttempt;
use App\Models\GameRoundSetup;

/**
 * A run that has just been handed out.
 *
 * The only place the token exists outside the player's browser. It is not in
 * the database (its hash is) and it is not written to any log.
 */
final class StartedAttempt
{
    public function __construct(
        public readonly GameAttempt $attempt,
        public readonly string $token,
        public readonly GameRoundSetup $setup,
        public readonly RoundMoment $moment,
        /** Runs the player still has in this round after this one. */
        public readonly int $attemptsLeft,
    ) {
    }
}
