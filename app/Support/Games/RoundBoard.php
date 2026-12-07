<?php

namespace App\Support\Games;

use App\Models\Game;
use App\Models\GameRound;
use Illuminate\Support\Collection;

/**
 * The board of one game in one round.
 *
 * LIVE while the round has not been settled: read from the runs as they stand
 * this second, so it moves, and it carries no points. FROZEN once the round is
 * settled: read from what the settler wrote down, and it does not move again
 * unless staff strike a result out.
 */
final class RoundBoard
{
    /**
     * @param  Collection<int, BoardRow>  $rows  first place first
     */
    public function __construct(
        public readonly GameRound $round,
        public readonly Game $game,
        public readonly bool $live,
        public readonly Collection $rows,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->rows->isEmpty();
    }

    public function flaggedCount(): int
    {
        return $this->rows->filter(fn (BoardRow $row) => $row->isFlagged())->count();
    }
}
