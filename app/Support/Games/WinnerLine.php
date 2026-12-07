<?php

namespace App\Support\Games;

use App\Models\GamePlayer;

/**
 * One line of a provisional prize list: a player, where they finished, and the
 * prize place they would be given, or the reason they are passed over.
 *
 * Worked out from the results each time it is read. Nothing here is stored
 * until staff confirm; then WinnerBook copies the winning lines.
 */
final class WinnerLine
{
    public function __construct(
        /** The prize place, 1 for the first prize; null for a player passed over. */
        public readonly ?int $place,
        public readonly string $prize,
        public readonly GamePlayer $player,
        /** Where they finished on the board. */
        public readonly int $rank,
        public readonly int $points,
        /** The result as a person reads it, with one game; null for several, and overall. */
        public readonly ?string $result = null,
        public readonly ?int $value = null,
        /** Overall only: rounds won. */
        public readonly ?int $roundsWon = null,
        /** The round whose prize they already hold, when passed over. */
        public readonly ?int $holdsRound = null,
    ) {
    }

    public function isPassedOver(): bool
    {
        return $this->place === null;
    }

    /** Whether the player may be named on a public page. */
    public function isShown(): bool
    {
        return ! $this->player->is_hidden && ! $this->player->isBanned();
    }
}
