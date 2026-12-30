<?php

namespace App\Games\Chess;

/**
 * The rules of chess: which moves are legal, what a move does, and when a game
 * is over.
 *
 * THIS IS resources/js/games/chess/core/rules.js AGAIN, written to match it
 * line for line: the same squares, the same piece numbers, the same order of
 * moves. The browser plays the game; this plays the recording of it back, to
 * see that every move was legal and that the computer's replies are the ones
 * it gives. Change one file and the other must change with it. The fixtures
 * under tests/Fixtures/chess are written by the JavaScript and read by the PHP
 * tests, which is what notices if the two drift apart.
 *
 * Squares are numbered as a FEN reads: 0 is a8, 7 is h8, 56 is a1, 63 is h1.
 * A piece is a number: 1 to 6 for White's pawn, knight, bishop, rook, queen and
 * king, and the same plus 8 for Black's. 0 is an empty square.
 *
 * A move is one number: from + to * 64 + promotion * 4096.
 *
 * A position is an array: board (64 numbers), turn (0 White, 1 Black), castle
 * (four bits), ep (a square, or -1), half and full (the two move counters).
 */
final class ChessRules
{
    public const PAWN = 1;
    public const KNIGHT = 2;
    public const BISHOP = 3;
    public const ROOK = 4;
    public const QUEEN = 5;
    public const KING = 6;

    public const WHITE = 0;
    public const BLACK = 1;

    public const START_FEN = 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1';

    public const PLAYING = 'playing';
    public const CHECKMATE = 'checkmate';
    public const STALEMATE = 'stalemate';
    public const DRAW_FIFTY = 'draw_fifty';
    public const DRAW_MATERIAL = 'draw_material';
    public const DRAW_REPETITION = 'draw_repetition';

    private const LETTERS = ' PNBRQK  pnbrqk';

    private const KNIGHT_STEPS = [[-2, -1], [-2, 1], [-1, -2], [-1, 2], [1, -2], [1, 2], [2, -1], [2, 1]];
    private const KING_STEPS = [[-1, -1], [-1, 0], [-1, 1], [0, -1], [0, 1], [1, -1], [1, 0], [1, 1]];
    private const BISHOP_LINES = [[-1, -1], [-1, 1], [1, -1], [1, 1]];
    private const ROOK_LINES = [[-1, 0], [0, -1], [0, 1], [1, 0]];

    /** The order a pawn's promotions are listed in: queen first. */
    private const PROMOTIONS = [self::QUEEN, self::ROOK, self::BISHOP, self::KNIGHT];

    /** Castling rights are four bits: White short 1, White long 2, Black short 4, Black long 8. */
    private const RIGHTS_LOST = [60 => 3, 63 => 1, 56 => 2, 4 => 12, 7 => 4, 0 => 8];

    /** "e4" for 36. */
    public static function squareName(int $square): string
    {
        return 'abcdefgh'[$square & 7] . (8 - ($square >> 3));
    }

    /**
     * A position from a FEN, or null when the text is not one.
     *
     * @return array{board: array<int, int>, turn: int, castle: int, ep: int, half: int, full: int}|null
     */
    public static function fromFen(string $fen): ?array
    {
        $parts = preg_split('/ +/', trim($fen)) ?: [];

        if (count($parts) < 4) {
            return null;
        }

        $board = [];

        foreach (str_split($parts[0]) as $char) {
            if ($char === '/') {
                continue;
            }

            if ($char >= '1' && $char <= '8') {
                for ($i = 0; $i < (int) $char; $i++) {
                    $board[] = 0;
                }

                continue;
            }

            $piece = strpos(self::LETTERS, $char);

            if ($piece === false || $piece < 1 || $char === ' ') {
                return null;
            }

            $board[] = $piece;
        }

        if (count($board) !== 64) {
            return null;
        }

        $castle = 0;

        foreach (str_split($parts[2]) as $char) {
            $castle |= ['K' => 1, 'Q' => 2, 'k' => 4, 'q' => 8][$char] ?? 0;
        }

        $file = strpos('abcdefgh', $parts[3][0]);

        return [
            'board' => $board,
            'turn' => $parts[1] === 'b' ? self::BLACK : self::WHITE,
            'castle' => $castle,
            'ep' => $parts[3] === '-' || $file === false ? -1 : (8 - (int) $parts[3][1]) * 8 + $file,
            'half' => (int) ($parts[4] ?? 0),
            'full' => (int) ($parts[5] ?? 1),
        ];
    }

    public static function start(): array
    {
        return self::fromFen(self::START_FEN);
    }

    /**
     * Where the pieces are, whose turn it is, who may still castle and where a
     * pawn may be taken in passing. Two positions with the same key are the
     * same position for the rule about three repetitions.
     */
    public static function key(array $position): string
    {
        $board = $position['board'];
        $text = '';

        for ($row = 0; $row < 8; $row++) {
            $gap = 0;

            for ($file = 0; $file < 8; $file++) {
                $piece = $board[$row * 8 + $file];

                if ($piece === 0) {
                    $gap++;

                    continue;
                }

                if ($gap > 0) {
                    $text .= $gap;
                    $gap = 0;
                }

                $text .= self::LETTERS[$piece];
            }

            if ($gap > 0) {
                $text .= $gap;
            }

            if ($row < 7) {
                $text .= '/';
            }
        }

        $castle = ($position['castle'] & 1 ? 'K' : '') . ($position['castle'] & 2 ? 'Q' : '')
            . ($position['castle'] & 4 ? 'k' : '') . ($position['castle'] & 8 ? 'q' : '');

        return $text . ' ' . ($position['turn'] === self::WHITE ? 'w' : 'b') . ' ' . ($castle === '' ? '-' : $castle)
            . ' ' . ($position['ep'] < 0 ? '-' : self::squareName($position['ep']));
    }

    public static function toFen(array $position): string
    {
        return self::key($position) . ' ' . $position['half'] . ' ' . $position['full'];
    }

    /**
     * Whether a square is attacked by any piece of one side.
     *
     * @param  array<int, int>  $board
     */
    public static function isAttacked(array $board, int $square, int $by): bool
    {
        $row = $square >> 3;
        $file = $square & 7;
        $own = $by << 3;

        // A pawn attacks one row towards the other side: White's from below.
        $pawnRow = $by === self::WHITE ? $row + 1 : $row - 1;

        if ($pawnRow >= 0 && $pawnRow < 8) {
            if ($file > 0 && $board[$pawnRow * 8 + $file - 1] === $own + self::PAWN) {
                return true;
            }

            if ($file < 7 && $board[$pawnRow * 8 + $file + 1] === $own + self::PAWN) {
                return true;
            }
        }

        foreach (self::KNIGHT_STEPS as [$dr, $df]) {
            $r = $row + $dr;
            $f = $file + $df;

            if ($r >= 0 && $r < 8 && $f >= 0 && $f < 8 && $board[$r * 8 + $f] === $own + self::KNIGHT) {
                return true;
            }
        }

        foreach (self::KING_STEPS as [$dr, $df]) {
            $r = $row + $dr;
            $f = $file + $df;

            if ($r >= 0 && $r < 8 && $f >= 0 && $f < 8 && $board[$r * 8 + $f] === $own + self::KING) {
                return true;
            }
        }

        foreach (self::BISHOP_LINES as [$dr, $df]) {
            $r = $row + $dr;
            $f = $file + $df;

            while ($r >= 0 && $r < 8 && $f >= 0 && $f < 8) {
                $piece = $board[$r * 8 + $f];

                if ($piece !== 0) {
                    if ($piece === $own + self::BISHOP || $piece === $own + self::QUEEN) {
                        return true;
                    }

                    break;
                }

                $r += $dr;
                $f += $df;
            }
        }

        foreach (self::ROOK_LINES as [$dr, $df]) {
            $r = $row + $dr;
            $f = $file + $df;

            while ($r >= 0 && $r < 8 && $f >= 0 && $f < 8) {
                $piece = $board[$r * 8 + $f];

                if ($piece !== 0) {
                    if ($piece === $own + self::ROOK || $piece === $own + self::QUEEN) {
                        return true;
                    }

                    break;
                }

                $r += $dr;
                $f += $df;
            }
        }

        return false;
    }

    /**
     * @param  array<int, int>  $board
     */
    public static function kingSquare(array $board, int $side): int
    {
        $square = array_search(($side << 3) + self::KING, $board, true);

        return $square === false ? -1 : $square;
    }

    /** Whether the side to move, or the side named, is in check. */
    public static function inCheck(array $position, ?int $side = null): bool
    {
        $side ??= $position['turn'];
        $king = self::kingSquare($position['board'], $side);

        return $king >= 0 && self::isAttacked($position['board'], $king, 1 - $side);
    }

    /**
     * Every move the pieces can make, before asking whether it leaves the
     * mover's own king in check. THE ORDER MATTERS: square 0 to 63, and for
     * each piece its moves in the order written here, which is the order
     * rules.js writes them in.
     *
     * @return array<int, int>
     */
    private static function pseudoMoves(array $position): array
    {
        $board = $position['board'];
        $turn = $position['turn'];
        $enemy = 1 - $turn;
        $moves = [];

        for ($from = 0; $from < 64; $from++) {
            $piece = $board[$from];

            if ($piece === 0 || ($piece >> 3) !== $turn) {
                continue;
            }

            $type = $piece & 7;
            $row = $from >> 3;
            $file = $from & 7;

            if ($type === self::PAWN) {
                $forward = $turn === self::WHITE ? -8 : 8;
                $home = $turn === self::WHITE ? 6 : 1;
                $one = $from + $forward;

                if ($board[$one] === 0) {
                    self::pawnTo($moves, $from, $one);

                    if ($row === $home && $board[$one + $forward] === 0) {
                        $moves[] = $from + ($one + $forward) * 64;
                    }
                }

                foreach ([-1, 1] as $df) {
                    $f = $file + $df;

                    if ($f < 0 || $f > 7) {
                        continue;
                    }

                    $to = $one + $df;
                    $target = $board[$to];

                    if ($target !== 0 ? ($target >> 3) === $enemy : $to === $position['ep']) {
                        self::pawnTo($moves, $from, $to);
                    }
                }

                continue;
            }

            if ($type === self::KNIGHT || $type === self::KING) {
                foreach ($type === self::KNIGHT ? self::KNIGHT_STEPS : self::KING_STEPS as [$dr, $df]) {
                    $r = $row + $dr;
                    $f = $file + $df;

                    if ($r < 0 || $r > 7 || $f < 0 || $f > 7) {
                        continue;
                    }

                    $target = $board[$r * 8 + $f];

                    if ($target === 0 || ($target >> 3) === $enemy) {
                        $moves[] = $from + ($r * 8 + $f) * 64;
                    }
                }

                if ($type === self::KNIGHT) {
                    continue;
                }

                // Castling: the king has not moved, the rook is at home,
                // nothing stands between them, and the king is not in check on
                // the way.
                $home = $turn === self::WHITE ? 60 : 4;
                $short = $turn === self::WHITE ? 1 : 4;
                $long = $turn === self::WHITE ? 2 : 8;
                $rook = ($turn << 3) + self::ROOK;

                if ($from === $home && ! self::isAttacked($board, $home, $enemy)) {
                    if (($position['castle'] & $short) && $board[$home + 1] === 0 && $board[$home + 2] === 0
                        && $board[$home + 3] === $rook && ! self::isAttacked($board, $home + 1, $enemy)) {
                        $moves[] = $home + ($home + 2) * 64;
                    }

                    if (($position['castle'] & $long) && $board[$home - 1] === 0 && $board[$home - 2] === 0 && $board[$home - 3] === 0
                        && $board[$home - 4] === $rook && ! self::isAttacked($board, $home - 1, $enemy)) {
                        $moves[] = $home + ($home - 2) * 64;
                    }
                }

                continue;
            }

            $lines = match ($type) {
                self::BISHOP => self::BISHOP_LINES,
                self::ROOK => self::ROOK_LINES,
                default => self::KING_STEPS,
            };

            foreach ($lines as [$dr, $df]) {
                $r = $row + $dr;
                $f = $file + $df;

                while ($r >= 0 && $r < 8 && $f >= 0 && $f < 8) {
                    $target = $board[$r * 8 + $f];

                    if ($target === 0) {
                        $moves[] = $from + ($r * 8 + $f) * 64;
                    } else {
                        if (($target >> 3) === $enemy) {
                            $moves[] = $from + ($r * 8 + $f) * 64;
                        }

                        break;
                    }

                    $r += $dr;
                    $f += $df;
                }
            }
        }

        return $moves;
    }

    /**
     * @param  array<int, int>  $moves
     */
    private static function pawnTo(array &$moves, int $from, int $to): void
    {
        $row = $to >> 3;

        if ($row === 0 || $row === 7) {
            foreach (self::PROMOTIONS as $promotion) {
                $moves[] = $from + $to * 64 + $promotion * 4096;
            }
        } else {
            $moves[] = $from + $to * 64;
        }
    }

    /** The position after a move. */
    public static function play(array $position, int $move): array
    {
        $board = $position['board'];
        $from = $move & 63;
        $to = ($move >> 6) & 63;
        $promotion = $move >> 12;
        $side = $position['turn'];
        $piece = $board[$from];
        $type = $piece & 7;
        $taken = $board[$to];
        $ep = -1;
        $half = $position['half'] + 1;

        if ($type === self::PAWN) {
            $half = 0;

            // Taking in passing: the pawn taken is beside the mover, not on
            // the square it lands on.
            if ($to === $position['ep'] && $taken === 0 && ($from & 7) !== ($to & 7)) {
                $board[($from >> 3) * 8 + ($to & 7)] = 0;
            }

            if ($to - $from === 16 || $from - $to === 16) {
                $ep = intdiv($from + $to, 2);
            }

            if ($promotion !== 0) {
                $piece = ($side << 3) + $promotion;
            }
        } elseif ($type === self::KING) {
            if ($to - $from === 2) {
                $board[$from + 1] = $board[$from + 3];
                $board[$from + 3] = 0;
            } elseif ($from - $to === 2) {
                $board[$from - 1] = $board[$from - 4];
                $board[$from - 4] = 0;
            }
        }

        if ($taken !== 0) {
            $half = 0;
        }

        $board[$to] = $piece;
        $board[$from] = 0;

        return [
            'board' => $board,
            'turn' => 1 - $side,
            'castle' => $position['castle'] & ~((self::RIGHTS_LOST[$from] ?? 0) | (self::RIGHTS_LOST[$to] ?? 0)),
            'ep' => $ep,
            'half' => $half,
            'full' => $position['full'] + ($side === self::BLACK ? 1 : 0),
        ];
    }

    /**
     * Every move the side to move may make, in the order described above.
     *
     * @return array<int, int>
     */
    public static function legalMoves(array $position): array
    {
        $side = $position['turn'];
        $legal = [];

        foreach (self::pseudoMoves($position) as $move) {
            $after = self::play($position, $move);

            if (! self::isAttacked($after['board'], self::kingSquare($after['board'], $side), 1 - $side)) {
                $legal[] = $move;
            }
        }

        return $legal;
    }

    /** Whether a move takes a piece, in passing included. */
    public static function isCapture(array $position, int $move): bool
    {
        $to = ($move >> 6) & 63;

        return $position['board'][$to] !== 0
            || (($position['board'][$move & 63] & 7) === self::PAWN && $to === $position['ep']);
    }

    /**
     * Neither side has enough left to give checkmate: bare kings, or one
     * knight or bishop more.
     *
     * @param  array<int, int>  $board
     */
    private static function tooLittleToMate(array $board): bool
    {
        $minor = 0;

        foreach ($board as $piece) {
            $type = $piece & 7;

            if ($piece === 0 || $type === self::KING) {
                continue;
            }

            if ($type !== self::KNIGHT && $type !== self::BISHOP) {
                return false;
            }

            $minor++;
        }

        return $minor <= 1;
    }

    /**
     * Where a game stands. `$seen` is how many times each position has come
     * up, this one included, by key().
     *
     * Checkmate and stalemate are about the side to move: it is that side
     * that is mated.
     *
     * @param  array<string, int>|null  $seen
     */
    public static function status(array $position, ?array $seen = null): string
    {
        if (self::legalMoves($position) === []) {
            return self::inCheck($position) ? self::CHECKMATE : self::STALEMATE;
        }

        if ($position['half'] >= 100) {
            return self::DRAW_FIFTY;
        }

        if (self::tooLittleToMate($position['board'])) {
            return self::DRAW_MATERIAL;
        }

        if ($seen !== null && ($seen[self::key($position)] ?? 0) >= 3) {
            return self::DRAW_REPETITION;
        }

        return self::PLAYING;
    }

    /** How many games of a given length there are from a position. For checking the rules against known counts. */
    public static function countGames(array $position, int $depth): int
    {
        if ($depth === 0) {
            return 1;
        }

        $moves = self::legalMoves($position);

        if ($depth === 1) {
            return count($moves);
        }

        $total = 0;

        foreach ($moves as $move) {
            $total += self::countGames(self::play($position, $move), $depth - 1);
        }

        return $total;
    }
}
