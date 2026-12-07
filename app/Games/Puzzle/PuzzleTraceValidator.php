<?php

namespace App\Games\Puzzle;

use App\Games\Verdict;

/**
 * Reads the recording of a puzzle run and says whether a person could have made
 * it.
 *
 * A recording is a list of every time a piece was picked up and put down:
 *
 *   [piece, lifted, dropped, distance, samples, locked]
 *
 * (see resources/js/games/puzzle/core/trace.js). It cannot prove a person did
 * the puzzle. Nothing sent by a browser can. What it does is make a made-up
 * result expensive: every piece has to be accounted for, one at a time, in an
 * order of events that adds up to the time claimed, each carried a real
 * distance over a real stretch of time. A run that passes all of that and is
 * still odd, too even, too tidy, too quick, is let through and marked for a
 * person to look at before a prize is handed over.
 *
 * Rejections are the things that cannot happen in the game. Flags are the
 * things that can and almost never do.
 */
final class PuzzleTraceValidator
{
    // Rejected. Each is the first thing that failed.
    public const MALFORMED = 'puzzle_malformed';
    public const PIECES = 'puzzle_pieces';
    public const TIMING = 'puzzle_timing';
    public const OVERLAP = 'puzzle_overlap';
    public const DRAG = 'puzzle_drag';
    public const SPEED = 'puzzle_speed';

    // Flagged. The result counts.
    public const PACE = 'puzzle_pace';
    public const REGULAR = 'puzzle_regular';
    public const ORDER = 'puzzle_order';
    public const NEAR_FLOOR = 'near_floor';
    public const CLOCK_GAP = 'clock_gap';

    private const VERSION = 1;

    /** The most rows the browser writes (MAX_MOVES in trace.js). */
    private const MOST_MOVES = 3000;

    /** The run ends when the last piece locks. Rounding is all that separates the two. */
    private const FINISH_TOLERANCE_MS = 150;

    /** Every piece starts in the tray, off the board. It cannot be placed without travelling. */
    private const LEAST_TRAVEL = 20;

    /** All the time a piece spent in the hand, added up. Nobody carries one for less. */
    private const LEAST_HELD_MS = 60;

    /** A dragged piece is heard from at least this often on the way, in all. */
    private const LEAST_SAMPLES = 2;

    /** A long move faster than this, in board units a millisecond, is not a hand. The board is 1000 wide. */
    private const MOST_SPEED = 40;

    /** Moves shorter than this are not held to the speed limit: a flick over a short way is quick. */
    private const SPEED_FROM = 200;

    /** Under this a piece, start to finish, is quicker than anybody watched has managed. */
    private const PACE_MS_A_PIECE = 700;

    /** The checks for evenness and order mean nothing on a handful of pieces. */
    private const PATTERN_FROM = 12;

    /** Time between one lock and the next varying by less than this share of its average. */
    private const EVEN_BELOW = 0.15;

    public function __construct(
        private readonly int $count,
        private readonly int $nearFloorPercent,
        private readonly int $clockGapSeconds,
    ) {
    }

    public function check(array $trace, int $result, int $floorMs, int $serverElapsed): Verdict
    {
        $moves = $this->moves($trace);

        if ($moves === null) {
            return Verdict::rejected(self::MALFORMED);
        }

        if ($reason = $this->impossible($moves, $result)) {
            return Verdict::rejected($reason);
        }

        $flags = [];

        if ($result < $this->count * self::PACE_MS_A_PIECE) {
            $flags[] = self::PACE;
        }

        if ($this->count >= self::PATTERN_FROM) {
            if ($this->isEven($moves)) {
                $flags[] = self::REGULAR;
            }

            if ($this->isInOrder($moves)) {
                $flags[] = self::ORDER;
            }
        }

        if ($this->nearFloorPercent > 0 && $result * 100 <= $floorMs * (100 + $this->nearFloorPercent)) {
            $flags[] = self::NEAR_FLOOR;
        }

        // Reported long after it could have ended. A slowed-down clock, perhaps,
        // or only a bad connection: which is why it is a flag and not a refusal.
        if ($serverElapsed - $result > $this->clockGapSeconds * 1000) {
            $flags[] = self::CLOCK_GAP;
        }

        return Verdict::fromFlags($flags);
    }

    /**
     * The rows, if the recording is one this game writes; null otherwise.
     *
     * @return array<int, array{0: int, 1: int, 2: int, 3: int, 4: int, 5: int}>|null
     */
    private function moves(array $trace): ?array
    {
        if (($trace['v'] ?? null) !== self::VERSION || ($trace['pieces'] ?? null) !== $this->count) {
            return null;
        }

        $moves = $trace['moves'] ?? null;

        if (! is_array($moves) || ! array_is_list($moves) || $moves === [] || count($moves) > self::MOST_MOVES) {
            return null;
        }

        foreach ($moves as $move) {
            if (! is_array($move) || ! array_is_list($move) || count($move) !== 6) {
                return null;
            }

            foreach ($move as $value) {
                if (! is_int($value) || $value < 0) {
                    return null;
                }
            }

            if ($move[0] >= $this->count || $move[5] > 1 || $move[2] < $move[1]) {
                return null;
            }
        }

        return $moves;
    }

    /**
     * The first thing in the recording that cannot happen in the game, or null.
     *
     * @param  array<int, array<int, int>>  $moves
     */
    private function impossible(array $moves, int $result): ?string
    {
        $locked = [];
        $travel = array_fill(0, $this->count, 0);
        $held = array_fill(0, $this->count, 0);
        $samples = array_fill(0, $this->count, 0);
        $free = 0;

        foreach ($moves as [$piece, $lifted, $dropped, $distance, $heard, $lock]) {
            // One finger, one piece. The next cannot leave the tray before the
            // last one is down.
            if ($lifted < $free) {
                return self::OVERLAP;
            }

            $free = $dropped;

            // A piece in its place stays there. It cannot be picked up again.
            if (isset($locked[$piece])) {
                return self::PIECES;
            }

            $span = $dropped - $lifted;

            if ($distance > self::SPEED_FROM && $distance > self::MOST_SPEED * max(1, $span)) {
                return self::SPEED;
            }

            $travel[$piece] += $distance;
            $held[$piece] += $span;
            $samples[$piece] += $heard;

            if ($lock === 1) {
                $locked[$piece] = $dropped;
            }
        }

        if (count($locked) !== $this->count) {
            return self::PIECES;
        }

        // The clock stops on the last piece. The last row is that piece, and
        // nothing happens after the time claimed.
        $last = $moves[count($moves) - 1];

        if ($last[5] !== 1 || abs($last[2] - $result) > self::FINISH_TOLERANCE_MS) {
            return self::TIMING;
        }

        // Judged on everything that happened to a piece, not on its last move:
        // a piece left near its place and nudged home later was still carried
        // there from the tray.
        for ($piece = 0; $piece < $this->count; $piece++) {
            if (
                $travel[$piece] < self::LEAST_TRAVEL
                || $held[$piece] < self::LEAST_HELD_MS
                || $samples[$piece] < self::LEAST_SAMPLES
            ) {
                return self::DRAG;
            }
        }

        return null;
    }

    /**
     * Whether the pieces went in at a beat no hand keeps.
     *
     * People look for a piece, find three in a row, lose the fourth. The time
     * from one lock to the next swings widely. A script that waits the same
     * moment between pieces does not.
     *
     * @param  array<int, array<int, int>>  $moves
     */
    private function isEven(array $moves): bool
    {
        $times = [];

        foreach ($moves as $move) {
            if ($move[5] === 1) {
                $times[] = $move[2];
            }
        }

        $gaps = [];

        for ($i = 1; $i < count($times); $i++) {
            $gaps[] = $times[$i] - $times[$i - 1];
        }

        if (count($gaps) < 2) {
            return false;
        }

        $mean = array_sum($gaps) / count($gaps);

        if ($mean <= 0) {
            return true;
        }

        $variance = 0.0;

        foreach ($gaps as $gap) {
            $variance += ($gap - $mean) ** 2;
        }

        return sqrt($variance / count($gaps)) / $mean < self::EVEN_BELOW;
    }

    /**
     * Whether every piece went in first time, top left to bottom right.
     *
     * The tray is shuffled. Placing the pieces in the order of the picture,
     * without one miss, means reading the tray like a list.
     *
     * @param  array<int, array<int, int>>  $moves
     */
    private function isInOrder(array $moves): bool
    {
        if (count($moves) !== $this->count) {
            return false;
        }

        foreach ($moves as $index => $move) {
            if ($move[0] !== $index || $move[5] !== 1) {
                return false;
            }
        }

        return true;
    }
}
