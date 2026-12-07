<?php

namespace App\Support\Games;

use App\Models\GameChallenge;

/**
 * What a place in a round is worth.
 *
 * Two numbers added together: the points for the place, from the challenge's own
 * table, and the points every player gets for having a result that stands at
 * all. A place beyond the end of the table is worth nothing but those.
 *
 * NO VALUE IS WRITTEN HERE. The table and the participation points were copied
 * onto the challenge when it was created, from Settings, and this only reads
 * them back. Two challenges running side by side can pay differently.
 */
final class PointsTable
{
    /** @var array<int, int>  place => points */
    private readonly array $table;

    private readonly int $participation;

    /**
     * @param  array<int|string, int|string>  $table  place => points, as a challenge stores it
     */
    public function __construct(array $table, int $participation)
    {
        $clean = [];

        foreach ($table as $place => $points) {
            if ((int) $place >= 1) {
                $clean[(int) $place] = max(0, (int) $points);
            }
        }

        $this->table = $clean;
        $this->participation = max(0, $participation);
    }

    public static function of(GameChallenge $challenge): self
    {
        return new self($challenge->points_table ?? [], (int) $challenge->participation_points);
    }

    /** The points for the place alone. */
    public function forPlace(int $place): int
    {
        return $this->table[$place] ?? 0;
    }

    /** What every player with a result that stands is given on top. */
    public function participation(): int
    {
        return $this->participation;
    }

    /** What a player who finished in this place is awarded for the round. */
    public function award(int $place): int
    {
        return $this->forPlace($place) + $this->participation;
    }

    /** How many places are paid for the place itself. */
    public function paidPlaces(): int
    {
        return count(array_filter($this->table, fn (int $points) => $points > 0));
    }
}
