<?php

namespace App\Support\Games;

use App\Models\GameAttempt;
use App\Models\GamePlayer;
use Carbon\CarbonInterface;

/**
 * One line of a round's board: a player, their best run, and where it puts them.
 */
final class BoardRow
{
    public function __construct(
        public readonly int $rank,
        public readonly GamePlayer $player,
        /** The run that earned the place. */
        public readonly GameAttempt $attempt,
        public readonly int $value,
        public readonly CarbonInterface $achievedAt,
        /** Null while the round is still being played: points are only awarded when it is settled. */
        public readonly ?int $points,
    ) {
    }

    public function isFlagged(): bool
    {
        return $this->attempt->isFlagged();
    }
}
