<?php

namespace App\Games\Chess;

/**
 * The computer a player is up against, as the server knows it.
 *
 * THIS IS resources/js/games/chess/core/engine.js AGAIN, and that file says
 * what it does and why it is so plain. The browser asks it for the computer's
 * moves while a game is played. This is asked the same questions when the
 * recording arrives, and a recording in which the computer moved differently
 * was not played against it.
 *
 * Nothing here is by chance: the same position, level, seed and move number
 * always give the same reply, in both languages.
 */
final class ChessEngine
{
    /**
     * depth  how many moves ahead it looks, counting both sides
     * wild   out of 100 moves, how many are any legal move at all
     */
    public const LEVELS = [
        'easy' => ['depth' => 1, 'wild' => 30],
        'medium' => ['depth' => 2, 'wild' => 12],
        'hard' => ['depth' => 3, 'wild' => 0],
    ];

    public const DEFAULT_LEVEL = 'medium';

    /** Worse than any position: being mated. Sooner is worse than later. */
    private const MATED = 100000;
    private const ENDLESS = 1000000;

    /** A number that looks random and is not: the same three in, the same one out. */
    public static function mix(int $seed, int $a, int $b): int
    {
        $x = (($seed % 2147483646) + 1 + $a * 7919 + $b * 104729) % 2147483647;

        if ($x === 0) {
            $x = 1;
        }

        for ($round = 0; $round < 3; $round++) {
            $x = ($x * 48271) % 2147483647;
        }

        return $x;
    }

    /** How good a position is for the side to move, in hundredths of a pawn. */
    public static function evaluate(array $position): int
    {
        $score = 0;

        foreach ($position['board'] as $square => $piece) {
            if ($piece === 0) {
                continue;
            }

            $type = $piece & 7;

            if ($piece < 8) {
                $score += ChessTables::VALUES[$type] + ChessTables::SQUARES[$type][$square];
            } else {
                // Black reads the tables upside down.
                $score -= ChessTables::VALUES[$type] + ChessTables::SQUARES[$type][$square ^ 56];
            }
        }

        return $position['turn'] === ChessRules::WHITE ? $score : -$score;
    }

    /**
     * Captures first, then the rest, each in the order the rules gave them.
     *
     * @param  array<int, int>  $moves
     * @return array<int, int>
     */
    private static function inOrder(array $position, array $moves): array
    {
        $captures = [];
        $quiet = [];

        foreach ($moves as $move) {
            if (ChessRules::isCapture($position, $move)) {
                $captures[] = $move;
            } else {
                $quiet[] = $move;
            }
        }

        return array_merge($captures, $quiet);
    }

    private static function search(array $position, int $depth, int $alpha, int $beta, int $ply): int
    {
        if ($depth === 0) {
            return self::evaluate($position);
        }

        $moves = ChessRules::legalMoves($position);

        if ($moves === []) {
            return ChessRules::inCheck($position) ? $ply - self::MATED : 0;
        }

        $best = -self::ENDLESS;

        foreach (self::inOrder($position, $moves) as $move) {
            $score = -self::search(ChessRules::play($position, $move), $depth - 1, -$beta, -$alpha, $ply + 1);

            if ($score > $best) {
                $best = $score;
            }

            if ($best > $alpha) {
                $alpha = $best;
            }

            if ($alpha >= $beta) {
                break;
            }
        }

        return $best;
    }

    /** The best move looking `$depth` moves ahead, or null when there is none to make. */
    public static function bestMove(array $position, int $depth): ?int
    {
        $best = null;
        $bestScore = -self::ENDLESS;
        $alpha = -self::ENDLESS;

        foreach (self::inOrder($position, ChessRules::legalMoves($position)) as $move) {
            $score = -self::search(ChessRules::play($position, $move), $depth - 1, -self::ENDLESS, -$alpha, 1);

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $move;
            }

            if ($score > $alpha) {
                $alpha = $score;
            }
        }

        return $best;
    }

    /**
     * The computer's move.
     *
     * @param  int  $ply  how many moves have been played in the game so far, both sides
     */
    public static function chooseMove(array $position, string $level, int $seed, int $ply): ?int
    {
        ['depth' => $depth, 'wild' => $wild] = self::LEVELS[$level] ?? self::LEVELS[self::DEFAULT_LEVEL];

        if ($wild > 0 && self::mix($seed, $ply, 0) % 100 < $wild) {
            $moves = ChessRules::legalMoves($position);

            return $moves === [] ? null : $moves[self::mix($seed, $ply, 1) % count($moves)];
        }

        return self::bestMove($position, $depth);
    }
}
