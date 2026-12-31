<?php

namespace App\Games\Words;

/**
 * The rules of Smart Words, as the server knows them.
 *
 * THIS IS resources/js/games/words/core/rules.js AGAIN. The browser uses that
 * file to show a player what a turn is worth before they play it, and to run
 * the game against the computer; the server uses this to decide what a turn is
 * really worth. The two must agree on every board, and a fixture checks that
 * they do (tests/Fixtures/words/rules.json, written by
 * resources/js/games/words/tools/build-fixtures.mjs).
 *
 * A board is a string of size × size characters, row after row: a letter where
 * one lies and a dot where none does. A turn is a list of [row, column,
 * letter]. Whether a word is a word is not decided here: see
 * App\Support\Words\WordList.
 *
 * The board, its bonus squares and what each letter is worth are our own.
 */
final class WordsRules
{
    public const LANGUAGES = ['ms' => 'Bahasa Melayu', 'en' => 'English'];

    public const SIZES = [11, 13, 15];
    public const DEFAULT_SIZE = 13;

    /** How many letters a player holds. */
    public const HAND = 7;

    /** How many letters are in the bag for each size of board. */
    public const TILES = [11 => 60, 13 => 80, 15 => 100];

    /**
     * The bonus squares of each board, as steps from the centre: [far, near].
     * Each is mirrored eight ways, so the board looks the same from every side.
     */
    public const BONUS = [
        11 => ['W3' => [[5, 0]], 'W2' => [[0, 0], [2, 2], [4, 4]], 'L3' => [[5, 5], [3, 0]], 'L2' => [[1, 1], [4, 2]]],
        13 => ['W3' => [[6, 3]], 'W2' => [[0, 0], [4, 0], [2, 2], [5, 5]], 'L3' => [[6, 6], [5, 2]], 'L2' => [[1, 1], [3, 0], [6, 0], [4, 3]]],
        15 => ['W3' => [[7, 4]], 'W2' => [[0, 0], [5, 0], [2, 2], [4, 4], [6, 6]], 'L3' => [[7, 7], [6, 2]], 'L2' => [[1, 1], [7, 0], [5, 3], [3, 0]]],
    ];

    /** What each letter is worth, by how seldom the language uses it. */
    private const VALUE_GROUPS = [
        'ms' => [1 => 'ANIEUKMRT', 2 => 'LSGD', 3 => 'BPH', 4 => 'OY', 5 => 'JC', 6 => 'W', 8 => 'FV', 10 => 'ZQX'],
        'en' => [1 => 'ETAOINSRH', 2 => 'LDU', 3 => 'CMWG', 4 => 'FYPB', 5 => 'VK', 8 => 'JX', 10 => 'QZ'],
    ];

    /**
     * How many of each letter a bag of 100 holds. A smaller board has a
     * smaller bag in the same proportions. Bahasa Melayu has no Q and no X in
     * the bag: too few words use them.
     */
    private const COUNT_GROUPS = [
        'ms' => [18 => 'A', 8 => 'N', 7 => 'IE', 5 => 'KUMRT', 4 => 'LSGD', 3 => 'BPH', 2 => 'OY', 1 => 'JCWFVZ'],
        'en' => [12 => 'E', 9 => 'A', 8 => 'T', 7 => 'OIN', 6 => 'R', 5 => 'S', 4 => 'DLU', 3 => 'HCM', 2 => 'WFGYPB', 1 => 'VKJXQZ'],
    ];

    public const SHAPE = 'shape';
    public const CENTRE = 'centre';
    public const SHORT = 'short';
    public const APART = 'apart';

    /** What a player is told when a turn is not one the board allows. */
    public const MESSAGES = [
        self::SHAPE => 'Put the letters in one row or one column, with no empty square between them.',
        self::CENTRE => 'The first word has to cover the star in the middle.',
        self::SHORT => 'A word needs at least two letters.',
        self::APART => 'A new word has to join the letters already on the board.',
    ];

    public static function language(mixed $asked): string
    {
        return is_string($asked) && isset(self::LANGUAGES[$asked]) ? $asked : 'ms';
    }

    public static function size(mixed $asked): int
    {
        return in_array((int) $asked, self::SIZES, true) ? (int) $asked : self::DEFAULT_SIZE;
    }

    /** @return array<string, int> letter => points */
    public static function values(string $language): array
    {
        $values = [];

        foreach (self::VALUE_GROUPS[self::language($language)] as $points => $letters) {
            foreach (str_split($letters) as $letter) {
                $values[$letter] = $points;
            }
        }

        ksort($values);

        return $values;
    }

    /** @return array<string, int> letter => how many are in the bag for this board */
    public static function counts(string $language, int $size): array
    {
        $tiles = self::TILES[self::size($size)];
        $counts = [];

        foreach (self::COUNT_GROUPS[self::language($language)] as $of100 => $letters) {
            foreach (str_split($letters) as $letter) {
                $counts[$letter] = max(1, intdiv($of100 * $tiles + 50, 100));
            }
        }

        ksort($counts);

        // Rounding leaves a letter or two too many or too few. The commonest
        // letters each give or take one, so the bag holds exactly what it says.
        $order = array_keys($counts);
        usort($order, fn (string $a, string $b) => $counts[$b] <=> $counts[$a] ?: strcmp($a, $b));
        $off = array_sum($counts) - $tiles;

        for ($i = 0; $i < abs($off); $i++) {
            $counts[$order[$i % count($order)]] -= $off <=> 0;
        }

        return $counts;
    }

    /**
     * The bonus squares of a board: square number => W3, W2, L3 or L2.
     *
     * @return array<int, string>
     */
    public static function layout(int $size): array
    {
        $size = self::size($size);
        $centre = intdiv($size, 2);
        $layout = [];

        foreach (self::BONUS[$size] as $kind => $steps) {
            foreach ($steps as [$far, $near]) {
                foreach ([[$far, $near], [$near, $far]] as [$down, $across]) {
                    foreach ([-1, 1] as $v) {
                        foreach ([-1, 1] as $h) {
                            $layout[($centre + $v * $down) * $size + $centre + $h * $across] = $kind;
                        }
                    }
                }
            }
        }

        ksort($layout);

        return $layout;
    }

    public static function emptyBoard(int $size): string
    {
        return str_repeat('.', $size * $size);
    }

    /**
     * A full bag, shuffled: the letters in the order they will be drawn.
     *
     * The same language, size and seed always give the same bag, here and in
     * the browser.
     */
    public static function bag(string $language, int $size, int $seed): string
    {
        $letters = '';

        foreach (self::counts($language, $size) as $letter => $count) {
            $letters .= str_repeat($letter, $count);
        }

        return self::shuffle($letters, $seed);
    }

    public static function shuffle(string $letters, int $seed): string
    {
        $x = ($seed % 2147483646) + 1;

        for ($i = strlen($letters) - 1; $i > 0; $i--) {
            $x = ($x * 48271) % 2147483647;
            $j = $x % ($i + 1);

            [$letters[$i], $letters[$j]] = [$letters[$j], $letters[$i]];
        }

        return $letters;
    }

    /** What the letters left in a hand are worth. */
    public static function worth(string $letters, string $language): int
    {
        $values = self::values($language);
        $sum = 0;

        foreach (str_split($letters) as $letter) {
            $sum += $values[$letter] ?? 0;
        }

        return $sum;
    }

    /**
     * Tidy a turn as it arrived: [[row, column, letter], ...] or null when it
     * is not one.
     *
     * @return array<int, array{0: int, 1: int, 2: string}>|null
     */
    public static function tiles(mixed $given, int $size): ?array
    {
        if (! is_array($given) || $given === [] || count($given) > self::HAND) {
            return null;
        }

        $tiles = [];

        foreach ($given as $one) {
            if (! is_array($one) || count($one) !== 3) {
                return null;
            }

            [$row, $column, $letter] = array_values($one);

            if (! is_int($row) || ! is_int($column) || ! is_string($letter) || strlen($letter) !== 1
                || $row < 0 || $column < 0 || $row >= $size || $column >= $size || $letter < 'A' || $letter > 'Z') {
                return null;
            }

            $tiles[] = [$row, $column, $letter];
        }

        return $tiles;
    }

    /**
     * What a turn makes on a board.
     *
     * @param  array<int, array{0: int, 1: int, 2: string}>  $tiles  as tiles() returns them
     * @return array{error?: string, words?: array<int, array{0: string, 1: int}>, score?: int, board?: string}
     */
    public static function judge(string $board, int $size, array $tiles, string $language, int $bonus): array
    {
        if ($tiles === [] || count($tiles) > self::HAND) {
            return ['error' => self::SHAPE];
        }

        $new = [];
        $rows = [];
        $columns = [];
        $after = $board;

        foreach ($tiles as [$row, $column, $letter]) {
            $square = $row * $size + $column;

            if ($row < 0 || $column < 0 || $row >= $size || $column >= $size || $board[$square] !== '.' || isset($new[$square])) {
                return ['error' => self::SHAPE];
            }

            $new[$square] = true;
            $rows[$row] = true;
            $columns[$column] = true;
            $after[$square] = $letter;
        }

        if (count($rows) > 1 && count($columns) > 1) {
            return ['error' => self::SHAPE];
        }

        $first = trim($board, '.') === '';
        $centre = intdiv($size, 2) * $size + intdiv($size, 2);

        if ($first) {
            if (! isset($new[$centre])) {
                return ['error' => self::CENTRE];
            }

            if (count($tiles) < 2) {
                return ['error' => self::SHORT];
            }
        }

        // Along a row unless the letters are in one column and more than one row.
        $across = count($rows) === 1;
        $step = $across ? 1 : $size;
        $squares = array_keys($new);
        sort($squares);

        // No empty square between the first new letter and the last.
        for ($square = $squares[0]; $square <= $squares[count($squares) - 1]; $square += $step) {
            if ($after[$square] === '.') {
                return ['error' => self::SHAPE];
            }
        }

        $layout = self::layout($size);
        $values = self::values($language);
        $words = [];
        $joins = false;

        // The run of letters through a square in one direction: [first square, word, points].
        $run = function (int $through, int $step) use ($after, $size, $new, $layout, $values, &$joins): array {
            $sameLine = fn (int $a, int $b): bool => $step === 1 ? intdiv($a, $size) === intdiv($b, $size) : true;
            $start = $through;

            while ($start - $step >= 0 && $sameLine($start - $step, $through) && $after[$start - $step] !== '.') {
                $start -= $step;
            }

            $word = '';
            $points = 0;
            $times = 1;

            for ($square = $start; $square < $size * $size && $sameLine($square, $through) && $after[$square] !== '.'; $square += $step) {
                $letter = $after[$square];
                $worth = $values[$letter] ?? 0;

                if (isset($new[$square])) {
                    $kind = $layout[$square] ?? '';
                    $worth *= $kind === 'L2' ? 2 : ($kind === 'L3' ? 3 : 1);
                    $times *= $kind === 'W2' ? 2 : ($kind === 'W3' ? 3 : 1);
                } else {
                    $joins = true;
                }

                $word .= $letter;
                $points += $worth;
            }

            return [$start, $word, $points * $times];
        };

        [, $main, $mainPoints] = $run($squares[0], $step);

        if (strlen($main) >= 2) {
            $words[] = [$main, $mainPoints];
        }

        $cross = $across ? $size : 1;

        foreach ($squares as $square) {
            [, $word, $points] = $run($square, $cross);

            if (strlen($word) >= 2) {
                $words[] = [$word, $points];
            }
        }

        if ($words === []) {
            return ['error' => $first ? self::SHORT : self::APART];
        }

        if (! $first && ! $joins) {
            return ['error' => self::APART];
        }

        $score = array_sum(array_column($words, 1)) + (count($tiles) === self::HAND ? $bonus : 0);

        return ['words' => $words, 'score' => $score, 'board' => $after];
    }
}
