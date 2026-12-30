<?php

namespace Tests\Unit\Games;

use App\Games\Chess\ChessRules;
use App\Games\Chess\ChessTraceValidator;
use App\Games\Verdict;
use PHPUnit\Framework\TestCase;

/**
 * The check that decides whether a recorded game of chess was played against
 * the computer and won.
 *
 * The games under tests/Fixtures/chess are real: the browser's own rules and
 * computer played them, in Node (npm run build:chess-fixtures). They must
 * pass. Every other test takes a copy, spoils a single thing, and expects that
 * thing, by name, to be what the game is refused or flagged for.
 */
class ChessTraceValidatorTest extends TestCase
{
    private const FLOOR = 2500;

    /** Loading and the first look at the board: what the server's clock runs ahead of the game by. */
    private const LOADING = 4000;

    /** @return array{level: string, seed: int, result: int, trace: array<string, mixed>} */
    private static function game(string $level = 'medium'): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__, 3) . "/tests/Fixtures/chess/game-{$level}.json"), true);
    }

    private function check(array $game, ?int $result = null, ?int $serverElapsed = null, ?string $level = null, ?int $seed = null): Verdict
    {
        $result ??= $game['result'];

        return (new ChessTraceValidator($level ?? $game['level'], $seed ?? $game['seed'], 5, 30))->check(
            $game['trace'],
            $result,
            self::FLOOR,
            $serverElapsed ?? $result + self::LOADING,
        );
    }

    private function assertRejectedFor(string $reason, Verdict $verdict): void
    {
        $this->assertSame(Verdict::REJECTED, $verdict->status, 'reasons: ' . implode(', ', $verdict->reasons));
        $this->assertSame([$reason], $verdict->reasons);
    }

    public function test_a_game_really_won_is_accepted_on_every_level(): void
    {
        foreach (['easy', 'medium', 'hard'] as $level) {
            $verdict = $this->check(self::game($level));

            $this->assertSame(Verdict::ACCEPTED, $verdict->status, $level . ': ' . implode(', ', $verdict->reasons));
        }
    }

    public function test_a_recording_that_is_not_one_is_refused(): void
    {
        $game = self::game();

        foreach ([
            'no recording' => [],
            'another version' => ['v' => 2] + $game['trace'],
            'moves that are not a list' => ['moves' => 'e2e4'] + $game['trace'],
            'a move that is not a number' => ['moves' => [['e2e4', 900]]] + $game['trace'],
            'a move with no time' => ['moves' => [[796]]] + $game['trace'],
            'no moves at all' => ['moves' => []] + $game['trace'],
            'far too many moves' => ['moves' => array_fill(0, 401, [796, 900])] + $game['trace'],
        ] as $what => $trace) {
            $this->assertRejectedFor(ChessTraceValidator::MALFORMED, $this->check(['trace' => $trace] + $game), $what);
        }
    }

    public function test_the_last_move_has_to_be_made_at_the_time_claimed(): void
    {
        $game = self::game();

        $this->assertRejectedFor(ChessTraceValidator::TIMING, $this->check($game, $game['result'] - 5000));
        $this->assertSame(Verdict::ACCEPTED, $this->check($game, $game['result'] + 100)->status);
    }

    public function test_time_does_not_run_backwards(): void
    {
        $game = self::game();
        $game['trace']['moves'][4][1] = $game['trace']['moves'][3][1] - 1;

        $this->assertRejectedFor(ChessTraceValidator::TIMING, $this->check($game));
    }

    public function test_the_computer_is_never_quicker_than_the_browser_lets_it_be(): void
    {
        $game = self::game();
        $game['trace']['moves'][3][1] = $game['trace']['moves'][2][1] + 20;

        $this->assertRejectedFor(ChessTraceValidator::TIMING, $this->check($game));
    }

    public function test_a_move_the_rules_do_not_allow_is_refused(): void
    {
        $game = self::game();

        // The king's pawn straight to the fifth row.
        $game['trace']['moves'][0][0] = 52 + 28 * 64;

        $this->assertRejectedFor(ChessTraceValidator::ILLEGAL, $this->check($game));
    }

    public function test_the_computers_moves_have_to_be_the_computers(): void
    {
        $game = self::game();
        $position = ChessRules::play(ChessRules::start(), $game['trace']['moves'][0][0]);
        $played = $game['trace']['moves'][1][0];

        // Any other legal reply: a helpful one, say.
        $other = array_values(array_filter(ChessRules::legalMoves($position), fn (int $move) => $move !== $played))[0];
        $game['trace']['moves'][1][0] = $other;

        $this->assertRejectedFor(ChessTraceValidator::REPLY, $this->check($game));
    }

    public function test_a_game_won_against_another_level_or_another_rounds_computer_is_refused(): void
    {
        $game = self::game('easy');

        $this->assertRejectedFor(ChessTraceValidator::REPLY, $this->check($game, level: 'hard'));
        $this->assertRejectedFor(ChessTraceValidator::REPLY, $this->check($game, seed: $game['seed'] + 1));
    }

    public function test_a_game_that_stops_before_checkmate_is_not_a_win(): void
    {
        $game = self::game();
        $game['trace']['moves'] = array_slice($game['trace']['moves'], 0, -2);
        $result = $game['trace']['moves'][count($game['trace']['moves']) - 1][1];

        $this->assertRejectedFor(ChessTraceValidator::UNFINISHED, $this->check($game, $result));
    }

    public function test_a_game_that_is_over_has_no_more_moves(): void
    {
        // Checkmate, and then two moves more, to finish at a time of one's choosing.
        $game = self::game();
        $last = $game['trace']['moves'][count($game['trace']['moves']) - 1];

        $game['trace']['moves'][] = [$game['trace']['moves'][1][0], $last[1] + 500];
        $game['trace']['moves'][] = [$last[0], $last[1] + 2500];

        $this->assertRejectedFor(ChessTraceValidator::UNFINISHED, $this->check($game, $last[1] + 2500));
    }

    public function test_a_recording_that_ends_on_the_computers_move_is_not_a_win(): void
    {
        // A game that was lost, or left, ends on the computer's move.
        $game = self::game();
        $game['trace']['moves'] = array_slice($game['trace']['moves'], 0, -1);
        $result = $game['trace']['moves'][count($game['trace']['moves']) - 1][1];

        $this->assertRejectedFor(ChessTraceValidator::MALFORMED, $this->check($game, $result));
    }

    public function test_a_game_played_faster_than_a_board_can_be_read_is_flagged(): void
    {
        $game = self::game();
        $at = 0;

        foreach ($game['trace']['moves'] as $index => &$move) {
            $at += $index % 2 === 0 ? 60 + ($index * 37) % 90 : 320;
            $move[1] = $at;
        }

        $verdict = $this->check($game, $at);

        $this->assertSame(Verdict::FLAGGED, $verdict->status);
        $this->assertContains(ChessTraceValidator::PACE, $verdict->reasons);
    }

    public function test_every_move_after_the_same_wait_is_flagged(): void
    {
        $game = self::game();
        $at = 0;

        foreach ($game['trace']['moves'] as $index => &$move) {
            $at += $index % 2 === 0 ? 2000 + $index % 3 : 500;
            $move[1] = $at;
        }

        $verdict = $this->check($game, $at);

        $this->assertSame(Verdict::FLAGGED, $verdict->status);
        $this->assertSame([ChessTraceValidator::REGULAR], $verdict->reasons);
    }

    public function test_a_result_reported_long_after_the_game_ended_is_flagged(): void
    {
        $game = self::game();
        $verdict = $this->check($game, serverElapsed: $game['result'] + 31001);

        $this->assertSame(Verdict::FLAGGED, $verdict->status);
        $this->assertSame([ChessTraceValidator::CLOCK_GAP], $verdict->reasons);
    }
}
