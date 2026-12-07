<?php

namespace App\Support\Games;

use App\Models\GamePlayer;
use Carbon\CarbonInterface;

/**
 * One line of a board of totals: a player and what they have collected.
 *
 * Used for the points of one round across its games, and for the points of a
 * whole challenge across its rounds. Every figure in it was added up from the
 * stored round results when it was asked for; none is kept anywhere.
 */
final class StandingRow
{
    public function __construct(
        public readonly int $rank,
        public readonly GamePlayer $player,
        public readonly int $points,
        /** Rounds in which nobody collected more. */
        public readonly int $roundsWon,
        /** Rounds in which they had a result that stood. */
        public readonly int $roundsPlayed,
        /** Their best place at any one game. */
        public readonly int $bestRank,
        /** When the last result in the total was achieved: the moment they reached it. */
        public readonly CarbonInterface $reachedAt,
    ) {
    }
}
