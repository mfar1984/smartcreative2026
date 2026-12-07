<?php

namespace Tests\Unit\Games;

use App\Games\Rally\TraceValidator;
use App\Games\Verdict;
use PHPUnit\Framework\TestCase;

/**
 * The check that decides whether a recorded run could have been driven.
 *
 * The two recordings under tests/Fixtures/rally are real: the game's own
 * driving model produced them, in Node (npm run build:trace-fixtures). They
 * must pass. Every other test takes a copy of one, spoils a single thing, and
 * expects that thing, by name, to be what the run is refused for. A check that
 * refuses for the wrong reason is a check nobody can tune.
 */
class TraceValidatorTest extends TestCase
{
    private const FLOOR = 45000;

    /** A plausible gap between the server's clock and the run: loading and the countdown. */
    private const LOADING = 4000;

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    private static function stage(): array
    {
        return json_decode((string) file_get_contents(self::root() . '/resources/games/rally/stages/s01.json'), true);
    }

    /** @return array{result: int, splits: array<int, int>, trace: array<string, mixed>} */
    private static function recording(string $name): array
    {
        return json_decode((string) file_get_contents(self::root() . "/tests/Fixtures/rally/trace-s01-$name.json"), true);
    }

    private function judge(array $run, ?array $stage = null, int $floor = self::FLOOR, ?int $elapsed = null, int $nearFloor = 8, int $gap = 20): Verdict
    {
        $validator = new TraceValidator($stage ?? self::stage(), 50.0, $nearFloor, $gap);

        return $validator->check(
            $run['trace'],
            $run['result'],
            $run['splits'],
            $floor,
            $elapsed ?? $run['result'] + self::LOADING,
        );
    }

    private function assertRejectedFor(string $reason, Verdict $verdict): void
    {
        $this->assertSame(Verdict::REJECTED, $verdict->status, 'The run should have been rejected.');
        $this->assertSame([$reason], $verdict->reasons);
    }

    /* ---------------------------------------------------------------------
     | Runs that were really driven
     * ------------------------------------------------------------------ */

    public function test_a_clean_run_is_accepted(): void
    {
        $verdict = $this->judge(self::recording('clean'));

        $this->assertSame(Verdict::ACCEPTED, $verdict->status);
        $this->assertSame([], $verdict->reasons);
    }

    public function test_a_run_that_left_the_road_and_was_put_back_is_accepted(): void
    {
        $run = self::recording('reset');

        $this->assertCount(1, $run['trace']['resets'], 'The fixture is meant to hold one return to the road.');
        $this->assertSame(Verdict::ACCEPTED, $this->judge($run)->status);
    }

    /* ---------------------------------------------------------------------
     | The shape of what was sent
     * ------------------------------------------------------------------ */

    public function test_nothing_at_all_is_malformed_and_not_an_error(): void
    {
        $validator = new TraceValidator(self::stage(), 50.0, 8, 20);

        $this->assertRejectedFor(TraceValidator::MALFORMED, $validator->check([], 78165, [], self::FLOOR, 80000));
    }

    public function test_an_unknown_version_is_malformed(): void
    {
        $run = self::recording('clean');
        $run['trace']['v'] = 2;

        $this->assertRejectedFor(TraceValidator::MALFORMED, $this->judge($run));
    }

    public function test_samples_that_are_not_a_list_are_malformed(): void
    {
        foreach (['a string', 12, null, ['first' => [0, 0, 0, 0]], [[0, 0, 0, 0]]] as $samples) {
            $run = self::recording('clean');
            $run['trace']['samples'] = $samples;

            $this->assertRejectedFor(TraceValidator::MALFORMED, $this->judge($run));
        }
    }

    public function test_a_sample_that_is_not_four_whole_numbers_is_malformed(): void
    {
        foreach ([[100, 0, 0], [100, 0.5, 0, 0], [100, '12', 0, 0], [100, 0, 0, 0, 0], 'x', [100, 0, PHP_INT_MAX, 0]] as $sample) {
            $run = self::recording('clean');
            $run['trace']['samples'][1] = $sample;

            $this->assertRejectedFor(TraceValidator::MALFORMED, $this->judge($run));
        }
    }

    public function test_the_wrong_number_of_splits_is_malformed(): void
    {
        $run = self::recording('clean');
        array_pop($run['trace']['splits']);

        $this->assertRejectedFor(TraceValidator::MALFORMED, $this->judge($run));
    }

    public function test_a_reset_that_is_not_two_whole_numbers_is_malformed(): void
    {
        $run = self::recording('clean');
        $run['trace']['resets'] = [[20000]];

        $this->assertRejectedFor(TraceValidator::MALFORMED, $this->judge($run));
    }

    /* ---------------------------------------------------------------------
     | Time
     * ------------------------------------------------------------------ */

    public function test_a_total_that_is_not_the_time_claimed_is_refused(): void
    {
        $run = self::recording('clean');
        $run['result'] -= 1000;

        $this->assertRejectedFor(TraceValidator::TIMING, $this->judge($run));
    }

    public function test_a_stretch_cut_out_of_the_middle_is_refused(): void
    {
        // Ten seconds removed and the clock closed up behind them: the times
        // still rise, but they are no longer a tenth of a second apart.
        $run = self::recording('clean');
        array_splice($run['trace']['samples'], 300, 100);

        $this->assertRejectedFor(TraceValidator::TIMING, $this->judge($run));
    }

    public function test_sample_times_that_do_not_rise_evenly_are_refused(): void
    {
        $run = self::recording('clean');
        $run['trace']['samples'][40][0] += 30;

        $this->assertRejectedFor(TraceValidator::TIMING, $this->judge($run));
    }

    public function test_a_last_sample_that_is_not_at_the_total_is_refused(): void
    {
        $run = self::recording('clean');
        $final = count($run['trace']['samples']) - 1;
        $run['trace']['samples'][$final][0] -= 10;

        $this->assertRejectedFor(TraceValidator::TIMING, $this->judge($run));
    }

    /* ---------------------------------------------------------------------
     | Start and finish
     * ------------------------------------------------------------------ */

    public function test_a_run_that_does_not_begin_on_the_start_line_is_refused(): void
    {
        $run = self::recording('clean');
        $run['trace']['samples'][0][1] += 300;

        $this->assertRejectedFor(TraceValidator::START, $this->judge($run));
    }

    public function test_a_run_that_never_crosses_the_finish_is_refused(): void
    {
        // The last sample left where the one before it was: short of the line.
        $run = self::recording('clean');
        $samples = &$run['trace']['samples'];
        $final = count($samples) - 1;

        $samples[$final][1] = $samples[$final - 1][1];
        $samples[$final][2] = $samples[$final - 1][2];

        $this->assertRejectedFor(TraceValidator::FINISH, $this->judge($run));
    }

    /* ---------------------------------------------------------------------
     | Speed, the road, and distance along it
     * ------------------------------------------------------------------ */

    public function test_a_sample_out_of_reach_of_the_one_before_is_refused(): void
    {
        // One sample pushed eight metres further down the road than the car
        // could have got in a tenth of a second.
        $run = self::recording('clean');
        $samples = &$run['trace']['samples'];

        $heading = deg2rad($samples[200][3] / 10);
        $samples[200][1] += (int) round(sin($heading) * 800);
        $samples[200][2] += (int) round(cos($heading) * 800);

        $this->assertRejectedFor(TraceValidator::SPEED, $this->judge($run));
    }

    public function test_a_jump_with_no_return_to_the_road_declared_is_refused(): void
    {
        // The real jump of the reset run, with the entry that explains it removed.
        $run = self::recording('reset');
        $run['trace']['resets'] = [];

        $this->assertRejectedFor(TraceValidator::SPEED, $this->judge($run));
    }

    public function test_a_sample_too_far_from_the_road_is_refused(): void
    {
        // Fifteen metres to the side of where the car was.
        $run = self::recording('clean');
        $samples = &$run['trace']['samples'];

        $heading = deg2rad($samples[200][3] / 10);
        $samples[200][1] += (int) round(cos($heading) * 1500);
        $samples[200][2] -= (int) round(sin($heading) * 1500);

        $this->assertRejectedFor(TraceValidator::OFF_ROAD, $this->judge($run));
    }

    public function test_a_leap_along_the_road_is_refused(): void
    {
        /*
         | A stage made for this one test: 100 m up, a tight turn, 100 m back
         | down, six metres apart. A car on the way up that sidesteps three and
         | a half metres is now nearer the way down, fifty metres further along,
         | having moved four. No speed limit is broken; only the distance along
         | the road gives it away.
         */
        $centreline = [];

        for ($z = 0; $z <= 100; $z += 5) {
            $centreline[] = [0, $z, 0];
        }

        $centreline[] = [3, 104, 0];

        for ($z = 100; $z >= 0; $z -= 5) {
            $centreline[] = [6, $z, 0];
        }

        $stage = [
            'centreline' => $centreline,
            'step_m' => 5,
            'length_m' => (count($centreline) - 1) * 5,
            'sectors' => [200, 202, 204, 206, (count($centreline) - 1) * 5],
        ];

        // Two metres every tenth of a second up the first leg, then the sidestep.
        $samples = [];

        for ($i = 0; $i <= 40; $i++) {
            $samples[] = [$i * 100, 0, $i * 200, 0];
        }

        $samples[] = [4100, 350, 8200, 0];
        $samples[] = [4150, 350, 8300, 0];

        $run = [
            'result' => 4150,
            'splits' => [1000, 2000, 3000, 4000, 4150],
            'trace' => ['v' => 1, 'samples' => $samples, 'resets' => [], 'splits' => [1000, 2000, 3000, 4000, 4150], 'total' => 4150],
        ];

        $this->assertRejectedFor(TraceValidator::PROGRESS, $this->judge($run, $stage, floor: 1000));
    }

    /* ---------------------------------------------------------------------
     | Returns to the road
     * ------------------------------------------------------------------ */

    public function test_a_return_to_the_road_that_lands_somewhere_else_is_refused(): void
    {
        // A "return" declared in the middle of a clean run, to a place 500 m back.
        $run = self::recording('clean');
        $run['trace']['resets'] = [[20050, 0]];

        $this->assertRejectedFor(TraceValidator::RESET, $this->judge($run));
    }

    public function test_a_return_to_the_road_without_the_wait_is_refused(): void
    {
        // The car creeps forwards during the two seconds it should be held.
        $run = self::recording('reset');
        $samples = &$run['trace']['samples'];
        [$resetMs] = $run['trace']['resets'][0];

        $landing = (int) ceil($resetMs / 100);
        $heading = deg2rad($samples[$landing][3] / 10);

        for ($step = 1; $step <= 15; $step++) {
            $samples[$landing + $step][1] += (int) round(sin($heading) * 20 * $step);
            $samples[$landing + $step][2] += (int) round(cos($heading) * 20 * $step);
        }

        $this->assertRejectedFor(TraceValidator::RESET, $this->judge($run));
    }

    public function test_returns_closer_together_than_the_wait_are_refused(): void
    {
        $run = self::recording('reset');
        [$resetMs, $distance] = $run['trace']['resets'][0];
        $run['trace']['resets'][] = [$resetMs + 500, $distance];

        $this->assertRejectedFor(TraceValidator::RESET, $this->judge($run));
    }

    public function test_a_return_outside_the_run_is_refused(): void
    {
        $run = self::recording('clean');
        $run['trace']['resets'] = [[$run['result'] + 50, 2250]];

        $this->assertRejectedFor(TraceValidator::RESET, $this->judge($run));
    }

    /* ---------------------------------------------------------------------
     | Sector times
     * ------------------------------------------------------------------ */

    public function test_splits_that_are_not_the_ones_in_the_recording_are_refused(): void
    {
        $run = self::recording('clean');
        $run['splits'][1] -= 500;

        $this->assertRejectedFor(TraceValidator::SPLITS, $this->judge($run));
    }

    public function test_a_split_the_samples_do_not_bear_out_is_refused(): void
    {
        // Claimed in both places, so they agree with each other; the car was
        // simply not at the second mark half a second early.
        $run = self::recording('clean');
        $run['splits'][1] -= 500;
        $run['trace']['splits'][1] -= 500;

        $this->assertRejectedFor(TraceValidator::SPLITS, $this->judge($run));
    }

    public function test_splits_that_do_not_rise_are_refused(): void
    {
        $run = self::recording('clean');
        $run['splits'][2] = $run['trace']['splits'][2] = $run['splits'][1];

        $this->assertRejectedFor(TraceValidator::SPLITS, $this->judge($run));
    }

    public function test_a_last_split_that_is_not_the_total_is_refused(): void
    {
        $run = self::recording('clean');
        $run['splits'][4] = $run['trace']['splits'][4] = $run['result'] - 40;

        $this->assertRejectedFor(TraceValidator::SPLITS, $this->judge($run));
    }

    /* ---------------------------------------------------------------------
     | Flags: counted, and shown to staff
     * ------------------------------------------------------------------ */

    public function test_speed_gained_faster_than_the_engine_can_is_flagged(): void
    {
        // The car stands still for a tenth of a second and then is where it
        // would have been anyway: twice the engine's best in the next tenth.
        $run = self::recording('clean');
        $samples = &$run['trace']['samples'];

        $samples[13][1] = $samples[12][1];
        $samples[13][2] = $samples[12][2];

        $verdict = $this->judge($run);

        $this->assertSame(Verdict::FLAGGED, $verdict->status);
        $this->assertSame([TraceValidator::ACCELERATION], $verdict->reasons);
        $this->assertTrue($verdict->counts());
    }

    public function test_a_time_close_to_the_floor_is_flagged(): void
    {
        $run = self::recording('clean');

        // Eight percent over the floor is the line; the run is just inside it.
        $floor = (int) ceil($run['result'] / 1.08);

        $verdict = $this->judge($run, floor: $floor);

        $this->assertSame(Verdict::FLAGGED, $verdict->status);
        $this->assertSame([TraceValidator::NEAR_FLOOR], $verdict->reasons);

        $this->assertSame(Verdict::ACCEPTED, $this->judge($run, floor: $floor - 200)->status);
    }

    public function test_the_floor_flag_can_be_switched_off(): void
    {
        $run = self::recording('clean');

        $this->assertSame(Verdict::ACCEPTED, $this->judge($run, floor: $run['result'], nearFloor: 0)->status);
    }

    public function test_a_result_reported_long_after_the_run_could_have_ended_is_flagged(): void
    {
        $run = self::recording('clean');

        $this->assertSame(Verdict::ACCEPTED, $this->judge($run, elapsed: $run['result'] + 20000)->status);

        $verdict = $this->judge($run, elapsed: $run['result'] + 20001);

        $this->assertSame(Verdict::FLAGGED, $verdict->status);
        $this->assertSame([TraceValidator::CLOCK_GAP], $verdict->reasons);
    }

    public function test_a_run_can_be_flagged_for_more_than_one_thing(): void
    {
        $run = self::recording('clean');

        $verdict = $this->judge($run, floor: $run['result'], elapsed: $run['result'] + 60000);

        $this->assertSame(Verdict::FLAGGED, $verdict->status);
        $this->assertSame([TraceValidator::NEAR_FLOOR, TraceValidator::CLOCK_GAP], $verdict->reasons);
    }

    public function test_a_rejection_is_never_softened_into_a_flag(): void
    {
        // Out of reach AND close to the floor: refused, with the one reason.
        $run = self::recording('clean');
        $samples = &$run['trace']['samples'];

        $heading = deg2rad($samples[200][3] / 10);
        $samples[200][1] += (int) round(sin($heading) * 800);
        $samples[200][2] += (int) round(cos($heading) * 800);

        $this->assertRejectedFor(TraceValidator::SPEED, $this->judge($run, floor: $run['result']));
    }
}
