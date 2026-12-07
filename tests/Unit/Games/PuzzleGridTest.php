<?php

namespace Tests\Unit\Games;

use App\Games\Puzzle\PuzzleGrid;
use PHPUnit\Framework\TestCase;

/**
 * How a picture is divided.
 *
 * The browser has the same arithmetic (resources/js/games/puzzle/core/grid.js)
 * and its own test of it (core.test.js) with these same numbers. If one side is
 * changed and the other is not, one of the two tests fails.
 */
class PuzzleGridTest extends TestCase
{
    public function test_the_grid_follows_the_shape_of_the_picture(): void
    {
        $this->assertSame([4, 5], PuzzleGrid::for(20, 1067, 1600));
        $this->assertSame([5, 8], PuzzleGrid::for(40, 1067, 1600));
        $this->assertSame([8, 13], PuzzleGrid::for(100, 1067, 1600));
        $this->assertSame([5, 6], PuzzleGrid::for(30, 1000, 1000));
        $this->assertSame([7, 4], PuzzleGrid::for(30, 1600, 900));
    }

    public function test_every_size_on_offer_gives_close_to_what_was_asked_for(): void
    {
        foreach ([[1067, 1600], [1600, 1067], [1200, 1200], [800, 2400], [2400, 800]] as [$width, $height]) {
            foreach (PuzzleGrid::COUNTS as $asked) {
                [$cols, $rows] = PuzzleGrid::for($asked, $width, $height);

                $this->assertGreaterThanOrEqual(2, $cols);
                $this->assertGreaterThanOrEqual(2, $rows);
                $this->assertEqualsWithDelta($asked, $cols * $rows, $asked * 0.25, "{$asked} of {$width} × {$height}");
            }
        }
    }

    public function test_the_limits_are_counted_in_pieces(): void
    {
        $this->assertSame(6000, PuzzleGrid::floorMs(20));
        $this->assertSame(240000, PuzzleGrid::limitMs(20));
        $this->assertSame(120000, PuzzleGrid::wantedMs(20));
    }

    public function test_a_size_that_is_not_on_offer_becomes_the_default(): void
    {
        $this->assertSame(40, PuzzleGrid::count('40'));
        $this->assertSame(40, PuzzleGrid::count(40));
        $this->assertSame(20, PuzzleGrid::count('41'));
        $this->assertSame(20, PuzzleGrid::count(null));
        $this->assertSame(20, PuzzleGrid::count(['40']));
    }
}
