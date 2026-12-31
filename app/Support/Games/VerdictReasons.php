<?php

namespace App\Support\Games;

use Illuminate\Support\Str;

/**
 * The reasons a result was rejected or flagged, in words staff can read.
 *
 * A verdict stores short fixed words (`below_floor`, `trace_speed`). Those are
 * for code and for tests. This is the one place they are turned into sentences,
 * so every staff screen that shows a reason says the same thing about it.
 *
 * NEVER SHOWN TO A PLAYER. Somebody whose run is rejected is told only that it
 * could not be verified; which check caught it is exactly what a person sending
 * made-up times would like to know.
 *
 * A word that is not listed is still shown, tidied up, rather than hidden: a
 * game added later should not have its reasons vanish because nobody has
 * written them a sentence yet.
 */
final class VerdictReasons
{
    private const LABELS = [
        // The platform's own checks (ResultIntake).
        'late' => 'Arrived after the round had ended',
        'malformed' => 'No usable result was sent',
        'faster_than_clock' => 'Reported a longer time than really passed, as a slowed-down clock would',
        'below_floor' => 'Quicker than the stage can be driven flat out',
        'check_failed' => 'The game\'s own check could not be run',

        // The rally game's reading of the recording (TraceValidator).
        'trace_malformed' => 'The recording of the run was missing or unreadable',
        'trace_timing' => 'The recording\'s clock does not add up to the time claimed',
        'trace_start' => 'The recording does not begin on the start line',
        'trace_finish' => 'The recording never reaches the finish',
        'trace_speed' => 'The car moved further between two moments than it can',
        'trace_progress' => 'The car leapt forwards along the road',
        'trace_off_road' => 'The car was further from the road than the game allows',
        'trace_reset' => 'A return to the road did not happen the way the game does it',
        'trace_splits' => 'The sector times do not match where the car was',

        // The puzzle game's reading of the recording (PuzzleTraceValidator).
        'puzzle_malformed' => 'The recording of the run was missing or unreadable',
        'puzzle_pieces' => 'The recording does not place every piece exactly once',
        'puzzle_timing' => 'The last piece does not go in at the time claimed',
        'puzzle_overlap' => 'Two pieces were being carried at the same moment',
        'puzzle_drag' => 'A piece reached its place without being carried there',
        'puzzle_speed' => 'A piece crossed the board faster than a hand moves',

        // The chess game's reading of the recording (ChessTraceValidator).
        'chess_malformed' => 'The recording of the game was missing or unreadable',
        'chess_timing' => 'The times of the moves do not add up to the time claimed',
        'chess_illegal' => 'The player made a move the rules do not allow',
        'chess_reply' => 'The computer\'s moves are not the ones the computer plays',
        'chess_unfinished' => 'The game does not end with the computer checkmated',

        // The word game's reading of the recording (WordsTraceValidator).
        'words_malformed' => 'The recording of the game was missing or unreadable',
        'words_timing' => 'The times of the turns do not add up to the time the game took',
        'words_hand' => 'A letter was played that was not in the hand that played it',
        'words_board' => 'A turn was made that the board does not allow',
        'words_word' => 'A word was played that is not in the word list',
        'words_score' => 'The points reported are not the points the turns make',
        'words_turns' => 'More turns were taken than the round allows, or out of order',

        // Flags: the result counts, and is worth a look.
        'words_pace' => 'Every turn made faster than a person reads a board',
        'chess_pace' => 'Every move made faster than a person reads a board',
        'chess_regular' => 'Every move made after the same wait',
        'puzzle_pace' => 'Every piece placed faster than people manage',
        'puzzle_regular' => 'Pieces went in at an unnaturally even beat',
        'puzzle_order' => 'Every piece placed first time, in the order of the picture',
        'acceleration' => 'Gained speed faster than the engine can',
        'near_floor' => 'Very close to the quickest time possible',
        'clock_gap' => 'Reported long after the run could have ended',
    ];

    public static function label(string $reason): string
    {
        return self::LABELS[$reason] ?? Str::headline($reason);
    }

    /**
     * @param  array<int, string>|null  $reasons
     * @return array<int, string>
     */
    public static function labels(?array $reasons): array
    {
        return array_map(
            static fn ($reason) => self::label((string) $reason),
            array_values($reasons ?? []),
        );
    }
}
