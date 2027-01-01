<?php

namespace Tests\Unit\Games;

use App\Games\Race\CircuitCatalogue;
use App\Games\Race\RaceGame;
use App\Games\Race\RaceTraceValidator;
use App\Games\RoundSetup;
use App\Games\WantsRunTime;
use App\Models\Game;
use App\Models\GameChallenge;
use PHPUnit\Framework\TestCase;

/**
 * What the racing game puts in each round, and the parts of it every
 * leaderboard relies on.
 */
class RaceGameTest extends TestCase
{
    private function game(): RaceGame
    {
        // The path is spelled out because nothing here boots the application.
        return new RaceGame(new CircuitCatalogue(dirname(__DIR__, 3) . '/resources/games/race'));
    }

    private function challenge(int $id = 7, int $cutoff = 600): GameChallenge
    {
        $challenge = new GameChallenge(['entry_cutoff_seconds' => $cutoff]);
        $challenge->id = $id;

        return $challenge;
    }

    public function test_it_is_a_time_game_with_its_own_page(): void
    {
        $game = $this->game();

        $this->assertSame('race', $game->slug());
        $this->assertSame(Game::TIME_ASC, $game->resultKind());
        $this->assertFileExists(dirname(__DIR__, 3) . '/' . $game->clientEntry());
        $this->assertInstanceOf(WantsRunTime::class, $game);
    }

    public function test_it_formats_milliseconds_as_a_race_time(): void
    {
        $game = $this->game();

        $this->assertSame('2:53.243', $game->formatResult(173243));
        $this->assertSame('0:59.900', $game->formatResult(59900));
        $this->assertSame('0:00.000', $game->formatResult(-5));
    }

    public function test_a_round_is_what_the_challenge_chose(): void
    {
        $round = $this->game()->setupFor($this->challenge(), 1, ['laps' => '3', 'opponents' => '11', 'level' => 'hard', 'times' => ['night']], null);

        $this->assertSame('c01', $round->setup['circuit']);
        $this->assertSame(3, $round->setup['laps']);
        $this->assertSame(11, $round->setup['opponents']);
        $this->assertSame('hard', $round->setup['level']);
        $this->assertSame('night', $round->setup['time']);
        $this->assertSame('Desert Ring · 3 laps · 11 cars · Hard · Night', $round->setup['label']);
    }

    public function test_anything_made_up_falls_back_to_the_ordinary_race(): void
    {
        $round = $this->game()->setupFor($this->challenge(), 1, ['laps' => '99', 'opponents' => 'lots', 'level' => 'impossible', 'times' => ['midnight']], null);

        $this->assertSame(2, $round->setup['laps']);
        $this->assertSame(7, $round->setup['opponents']);
        $this->assertSame('medium', $round->setup['level']);
        $this->assertSame('day', $round->setup['time']);
    }

    public function test_rounds_take_the_times_of_day_in_turn(): void
    {
        $game = $this->game();
        $times = array_map(
            fn (int $round) => $game->setupFor($this->challenge(), $round, ['times' => ['night', 'day']], null)->setup['time'],
            [1, 2, 3, 4],
        );

        // In the catalogue's order, whatever order they were ticked in.
        $this->assertSame(['day', 'night', 'day', 'night'], $times);
    }

    public function test_everybody_in_a_round_meets_the_same_cars_and_no_two_rounds_the_same(): void
    {
        $game = $this->game();
        $seed = fn (int $challenge, int $round) => $game->setupFor($this->challenge($challenge), $round, [], null)->setup['seed'];

        $this->assertSame($seed(7, 1), $seed(7, 1));
        $this->assertNotSame($seed(7, 1), $seed(7, 2));
        $this->assertNotSame($seed(7, 1), $seed(8, 1));
        $this->assertGreaterThanOrEqual(1, $seed(7, 1));
        $this->assertLessThanOrEqual(2147483646, $seed(7, 1));
    }

    public function test_nobody_is_believed_quicker_than_flat_out_all_the_way_round(): void
    {
        $game = $this->game();
        $one = $game->setupFor($this->challenge(), 1, ['laps' => '1'], null);
        $three = $game->setupFor($this->challenge(), 1, ['laps' => '3'], null);

        // 2190 m at 46 m/s.
        $this->assertSame(47617, $one->floorValue);
        $this->assertEqualsWithDelta(3 * 47616.4, $three->floorValue, 1.0);
    }

    public function test_a_race_is_given_time_by_the_lap_and_never_past_the_end_of_the_round(): void
    {
        $game = $this->game();

        $this->assertSame(300000, $game->wantedRunMs(['laps' => '2']));
        $this->assertSame(360000, $game->roomyRunMs(['laps' => '2']));
        $this->assertSame(300000, $game->wantedRunMs([]));

        $this->assertSame(360000, $game->setupFor($this->challenge(cutoff: 600), 1, ['laps' => '2'], null)->limitValue);
        $this->assertSame(300000, $game->setupFor($this->challenge(cutoff: 320), 1, ['laps' => '2'], null)->limitValue);
    }

    public function test_the_page_is_told_the_round_and_nothing_it_could_not_be_shown(): void
    {
        $game = $this->game();
        $round = $game->setupFor($this->challenge(), 2, ['laps' => '1', 'opponents' => '5', 'level' => 'easy', 'times' => ['dusk']], null);

        $this->assertSame(
            ['circuit' => 'c01', 'laps' => 1, 'opponents' => 5, 'level' => 'easy', 'time' => 'dusk', 'seed' => $round->setup['seed'], 'limit_ms' => $round->limitValue],
            $game->clientPayload($round),
        );
    }

    public function test_a_round_on_a_circuit_that_is_not_there_counts_nothing(): void
    {
        $verdict = $this->game()->verify(new RoundSetup(['circuit' => 'c99', 'laps' => 1, 'opponents' => 7], 47617, 150000), ['result' => 90000, 'trace' => [], 'splits' => [90000]], 94000);

        $this->assertTrue($verdict->isRejected());
        $this->assertSame([RaceTraceValidator::MALFORMED], $verdict->reasons);
    }
}
