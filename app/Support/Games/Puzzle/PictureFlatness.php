<?php

namespace App\Support\Games\Puzzle;

use App\Games\Puzzle\PuzzleGrid;
use GdImage;

/**
 * Whether a picture has enough in it to be a puzzle.
 *
 * A poster with a large plain background cuts into pieces nobody can tell apart:
 * forty identical blue shapes are a test of patience, not of anything a prize
 * should be given for. This looks at the picture the way the cut would, one cell
 * at a time, and counts the cells with almost nothing in them.
 *
 * It only ever warns. A poster is the organiser's to choose.
 */
final class PictureFlatness
{
    /** The picture is looked at this wide. Enough to see texture, quick to read. */
    private const WIDTH = 160;

    /** Brightness varying by less than this across a cell is a plain cell. */
    private const PLAIN_BELOW = 6.0;

    /** More than this share of plain cells is worth telling staff about. */
    private const WARN_ABOVE = 0.25;

    /**
     * The smallest of the given piece counts at which the picture is too plain,
     * or null when it is fine at all of them.
     *
     * @param  array<int, int>  $counts
     */
    public static function flatFrom(GdImage $image, array $counts): ?int
    {
        $grey = self::grey($image);

        if ($grey === null) {
            return null;
        }

        sort($counts);

        foreach ($counts as $count) {
            [$cols, $rows] = PuzzleGrid::for($count, imagesx($image), imagesy($image));

            if (self::plainShare($grey, $cols, $rows) > self::WARN_ABOVE) {
                return $count;
            }
        }

        return null;
    }

    /**
     * The share of cells, 0 to 1, with almost nothing in them.
     *
     * @param  array{0: int, 1: int, 2: array<int, int>}  $grey
     */
    public static function plainShare(array $grey, int $cols, int $rows): float
    {
        [$width, $height, $pixels] = $grey;
        $plain = 0;

        for ($row = 0; $row < $rows; $row++) {
            $top = intdiv($row * $height, $rows);
            $bottom = max($top + 1, intdiv(($row + 1) * $height, $rows));

            for ($col = 0; $col < $cols; $col++) {
                $left = intdiv($col * $width, $cols);
                $right = max($left + 1, intdiv(($col + 1) * $width, $cols));

                $sum = 0;
                $squares = 0;
                $n = 0;

                for ($y = $top; $y < $bottom && $y < $height; $y++) {
                    for ($x = $left; $x < $right && $x < $width; $x++) {
                        $value = $pixels[$y * $width + $x];
                        $sum += $value;
                        $squares += $value * $value;
                        $n++;
                    }
                }

                if ($n === 0) {
                    continue;
                }

                $mean = $sum / $n;
                $spread = sqrt(max(0.0, $squares / $n - $mean * $mean));

                if ($spread < self::PLAIN_BELOW) {
                    $plain++;
                }
            }
        }

        return $plain / max(1, $cols * $rows);
    }

    /**
     * The picture small and in shades of grey.
     *
     * @return array{0: int, 1: int, 2: array<int, int>}|null
     */
    private static function grey(GdImage $image): ?array
    {
        $width = self::WIDTH;
        $height = max(1, (int) round(imagesy($image) * $width / max(1, imagesx($image))));

        $small = imagescale($image, $width, $height);

        if (! $small instanceof GdImage) {
            return null;
        }

        $pixels = [];

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $colour = imagecolorat($small, $x, $y);

                $pixels[] = (int) round(
                    0.299 * (($colour >> 16) & 0xFF) + 0.587 * (($colour >> 8) & 0xFF) + 0.114 * ($colour & 0xFF),
                );
            }
        }

        return [$width, $height, $pixels];
    }
}
