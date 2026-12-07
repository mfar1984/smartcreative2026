<?php

namespace App\Games\Puzzle;

/**
 * How a picture is divided, and how long putting it back together may take.
 *
 * The cut itself, the knobs and the holes, is the browser's
 * (resources/js/games/puzzle/core). The server never needs the shape of a
 * piece. It needs to know how many there are, because everything it checks is
 * counted in pieces.
 */
final class PuzzleGrid
{
    /** The sizes a challenge may choose from. */
    public const COUNTS = [12, 20, 30, 40, 48, 60, 80, 100];

    public const DEFAULT_COUNT = 20;

    /** Nobody places a piece quicker than this, start to finish, every piece. */
    private const FLOOR_MS_A_PIECE = 300;

    /** What a first-time player on a phone needs to have a fair chance. */
    private const WANTED_MS_A_PIECE = 6_000;

    /**
     * What lets a slow player finish all the same. Slow loses anyway: the
     * quickest time wins. This is only so a slow run ends with a time on the
     * board and not with nothing, wherever a round has the room for it.
     */
    private const ROOMY_MS_A_PIECE = 20_000;

    /**
     * Columns and rows for a number of pieces and a picture's shape, so the
     * pieces come out as near square as they can.
     *
     * The same arithmetic as gridFor() in resources/js/games/puzzle/core/grid.js.
     * The number of pieces that results is cols × rows, which is close to what
     * was asked for and not always equal to it: 100 pieces of a tall poster are
     * 8 × 13.
     *
     * @return array{0: int, 1: int}
     */
    public static function for(int $pieces, int $width, int $height): array
    {
        $pieces = max(4, $pieces);
        $width = max(1, $width);
        $height = max(1, $height);

        $cols = max(2, (int) round(sqrt($pieces * $width / $height)));
        $rows = max(2, (int) round($pieces / $cols));

        return [$cols, $rows];
    }

    public static function floorMs(int $count): int
    {
        return $count * self::FLOOR_MS_A_PIECE;
    }

    public static function wantedMs(int $count): int
    {
        return $count * self::WANTED_MS_A_PIECE;
    }

    public static function roomyMs(int $count): int
    {
        return $count * self::ROOMY_MS_A_PIECE;
    }

    /** What was chosen, if it is one of the sizes on offer; the default otherwise. */
    public static function count(mixed $chosen): int
    {
        $chosen = is_numeric($chosen) ? (int) $chosen : 0;

        return in_array($chosen, self::COUNTS, true) ? $chosen : self::DEFAULT_COUNT;
    }
}
