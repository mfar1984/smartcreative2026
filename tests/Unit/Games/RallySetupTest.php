<?php

namespace Tests\Unit\Games;

use App\Games\Rally\RallyGame;
use App\Games\Rally\StageCatalogue;
use App\Models\GameChallenge;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * What the rally game puts in each round: a stage, a time of day, the weather,
 * the quickest time that can be believed and the longest a run may take.
 *
 * Run against a catalogue of twelve made-up stages written to a temporary
 * folder, because the real catalogue is not twelve long yet and "never the same
 * stage twice running" cannot be shown with one.
 */
class RallySetupTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'rally-stages-' . bin2hex(random_bytes(4));
        mkdir($this->folder . DIRECTORY_SEPARATOR . 'stages', 0777, true);

        $this->write($this->twelve());
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->folder . DIRECTORY_SEPARATOR . 'stages' . DIRECTORY_SEPARATOR . '*') ?: []);
        @unlink($this->folder . DIRECTORY_SEPARATOR . 'stages.json');
        @rmdir($this->folder . DIRECTORY_SEPARATOR . 'stages');
        @rmdir($this->folder);

        parent::tearDown();
    }

    private function twelve(): array
    {
        $stages = [];

        for ($number = 1; $number <= 12; $number++) {
            $stages[] = [
                'id' => sprintf('s%02d', $number),
                'name' => 'Stage ' . $number,
                'surface' => $number % 2 ? 'tarmac' : 'gravel',
                'length_m' => 2000 + $number * 50,
                'par_ms' => 70000 + $number * 1000,
            ];
        }

        return $stages;
    }

    private function write(array $stages): void
    {
        file_put_contents(
            $this->folder . DIRECTORY_SEPARATOR . 'stages.json',
            json_encode(['top_speed_mps' => 50, 'step_m' => 5, 'stages' => $stages]),
        );
    }

    private function catalogue(): StageCatalogue
    {
        return new StageCatalogue($this->folder);
    }

    private function game(): RallyGame
    {
        return new RallyGame($this->catalogue());
    }

    private function challenge(int $id, int $cutoff = 180): GameChallenge
    {
        $challenge = new GameChallenge(['entry_cutoff_seconds' => $cutoff, 'round_minutes' => 60]);

        $challenge->id = $id;

        return $challenge;
    }

    /** @return array<int, array<string, mixed>>  the setup of every round, in order */
    private function rounds(int $challengeId, int $rounds, array $options = []): array
    {
        $game = $this->game();
        $challenge = $this->challenge($challengeId);
        $setups = [];
        $previous = null;

        for ($sequence = 1; $sequence <= $rounds; $sequence++) {
            $previous = $game->setupFor($challenge, $sequence, $options, $previous)->setup;
            $setups[] = $previous;
        }

        return $setups;
    }

    /* ---------------------------------------------------------------------
     | Stages
     * ------------------------------------------------------------------ */

    public function test_no_stage_is_driven_twice_running_however_long_the_challenge(): void
    {
        foreach ([1, 2, 7, 4096] as $challengeId) {
            $stages = array_column($this->rounds($challengeId, 40), 'stage');

            for ($index = 1; $index < count($stages); $index++) {
                $this->assertNotSame($stages[$index - 1], $stages[$index], "Challenge {$challengeId}, round " . ($index + 1));
            }
        }
    }

    public function test_every_stage_is_used_before_any_comes_round_again(): void
    {
        $first = array_column($this->rounds(5, 12), 'stage');

        $this->assertCount(12, array_unique($first));
    }

    public function test_two_challenges_do_not_work_through_the_stages_in_the_same_order(): void
    {
        $this->assertNotSame(
            array_column($this->rounds(1, 12), 'stage'),
            array_column($this->rounds(2, 12), 'stage'),
        );
    }

    public function test_the_same_challenge_always_gets_the_same_order(): void
    {
        $this->assertSame($this->rounds(9, 20), $this->rounds(9, 20));
    }

    public function test_a_round_added_later_carries_on_the_order_it_would_have_had(): void
    {
        // Eight rounds when it opened, four more when it was extended.
        $all = $this->rounds(3, 12);
        $game = $this->game();
        $extended = $game->setupFor($this->challenge(3), 9, [], $all[7])->setup;

        $this->assertSame($all[8], $extended);
    }

    public function test_a_stage_that_would_repeat_the_one_before_is_passed_over(): void
    {
        $catalogue = $this->catalogue();
        $due = $catalogue->pick(11, 4, null);

        $this->assertNotSame($due, $catalogue->pick(11, 4, $due));
    }

    public function test_with_a_single_stage_every_round_is_that_stage(): void
    {
        $this->write(array_slice($this->twelve(), 0, 1));

        $this->assertSame(['s01', 's01', 's01'], array_column($this->rounds(1, 3), 'stage'));
    }

    public function test_an_empty_catalogue_says_how_to_fill_it(): void
    {
        $this->write([]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('build:stages');

        $this->rounds(1, 1);
    }

    /* ---------------------------------------------------------------------
     | Floor and limit
     * ------------------------------------------------------------------ */

    public function test_the_floor_is_the_whole_stage_at_top_speed(): void
    {
        $game = $this->game();
        $setup = $game->setupFor($this->challenge(1), 1, [], null);
        $stage = $this->catalogue()->find($setup->setup['stage']);

        // 2050 m at 50 m/s is 41 seconds; nothing on wheels does it in less.
        $this->assertSame((int) ceil($stage['length_m'] / 50 * 1000), $setup->floorValue);
        $this->assertGreaterThanOrEqual(41000, $setup->floorValue);
        $this->assertLessThan($stage['par_ms'], $setup->floorValue);
    }

    public function test_the_limit_is_twice_par_when_the_round_leaves_room_for_it(): void
    {
        $setup = $this->game()->setupFor($this->challenge(1, 600), 1, [], null);
        $stage = $this->catalogue()->find($setup->setup['stage']);

        $this->assertSame(2 * $stage['par_ms'], $setup->limitValue);
    }

    public function test_the_limit_is_always_twenty_seconds_inside_the_entry_cut_off(): void
    {
        // Entries close 180 s before the round ends, so a run gets 160 s at most:
        // one started in the last second entries are open still ends in its round.
        $this->assertSame(160000, $this->game()->setupFor($this->challenge(1, 180), 1, [], null)->limitValue);
        $this->assertSame(40000, $this->game()->setupFor($this->challenge(1, 60), 1, [], null)->limitValue);
    }

    /* ---------------------------------------------------------------------
     | Time of day and weather
     * ------------------------------------------------------------------ */

    public function test_with_nothing_chosen_every_round_is_a_clear_day(): void
    {
        foreach ($this->rounds(1, 5) as $setup) {
            $this->assertSame('day', $setup['time']);
            $this->assertSame('clear', $setup['weather']);
        }
    }

    public function test_one_of_each_ticked_holds_every_round_to_that_combination(): void
    {
        foreach ($this->rounds(1, 9, ['times' => ['night'], 'weathers' => ['snow']]) as $setup) {
            $this->assertSame('night', $setup['time']);
            $this->assertSame('snow', $setup['weather']);
        }
    }

    public function test_times_are_taken_in_turn(): void
    {
        $times = array_column($this->rounds(1, 6, ['times' => ['day', 'dusk', 'night']]), 'time');

        $this->assertSame(['day', 'dusk', 'night', 'day', 'dusk', 'night'], $times);
    }

    public function test_the_weather_drifts_against_the_time_so_the_pairs_change(): void
    {
        $setups = $this->rounds(1, 6, ['times' => ['day', 'night'], 'weathers' => ['clear', 'rain']]);
        $pairs = array_map(fn (array $setup) => $setup['time'] . '/' . $setup['weather'], $setups);

        // Stepping both together would only ever give day/clear and night/rain.
        $this->assertCount(4, array_unique($pairs));
    }

    public function test_only_what_the_game_knows_is_accepted_and_in_its_own_order(): void
    {
        $setups = $this->rounds(1, 3, ['times' => ['night', 'noon', 'day'], 'weathers' => 'hail']);

        $this->assertSame(['day', 'night', 'day'], array_column($setups, 'time'));
        $this->assertSame(['clear', 'clear', 'clear'], array_column($setups, 'weather'));
    }

    public function test_the_setup_carries_one_line_for_staff(): void
    {
        $setup = $this->rounds(1, 1, ['times' => ['dusk'], 'weathers' => ['fog']])[0];

        $this->assertMatchesRegularExpression('/^Stage \d+ · Dusk · Fog$/', $setup['label']);
    }

    public function test_the_form_offers_the_times_and_weathers_the_game_knows(): void
    {
        $fields = collect($this->game()->optionFields())->keyBy('key');

        $this->assertSame(['day', 'dusk', 'night'], array_keys($fields['times']['choices']));
        $this->assertSame(['clear', 'rain', 'fog', 'snow'], array_keys($fields['weathers']['choices']));
        $this->assertSame(['day'], $fields['times']['default']);
        $this->assertSame(['clear'], $fields['weathers']['default']);
    }

    /* ---------------------------------------------------------------------
     | The real catalogue
     * ------------------------------------------------------------------ */

    public function test_the_committed_catalogue_reads_and_its_stage_files_exist(): void
    {
        $real = new StageCatalogue(dirname(__DIR__, 3) . '/resources/games/rally');

        $this->assertNotEmpty($real->ids());
        $this->assertGreaterThan(0, $real->topSpeed());

        foreach ($real->all() as $summary) {
            $stage = $real->stage($summary['id']);

            $this->assertSame($summary['length_m'], $stage['length_m']);
            $this->assertSame($summary['par_ms'], $stage['par_ms']);
            $this->assertNotEmpty($stage['centreline']);
            $this->assertLessThan($summary['par_ms'], $real->floorMs($summary['id']));
        }
    }
}
