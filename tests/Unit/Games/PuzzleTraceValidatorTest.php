<?php

namespace Tests\Unit\Games;

use App\Games\Puzzle\PuzzleGrid;
use App\Games\Puzzle\PuzzleTraceValidator;
use PHPUnit\Framework\TestCase;

/**
 * The check that decides whether a recorded puzzle run could have been made by
 * a person.
 *
 * The recording under tests/Fixtures/puzzle is real: the game's own board and
 * trace wrote it, in Node (npm run build:puzzle-fixtures). It must pass. Every
 * other test takes a copy, spoils a single thing, and expects that thing, by
 * name, to be what the run is refused or flagged for.
 */
class PuzzleTraceValidatorTest extends TestCase
{
    private const COUNT = 20;

    /** Loading and the countdown: what the server's clock runs ahead of the run by. */
    private const LOADING = 4000;

    /** @return array{result: int, trace: array<string, mixed>} */
    private static function recording(): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/tests/Fixtures/puzzle/trace-20-clean.json'), true);
    }

    private function check(array $run, ?int $result = null, ?int $serverElapsed = null, int $count = self::COUNT)
    {
        $result ??= $run['result'];

        return (new PuzzleTraceValidator($count, 5, 30))->check(
            $run['trace'],
            $result,
            PuzzleGrid::floorMs($count),
            $serverElapsed ?? $result + self::LOADING,
        );
    }

    /**
     * A run a script would write: every piece first time, one after the other.
     *
     * @param  callable(int): int  $gap  milliseconds of looking before piece n
     * @param  array<int, int>|null  $order
     * @return array{result: int, trace: array<string, mixed>}
     */
    private static function written(int $count, callable $gap, ?array $order = null, int $carry = 500): array
    {
        $moves = [];
        $at = 0;

        foreach ($order ?? range(0, $count - 1) as $n => $piece) {
            $at += $gap($n);
            $moves[] = [$piece, $at, $at + $carry, 600, 24, 1];
            $at += $carry;
        }

        return ['result' => $at, 'trace' => ['v' => 1, 'pieces' => $count, 'moves' => $moves]];
    }

    /** Gaps that swing the way a person's do. */
    private static function uneven(int $n): int
    {
        return [1400, 3800, 900, 5200, 2100, 700, 4400, 1800, 2900, 1100][$n % 10];
    }

    /** An order that is not the order of the picture. */
    private static function shuffled(int $count): array
    {
        $order = range(0, $count - 1);

        return array_merge(array_slice($order, 7), array_slice($order, 0, 7));
    }

    public function test_the_recorded_run_is_accepted(): void
    {
        $run = self::recording();

        $this->assertSame(self::COUNT, $run['trace']['pieces']);
        $this->assertGreaterThan(20, count($run['trace']['moves']), 'the recording has misses in it, as a person\'s does');

        $verdict = $this->check($run);

        $this->assertTrue($verdict->isAccepted(), implode(', ', $verdict->reasons));
    }

    public function test_a_recording_that_is_not_one_is_refused(): void
    {
        $run = self::recording();

        $spoiled = [
            'no trace' => [],
            'wrong version' => ['v' => 2] + $run['trace'],
            'wrong number of pieces' => ['pieces' => 30] + $run['trace'],
            'moves not a list' => ['moves' => 'all of them'] + $run['trace'],
            'no moves' => ['moves' => []] + $run['trace'],
            'a short row' => ['moves' => [[0, 100, 500, 600, 20]]] + $run['trace'],
            'a decimal' => ['moves' => [[0, 100.5, 500, 600, 20, 1]]] + $run['trace'],
            'a negative' => ['moves' => [[0, -1, 500, 600, 20, 1]]] + $run['trace'],
            'a piece that does not exist' => ['moves' => [[20, 100, 500, 600, 20, 1]]] + $run['trace'],
            'put down before picked up' => ['moves' => [[0, 500, 100, 600, 20, 1]]] + $run['trace'],
            'locked twice over' => ['moves' => [[0, 100, 500, 600, 20, 2]]] + $run['trace'],
            'too many rows' => ['moves' => array_fill(0, 3001, [0, 100, 500, 600, 20, 0])] + $run['trace'],
        ];

        foreach ($spoiled as $what => $trace) {
            $verdict = $this->check(['result' => $run['result'], 'trace' => $trace]);

            $this->assertSame([PuzzleTraceValidator::MALFORMED], $verdict->reasons, $what);
        }
    }

    public function test_a_run_that_leaves_a_piece_out_is_refused(): void
    {
        $run = self::recording();

        // The last piece but one never goes in.
        $moves = $run['trace']['moves'];
        array_splice($moves, count($moves) - 2, 1);
        $run['trace']['moves'] = $moves;

        $this->assertSame([PuzzleTraceValidator::PIECES], $this->check($run)->reasons);
    }

    public function test_a_piece_cannot_move_again_once_it_is_in_its_place(): void
    {
        $run = self::written(20, self::uneven(...), self::shuffled(20));

        // Piece 7 goes in first; here it is picked up again straight after.
        $first = $run['trace']['moves'][0];
        array_splice($run['trace']['moves'], 1, 0, [[$first[0], $first[2] + 10, $first[2] + 200, 80, 6, 0]]);

        $this->assertSame([PuzzleTraceValidator::PIECES], $this->check($run)->reasons);
    }

    public function test_two_pieces_cannot_be_in_the_hand_at_once(): void
    {
        $run = self::recording();

        // The second move starts before the first has ended.
        $run['trace']['moves'][1][1] = $run['trace']['moves'][0][2] - 50;

        $this->assertSame([PuzzleTraceValidator::OVERLAP], $this->check($run)->reasons);
    }

    public function test_the_time_claimed_is_when_the_last_piece_went_in(): void
    {
        $run = self::recording();

        // Claiming ten seconds less than the recording shows.
        $this->assertSame([PuzzleTraceValidator::TIMING], $this->check($run, $run['result'] - 10000)->reasons);

        // And a recording whose last row is a miss never finished at all.
        $moves = $run['trace']['moves'];
        $last = $moves[count($moves) - 1];
        $moves[] = [$last[0] === 0 ? 1 : 0, $last[2] + 100, $last[2] + 400, 200, 9, 0];
        $run['trace']['moves'] = $moves;

        $this->assertNotSame([], $this->check($run, $last[2] + 400)->reasons);
        $this->assertTrue($this->check($run, $last[2] + 400)->isRejected());
    }

    public function test_a_few_milliseconds_of_rounding_at_the_finish_are_allowed(): void
    {
        $run = self::recording();

        $this->assertTrue($this->check($run, $run['result'] + 120)->counts());
    }

    public function test_a_piece_that_was_never_carried_is_refused(): void
    {
        foreach ([[3, 0], [2, 20], [4, 1]] as [$column, $value]) {
            $run = self::recording();

            // Find a piece that went in first time and take away its journey.
            foreach ($run['trace']['moves'] as $index => $move) {
                $moves = array_filter($run['trace']['moves'], fn ($other) => $other[0] === $move[0]);

                if (count($moves) === 1) {
                    if ($column === 2) {
                        $run['trace']['moves'][$index][2] = $move[1] + $value;
                    } else {
                        $run['trace']['moves'][$index][$column] = $value;
                    }

                    break;
                }
            }

            $verdict = $this->check($run, $run['trace']['moves'][count($run['trace']['moves']) - 1][2]);

            $this->assertSame([PuzzleTraceValidator::DRAG], $verdict->reasons, "column {$column}");
        }
    }

    public function test_a_piece_nudged_home_after_a_miss_is_not_mistaken_for_one_never_carried(): void
    {
        $run = self::written(20, self::uneven(...), self::shuffled(20));

        // The first piece is dropped beside its place, then nudged in: the
        // second move is short and quick, and the two together are a journey.
        $first = $run['trace']['moves'][0];
        $run['trace']['moves'][0][5] = 0;
        array_splice($run['trace']['moves'], 1, 0, [[$first[0], $first[2] + 300, $first[2] + 340, 12, 1, 1]]);

        // Everything after moves on by what the nudge took.
        foreach ($run['trace']['moves'] as $index => $move) {
            if ($index > 1) {
                $run['trace']['moves'][$index][1] += 340;
                $run['trace']['moves'][$index][2] += 340;
            }
        }

        $verdict = $this->check($run, $run['result'] + 340);

        $this->assertTrue($verdict->counts(), implode(', ', $verdict->reasons));
    }

    public function test_a_piece_cannot_cross_the_board_faster_than_a_hand(): void
    {
        $run = self::recording();

        // Across the whole board and back in five milliseconds.
        $run['trace']['moves'][3][3] = 2400;
        $run['trace']['moves'][3][2] = $run['trace']['moves'][3][1] + 5;

        $this->assertSame([PuzzleTraceValidator::SPEED], $this->check($run)->reasons);
    }

    public function test_a_run_quicker_than_people_manage_is_flagged_and_still_counts(): void
    {
        // Half a second a piece, unevenly, out of order: possible, and nobody has done it.
        $run = self::written(20, fn (int $n) => [120, 380, 90, 420, 200][$n % 5], self::shuffled(20), 300);

        $verdict = $this->check($run);

        $this->assertTrue($verdict->isFlagged());
        $this->assertContains(PuzzleTraceValidator::PACE, $verdict->reasons);
    }

    public function test_pieces_going_in_at_an_even_beat_are_flagged(): void
    {
        $run = self::written(20, fn () => 2000, self::shuffled(20));

        $verdict = $this->check($run);

        $this->assertTrue($verdict->isFlagged());
        $this->assertSame([PuzzleTraceValidator::REGULAR], $verdict->reasons);
    }

    public function test_every_piece_first_time_in_the_order_of_the_picture_is_flagged(): void
    {
        $run = self::written(20, self::uneven(...));

        $verdict = $this->check($run);

        $this->assertTrue($verdict->isFlagged());
        $this->assertSame([PuzzleTraceValidator::ORDER], $verdict->reasons);
    }

    public function test_the_checks_for_a_pattern_are_not_run_on_a_handful_of_pieces(): void
    {
        // Six pieces in order at an even beat: a child does this honestly.
        $run = self::written(6, fn () => 2000);

        $this->assertTrue($this->check($run, count: 6)->isAccepted());
    }

    public function test_a_run_close_to_the_quickest_possible_is_flagged(): void
    {
        // 300 ms a piece is the floor; this is just over it.
        $run = self::written(20, fn (int $n) => [10, 30, 5, 25, 20][$n % 5], self::shuffled(20), 290);

        $verdict = $this->check($run);

        $this->assertTrue($verdict->isFlagged());
        $this->assertContains(PuzzleTraceValidator::NEAR_FLOOR, $verdict->reasons);
    }

    public function test_a_run_reported_long_after_it_ended_is_flagged(): void
    {
        $run = self::recording();

        $verdict = $this->check($run, serverElapsed: $run['result'] + 45000);

        $this->assertSame([PuzzleTraceValidator::CLOCK_GAP], $verdict->reasons);
        $this->assertTrue($verdict->counts());
    }
}
