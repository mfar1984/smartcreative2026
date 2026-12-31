<?php

namespace App\Games\Words;

use App\Games\Verdict;
use App\Support\Words\WordList;

/**
 * Reads the recording of a game against the computer and says whether the
 * points reported were really made.
 *
 * A recording is every turn of both sides, with the time it was taken:
 *
 *   { v: 1, moves: [[who, type, what, at], ...] }
 *
 *   who   0 the player, 1 the computer. The player goes first and they take turns.
 *   type  'p' letters placed, 's' letters swapped, 'x' a pass
 *   what  for 'p' [[row, column, letter], ...]; for 's' the letters handed back; for 'x' nothing
 *   at    milliseconds since the game began
 *
 * (see resources/js/games/words/core/solo.js). The game is played again from
 * it: the bag is shuffled from the round's seed as the browser shuffled it,
 * both hands are dealt and refilled from it, every letter placed has to be in
 * the hand that placed it, every turn has to be one the board allows, every
 * word made has to be in the word list, and the player's points have to add up
 * to the result. What it cannot say is who, or what, chose the player's words;
 * the flag is for a game played faster than anybody reads a board.
 *
 * The computer's turns are checked the same way as the player's, but not
 * whether they were the turns the computer would have chosen: its points are
 * not what is ranked.
 */
final class WordsTraceValidator
{
    // Rejected. Each is the first thing that failed.
    public const MALFORMED = 'words_malformed';
    public const TIMING = 'words_timing';
    public const HAND = 'words_hand';
    public const BOARD = 'words_board';
    public const WORD = 'words_word';
    public const SCORE = 'words_score';
    public const TURNS = 'words_turns';

    // Flagged. The result counts.
    public const PACE = 'words_pace';
    public const CLOCK_GAP = 'clock_gap';

    private const VERSION = 1;

    /** A turn can be reported a little after the server thinks the run ended. */
    private const TIME_TOLERANCE_MS = 3000;

    /** Under this a turn, over the whole game, nobody is reading the board. */
    private const PACE_MS_A_TURN = 1500;

    public function __construct(
        private readonly string $language,
        private readonly int $size,
        private readonly int $seed,
        private readonly int $turns,
        private readonly int $bonus,
        private readonly int $clockGapSeconds,
    ) {
    }

    public function check(array $trace, int $result, int $serverElapsed): Verdict
    {
        $moves = $this->moves($trace);

        if ($moves === null) {
            return Verdict::rejected(self::MALFORMED);
        }

        $last = 0;

        foreach ($moves as [, , , $at]) {
            if ($at < $last) {
                return Verdict::rejected(self::TIMING);
            }

            $last = $at;
        }

        if ($last > $serverElapsed + self::TIME_TOLERANCE_MS) {
            return Verdict::rejected(self::TIMING);
        }

        $bag = WordsRules::bag($this->language, $this->size, $this->seed);
        $hands = [substr($bag, 0, WordsRules::HAND), substr($bag, WordsRules::HAND, WordsRules::HAND)];
        $bag = (string) substr($bag, 2 * WordsRules::HAND);
        $board = WordsRules::emptyBoard($this->size);
        $scores = [0, 0];
        $played = 0;
        $words = [];

        foreach ($moves as $index => [$who, $type, $what]) {
            // They take turns, the player first.
            if ($who !== $index % 2) {
                return Verdict::rejected(self::TURNS);
            }

            if ($who === 0 && ++$played > $this->turns) {
                return Verdict::rejected(self::TURNS);
            }

            if ($type === 'x') {
                continue;
            }

            $letters = $type === 's' ? str_split($what) : array_column($what, 2);
            $hand = $hands[$who];

            foreach ($letters as $letter) {
                $at = strpos($hand, $letter);

                if ($at === false) {
                    return Verdict::rejected(self::HAND);
                }

                $hand = substr_replace($hand, '', $at, 1);
            }

            if ($type === 's') {
                if (strlen($bag) < WordsRules::HAND) {
                    return Verdict::rejected(self::BOARD);
                }

                // New letters off the top, the old ones underneath: the same
                // every time, so the recording can be followed.
                $hands[$who] = $hand . substr($bag, 0, count($letters));
                $bag = substr($bag, count($letters)) . $what;

                continue;
            }

            $judged = WordsRules::judge($board, $this->size, $what, $this->language, $this->bonus);

            if (isset($judged['error'])) {
                return Verdict::rejected(self::BOARD);
            }

            foreach ($judged['words'] as [$word]) {
                $words[$word] = true;
            }

            $board = $judged['board'];
            $scores[$who] += $judged['score'];
            $hands[$who] = $hand . substr($bag, 0, count($letters));
            $bag = (string) substr($bag, count($letters));
        }

        if ($played === 0 || $scores[0] !== $result) {
            return Verdict::rejected(self::SCORE);
        }

        // One question to the list for the whole game.
        if (WordList::missing($this->language, array_keys($words)) !== []) {
            return Verdict::rejected(self::WORD);
        }

        $flags = [];

        if ($last < $played * self::PACE_MS_A_TURN) {
            $flags[] = self::PACE;
        }

        if ($serverElapsed - $last > $this->clockGapSeconds * 1000) {
            $flags[] = self::CLOCK_GAP;
        }

        return Verdict::fromFlags($flags);
    }

    /**
     * The turns, if the recording is one this game writes; null otherwise.
     *
     * @return array<int, array{0: int, 1: string, 2: mixed, 3: int}>|null
     */
    private function moves(array $trace): ?array
    {
        if (($trace['v'] ?? null) !== self::VERSION || ! is_array($trace['moves'] ?? null)) {
            return null;
        }

        // The player's turns and the computer's answers, and no more.
        if ($trace['moves'] === [] || count($trace['moves']) > 2 * $this->turns) {
            return null;
        }

        $moves = [];

        foreach ($trace['moves'] as $move) {
            if (! is_array($move) || count($move) !== 4) {
                return null;
            }

            [$who, $type, $what, $at] = array_values($move);

            if (! in_array($who, [0, 1], true) || ! is_int($at) || $at < 0) {
                return null;
            }

            if ($type === 'p') {
                $what = WordsRules::tiles($what, $this->size);
            } elseif ($type === 's') {
                $what = is_string($what) && $what !== '' && strlen($what) <= WordsRules::HAND && ctype_upper($what) ? $what : null;
            } elseif ($type === 'x') {
                $what = '';
            } else {
                return null;
            }

            if ($what === null) {
                return null;
            }

            $moves[] = [$who, $type, $what, $at];
        }

        return $moves;
    }
}
