<?php

namespace Tests\Unit\Games;

use App\Games\Race\RaceTraceValidator;
use App\Games\Verdict;
use PHPUnit\Framework\TestCase;

/**
 * The check that decides whether a recorded race could have been driven.
 *
 * The two recordings under tests/Fixtures/race are real: the game's own
 * driving model produced them, in Node (npm run build:race-fixtures). They
 * must pass. Every other test takes a copy of one, spoils a single thing, and
 * expects that thing, by name, to be what the race is refused for. A check
 * that refuses for the wrong reason is a check nobody can tune.
 */
class RaceTraceValidatorTest extends TestCase
{
    /** A plausible gap between the server's clock and the race: loading and the countdown. */
    private const LOADING = 4000;

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    private static function circuit(): array
    {
        return json_decode((string) file_get_contents(self::root() . '/resources/games/race/circuit.json'), true);
    }

    /** @return array{laps: int, opponents: int, result: int, splits: array<int, int>, trace: array<string, mixed>} */
    private static function recording(string $name = 'one-lap'): array
    {
        return json_decode((string) file_get_contents(self::root() . "/tests/Fixtures/race/race-c01-$name.json"), true);
    }

    private function judge(array $race, ?int $floor = null, ?int $elapsed = null, int $nearFloor = 8, int $gap = 20): Verdict
    {
        $circuit = self::circuit();
        $validator = new RaceTraceValidator($circuit, $nearFloor, $gap);

        return $validator->check(
            $race['trace'],
            $race['result'],
            $race['splits'],
            $race['laps'],
            $race['opponents'],
            $floor ?? (int) ceil($race['laps'] * $circuit['length_m'] / $circuit['fastest_mps'] * 1000),
            $elapsed ?? $race['result'] + self::LOADING,
        );
    }

    private function assertRejectedFor(string $reason, Verdict $verdict): void
    {
        $this->assertSame(Verdict::REJECTED, $verdict->status, 'The race should have been rejected.');
        $this->assertSame([$reason], $verdict->reasons);
    }

    /* ---------------------------------------------------------------------
     | Races that were really driven
     * ------------------------------------------------------------------ */

    public function test_a_race_of_one_lap_is_accepted(): void
    {
        $verdict = $this->judge(self::recording('one-lap'));

        $this->assertSame(Verdict::ACCEPTED, $verdict->status);
        $this->assertSame([], $verdict->reasons);
    }

    public function test_a_race_of_two_laps_from_the_back_of_a_full_grid_is_accepted(): void
    {
        $verdict = $this->judge(self::recording('two-laps'));

        $this->assertSame(Verdict::ACCEPTED, $verdict->status);
        $this->assertSame([], $verdict->reasons);
    }

    /* ---------------------------------------------------------------------
     | What was sent is not a recording
     * ------------------------------------------------------------------ */

    public function test_nothing_at_all_is_malformed(): void
    {
        $race = self::recording();
        $race['trace'] = [];

        $this->assertRejectedFor(RaceTraceValidator::MALFORMED, $this->judge($race));
    }

    public function test_a_sample_that_is_not_four_whole_numbers_is_malformed(): void
    {
        foreach ([[0, 0, 0], [0, 0, 0, 0.5], [0, 0, 0, '0'], 'sample', [0, 0, 0, 0, 0], [0, 0, 999_999_999, 0]] as $bad) {
            $race = self::recording();
            $race['trace']['samples'][3] = $bad;

            $this->assertRejectedFor(RaceTraceValidator::MALFORMED, $this->judge($race));
        }
    }

    public function test_a_recording_of_another_version_is_malformed(): void
    {
        $race = self::recording();
        $race['trace']['v'] = 2;

        $this->assertRejectedFor(RaceTraceValidator::MALFORMED, $this->judge($race));
    }

    public function test_fewer_lap_times_than_the_round_has_laps_is_malformed(): void
    {
        $race = self::recording('one-lap');
        $race['laps'] = 2;

        $this->assertRejectedFor(RaceTraceValidator::MALFORMED, $this->judge($race));
    }

    /* ---------------------------------------------------------------------
     | Time
     * ------------------------------------------------------------------ */

    public function test_a_time_that_is_not_the_recordings_is_refused(): void
    {
        $race = self::recording();
        $race['result'] -= 5000;

        $this->assertRejectedFor(RaceTraceValidator::TIMING, $this->judge($race));
    }

    public function test_a_recording_with_a_slow_stretch_cut_out_is_refused(): void
    {
        $race = self::recording();

        // Ten seconds lifted out of the middle, and every later time moved up to hide it.
        array_splice($race['trace']['samples'], 300, 100);

        foreach ($race['trace']['samples'] as $index => &$sample) {
            if ($index >= 300) {
                $sample[0] -= 10000;
            }
        }

        unset($sample);

        $race['result'] -= 10000;
        $race['trace']['total'] -= 10000;
        $race['trace']['laps'] = $race['splits'] = [$race['result']];

        // The times now read honestly, so it is the leap in position that gives it away.
        $this->assertRejectedFor(RaceTraceValidator::SPEED, $this->judge($race));
    }

    public function test_samples_that_are_not_a_tenth_of_a_second_apart_are_refused(): void
    {
        $race = self::recording();
        $race['trace']['samples'][50][0] += 7;

        $this->assertRejectedFor(RaceTraceValidator::TIMING, $this->judge($race));
    }

    /* ---------------------------------------------------------------------
     | Laps
     * ------------------------------------------------------------------ */

    public function test_lap_times_that_are_not_the_ones_in_the_recording_are_refused(): void
    {
        $race = self::recording('two-laps');
        $race['splits'][0] -= 1000;

        $this->assertRejectedFor(RaceTraceValidator::LAPS, $this->judge($race));
    }

    public function test_a_lap_claimed_long_before_the_car_reached_the_line_is_refused(): void
    {
        $race = self::recording('two-laps');
        $race['splits'][0] = $race['trace']['laps'][0] = $race['splits'][0] - 20000;

        $this->assertRejectedFor(RaceTraceValidator::LAPS, $this->judge($race));
    }

    public function test_one_lap_driven_where_two_were_asked_for_is_refused(): void
    {
        // The first lap of the two-lap race, cut off at its line and passed off as both.
        $race = self::recording('two-laps');
        $lap = $race['splits'][0];
        $kept = array_values(array_filter($race['trace']['samples'], fn (array $sample) => $sample[0] < $lap));
        $kept[] = [$lap, ...array_slice($race['trace']['samples'][count($kept)], 1)];

        $race['trace']['samples'] = $kept;
        $race['trace']['total'] = $race['result'] = $lap;
        $race['trace']['laps'] = $race['splits'] = [$lap - 1000, $lap];

        $this->assertContains($this->judge($race)->reasons[0], [RaceTraceValidator::LAPS, RaceTraceValidator::FINISH]);
        $this->assertSame(Verdict::REJECTED, $this->judge($race)->status);
    }

    /* ---------------------------------------------------------------------
     | Where the car was
     * ------------------------------------------------------------------ */

    public function test_a_race_begun_anywhere_but_the_players_place_on_the_grid_is_refused(): void
    {
        $race = self::recording();
        $race['trace']['samples'][0][1] += 400;

        $this->assertRejectedFor(RaceTraceValidator::START, $this->judge($race));
    }

    public function test_a_recording_made_on_a_smaller_grid_than_the_rounds_is_refused(): void
    {
        // Seven cars against the player puts them in one place; eleven in another.
        $race = self::recording('one-lap');
        $race['opponents'] = 11;

        $this->assertRejectedFor(RaceTraceValidator::START, $this->judge($race));
    }

    public function test_a_car_that_jumps_is_refused(): void
    {
        $race = self::recording();

        // Every sample from here on moved eight metres: one leap, then honest driving.
        foreach ($race['trace']['samples'] as $index => &$sample) {
            if ($index >= 200) {
                $sample[1] += 800;
            }
        }

        unset($sample);

        $this->assertRejectedFor(RaceTraceValidator::SPEED, $this->judge($race));
    }

    public function test_a_car_on_the_far_side_of_the_barrier_is_refused(): void
    {
        $race = self::recording();
        $circuit = self::circuit();

        // Walked sideways, half a metre a sample, until it is through the wall:
        // slow enough that nothing but where it ends up is wrong.
        $shift = 0;

        foreach ($race['trace']['samples'] as $index => &$sample) {
            if ($index >= 100 && $shift < ($circuit['wall_m'] * 2 + 10) * 100) {
                $shift += 50;
            }

            $sample[1] += $shift;
            $sample[2] += $shift;
        }

        unset($sample);

        $this->assertContains($this->judge($race)->reasons[0], [RaceTraceValidator::OFF_ROAD, RaceTraceValidator::PROGRESS]);
        $this->assertSame(Verdict::REJECTED, $this->judge($race)->status);
    }

    public function test_a_race_that_stops_short_of_the_line_is_refused(): void
    {
        $race = self::recording();
        $samples = $race['trace']['samples'];

        // The last three seconds never driven; the clock stopped where the car did.
        $kept = array_slice($samples, 0, count($samples) - 31);
        $total = end($kept)[0] + 50;
        $kept[] = [$total, ...array_slice(end($kept), 1)];

        $race['trace']['samples'] = $kept;
        $race['trace']['total'] = $race['result'] = $total;
        $race['trace']['laps'] = $race['splits'] = [$total];

        $this->assertRejectedFor(RaceTraceValidator::FINISH, $this->judge($race));
    }

    /* ---------------------------------------------------------------------
     | Flags: the race counts, and staff are asked to look
     * ------------------------------------------------------------------ */

    public function test_a_time_close_to_the_quickest_possible_is_flagged(): void
    {
        $race = self::recording();
        $verdict = $this->judge($race, floor: $race['result'] - 1000);

        $this->assertSame(Verdict::FLAGGED, $verdict->status);
        $this->assertSame([RaceTraceValidator::NEAR_FLOOR], $verdict->reasons);
    }

    public function test_a_race_reported_long_after_it_ended_is_flagged(): void
    {
        $race = self::recording();
        $verdict = $this->judge($race, elapsed: $race['result'] + 60000);

        $this->assertSame(Verdict::FLAGGED, $verdict->status);
        $this->assertSame([RaceTraceValidator::CLOCK_GAP], $verdict->reasons);
    }
}
