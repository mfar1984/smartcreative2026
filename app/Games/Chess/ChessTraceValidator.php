<?php

namespace App\Games\Chess;

use App\Games\Verdict;

/**
 * Reads the recording of a game against the computer and says whether it was
 * played, and won.
 *
 * A recording is every move of both sides with the time it was made:
 *
 *   { v: 1, level: 'medium', moves: [[move, at], [move, at], ...] }
 *
 * (see resources/js/games/chess/core/game.js). The player is White and moves
 * first, so the moves take turns from the player's.
 *
 * Unlike a rally stage or a puzzle, a game of chess can be played again from
 * its recording exactly. So this does: every move of the player's has to be
 * legal where it was made, every reply has to be the one the computer gives
 * there (ChessEngine, which is the browser's computer again), and the last
 * move has to be checkmate. A recording that passes was a real win against
 * the real opponent. What it cannot say is who, or what, chose the player's
 * moves; the flags are for a game played at a speed no person plays at.
 *
 * Rejections are the things that cannot happen in the game. Flags are the
 * things that can and almost never do.
 */
final class ChessTraceValidator
{
    // Rejected. Each is the first thing that failed.
    public const MALFORMED = 'chess_malformed';
    public const TIMING = 'chess_timing';
    public const ILLEGAL = 'chess_illegal';
    public const REPLY = 'chess_reply';
    public const UNFINISHED = 'chess_unfinished';

    // Flagged. The result counts.
    public const PACE = 'chess_pace';
    public const REGULAR = 'chess_regular';
    public const NEAR_FLOOR = 'near_floor';
    public const CLOCK_GAP = 'clock_gap';

    private const VERSION = 1;

    /** The most moves the browser records (MAX_MOVES in game.js). */
    public const MOST_MOVES = 400;

    /** The clock stops on the mating move. Rounding is all that separates the two. */
    private const FINISH_TOLERANCE_MS = 150;

    /** The browser lets the computer's move be seen for longer than this before it lands (REPLY_MS in main.js). */
    private const LEAST_REPLY_MS = 300;

    /** Under this a move, over the whole game, nobody is reading the board. */
    private const PACE_MS_A_MOVE = 600;

    /** The check for evenness means nothing on a handful of moves. */
    private const PATTERN_FROM = 8;

    /** Thinking times varying by less than this share of their average. */
    private const EVEN_BELOW = 0.15;

    public function __construct(
        private readonly string $level,
        private readonly int $seed,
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

        // The cheap questions first. Playing the game again is the dear one.
        if ($reason = $this->badTiming($moves, $result) ?? $this->notPlayed($moves)) {
            return Verdict::rejected($reason);
        }

        $flags = [];
        $thinking = $this->thinking($moves);

        if ($result < count($thinking) * self::PACE_MS_A_MOVE) {
            $flags[] = self::PACE;
        }

        if (count($thinking) >= self::PATTERN_FROM && self::isEven($thinking)) {
            $flags[] = self::REGULAR;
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
     * A won game ends on the player's move, so it has an odd number of them.
     *
     * @return array<int, array{0: int, 1: int}>|null
     */
    private function moves(array $trace): ?array
    {
        if (($trace['v'] ?? null) !== self::VERSION) {
            return null;
        }

        $moves = $trace['moves'] ?? null;

        if (! is_array($moves) || ! array_is_list($moves) || count($moves) > self::MOST_MOVES || count($moves) % 2 !== 1) {
            return null;
        }

        foreach ($moves as $move) {
            if (! is_array($move) || ! array_is_list($move) || count($move) !== 2
                || ! is_int($move[0]) || ! is_int($move[1]) || $move[0] < 0 || $move[0] >= 32768 || $move[1] < 0) {
                return null;
            }
        }

        return $moves;
    }

    /**
     * Whether the times add up: never backwards, the computer never quicker
     * than the browser lets it be, and the last move at the time claimed.
     *
     * @param  array<int, array{0: int, 1: int}>  $moves
     */
    private function badTiming(array $moves, int $result): ?string
    {
        $before = 0;

        foreach ($moves as $index => [, $at]) {
            if ($at < $before + ($index % 2 === 1 ? self::LEAST_REPLY_MS : 0)) {
                return self::TIMING;
            }

            $before = $at;
        }

        return abs($before - $result) > self::FINISH_TOLERANCE_MS ? self::TIMING : null;
    }

    /**
     * Plays the game again. The first thing that is not as the game goes, or
     * null when it is a game the player won.
     *
     * @param  array<int, array{0: int, 1: int}>  $moves
     */
    private function notPlayed(array $moves): ?string
    {
        $position = ChessRules::start();
        $seen = [ChessRules::key($position) => 1];

        foreach ($moves as $index => [$move]) {
            // A game that is over has no next move, whoever would be making it.
            if (ChessRules::status($position, $seen) !== ChessRules::PLAYING) {
                return self::UNFINISHED;
            }

            if ($index % 2 === 0) {
                if (! in_array($move, ChessRules::legalMoves($position), true)) {
                    return self::ILLEGAL;
                }
            } elseif ($move !== ChessEngine::chooseMove($position, $this->level, $this->seed, $index)) {
                return self::REPLY;
            }

            $position = ChessRules::play($position, $move);
            $key = ChessRules::key($position);
            $seen[$key] = ($seen[$key] ?? 0) + 1;
        }

        // The clock stops when the computer is mated, and for nothing else.
        return ChessRules::status($position, $seen) === ChessRules::CHECKMATE && $position['turn'] === ChessRules::BLACK
            ? null
            : self::UNFINISHED;
    }

    /**
     * How long the player took over each move: from the computer's reply
     * landing to their own.
     *
     * @param  array<int, array{0: int, 1: int}>  $moves
     * @return array<int, int>
     */
    private function thinking(array $moves): array
    {
        $times = [];

        foreach ($moves as $index => [, $at]) {
            if ($index % 2 === 0) {
                $times[] = $at - ($index === 0 ? 0 : $moves[$index - 1][1]);
            }
        }

        return $times;
    }

    /**
     * Whether every move took the same time, near enough.
     *
     * People move at once when the reply is obvious and sit for a minute when
     * it is not. A script that waits the same moment before each move does not.
     *
     * @param  array<int, int>  $times
     */
    private static function isEven(array $times): bool
    {
        $mean = array_sum($times) / count($times);

        if ($mean <= 0) {
            return true;
        }

        $variance = 0.0;

        foreach ($times as $time) {
            $variance += ($time - $mean) ** 2;
        }

        return sqrt($variance / count($times)) / $mean < self::EVEN_BELOW;
    }
}
