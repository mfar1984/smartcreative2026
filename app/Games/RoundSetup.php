<?php

namespace App\Games;

/**
 * What one game plays in one round.
 *
 * `setup` is the game's own business and the platform stores it without reading
 * it: for the rally game it is a stage, a time of day and the weather.
 *
 * The two limits are in the unit the game's results are in, and the platform
 * does read those. They are worked out by the game once, when the round is
 * created, so the code that accepts a result does not need to understand a
 * stage to know that a time is impossible.
 */
final class RoundSetup
{
    /**
     * @param  array<string, mixed>  $setup
     * @param  int  $floorValue  the best result that can be accepted
     * @param  int  $limitValue  the longest one run may take
     */
    public function __construct(
        public readonly array $setup,
        public readonly int $floorValue,
        public readonly int $limitValue,
    ) {
    }
}
