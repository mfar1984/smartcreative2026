<?php

namespace Tests\Feature\Games;

use App\Games\GameRegistry;
use App\Games\Race\RaceGame;
use App\Models\Game;
use App\Models\GameAttempt;
use App\Models\GameAttemptTrace;
use App\Models\GameChallenge;

/**
 * The racing game on the platform: set up on a challenge, and one race from
 * Start to a place on the board.
 *
 * The race under tests/Fixtures/race/race-c01-one-lap.json was driven in Node
 * by the browser's own driving model: one lap, from the back of a grid of
 * seven cars. That is the round these tests play.
 */
class RaceGameTest extends GamesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->atNineInTheMorning();
    }

    private function race(): Game
    {
        return Game::where('slug', 'race')->firstOrFail();
    }

    /** What the challenge form posts for a challenge of racing alone. */
    private function raceForm(array $options = [], array $overrides = []): array
    {
        $race = $this->race();

        return $overrides + [
            'name' => 'Racing Challenge',
            'slug' => 'racing-challenge',
            'games' => [$race->id],
            'options' => [$race->id => $options + [
                'laps' => '1',
                'opponents' => '7',
                'level' => 'medium',
                'times' => ['dusk'],
            ]],
        ];
    }

    private function recorded(): array
    {
        $race = json_decode((string) file_get_contents(base_path('tests/Fixtures/race/race-c01-one-lap.json')), true);

        return ['result' => $race['result'], 'splits' => $race['splits'], 'trace' => $race['trace']];
    }

    private function startRace(GameChallenge $challenge)
    {
        return $this->postJson(route('games.attempts.start', [$challenge, $this->race()]));
    }

    /** Start a race, let as long pass as it took, and send it. */
    private function driveRecorded(GameChallenge $challenge, ?callable $spoil = null)
    {
        $token = $this->startRace($challenge)->assertCreated()->json('token');
        $run = $spoil === null ? $this->recorded() : $spoil($this->recorded());

        $this->wait($run['result'] + 4000);

        return $this->finishRun($token, $run);
    }

    public function test_the_game_is_in_the_catalogue_and_found_by_its_slug(): void
    {
        $race = $this->race();

        $this->assertSame('Smart Racing', $race->name);
        $this->assertSame(Game::TIME_ASC, $race->result_kind);
        $this->assertTrue($race->is_active);

        $game = GameRegistry::for($race);

        $this->assertInstanceOf(RaceGame::class, $game);
        $this->assertSame('1:25.140', $game->formatResult(85140));
        $this->assertFileExists(base_path($game->clientEntry()));
    }

    public function test_the_challenge_form_offers_what_a_race_is_made_of(): void
    {
        $this->actingAs($this->superAdmin());

        $this->get(route('admin.games.challenges.create'))
            ->assertOk()
            ->assertSee('Smart Racing')
            ->assertSee('Laps')
            ->assertSee('Cars Against The Player')
            ->assertSee('Computer Level')
            ->assertSee('Time Of Day');
    }

    public function test_what_was_chosen_is_stored_and_anything_made_up_falls_back(): void
    {
        $challenge = $this->draft($this->raceForm(['laps' => '40', 'opponents' => '11', 'level' => 'cheat', 'times' => ['night', 'noon']]));

        $this->assertSame(
            ['laps' => '2', 'opponents' => '11', 'level' => 'medium', 'times' => ['night']],
            $challenge->games->firstWhere('slug', 'race')->pivot->options,
        );
    }

    public function test_saving_makes_room_for_a_race_of_the_laps_chosen(): void
    {
        $this->actingAs($this->admin = $this->superAdmin());

        // Three laps at two and a half minutes each, and the twenty seconds before entries close.
        $this->post(route('admin.games.challenges.store'), $this->challengeForm($this->raceForm(['laps' => '3'])))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('warning', fn (string $notice) => str_contains($notice, 'raised from 180 to')
                && str_contains($notice, 'Smart Racing'));

        $this->assertGreaterThanOrEqual(470, GameChallenge::sole()->entry_cutoff_seconds);
    }

    public function test_a_race_from_start_to_a_place_on_the_board(): void
    {
        $challenge = $this->opened($this->raceForm());

        $this->clockTo('10:05:00');
        $this->joined($challenge);

        $start = $this->startRace($challenge)->assertCreated();

        $start->assertJsonPath('game.circuit', 'c01');
        $start->assertJsonPath('game.laps', 1);
        $start->assertJsonPath('game.opponents', 7);
        $start->assertJsonPath('game.level', 'medium');
        $start->assertJsonPath('game.time', 'dusk');
        $this->assertIsInt($start->json('game.seed'));
        $this->assertGreaterThanOrEqual(150000, $start->json('game.limit_ms'));
        $this->assertLessThanOrEqual(180000, $start->json('game.limit_ms'));

        $run = $this->recorded();

        $this->wait($run['result'] + 4000);

        $this->finishRun($start->json('token'), $run)->assertOk()->assertJson([
            'recorded' => true,
            'status' => 'finished',
            'counted' => true,
            'result' => 85140,
            'result_text' => '1:25.140',
            'place' => 1,
            'is_best' => true,
            'attempts_left' => 2,
        ]);

        $attempt = GameAttempt::sole();

        $this->assertSame($this->race()->id, $attempt->game_id);
        $this->assertSame(GameAttempt::VERDICT_ACCEPTED, $attempt->verdict);
        $this->assertSame([85140], $attempt->splits);
        $this->assertCount(count($run['trace']['samples']), GameAttemptTrace::sole()->trace['samples']);
    }

    public function test_a_made_up_time_with_no_race_behind_it_does_not_count(): void
    {
        $challenge = $this->opened($this->raceForm());

        $this->clockTo('10:05:00');
        $this->joined($challenge);

        $response = $this->driveRecorded($challenge, fn (array $run) => ['result' => 70000, 'splits' => [70000], 'trace' => ['v' => 1, 'samples' => [], 'laps' => [70000], 'total' => 70000]])
            ->assertOk()
            ->assertJson(['counted' => false]);

        // Which check caught it is not for the player to know.
        $this->assertStringNotContainsString('trace_', $response->getContent());
        $this->assertSame(GameAttempt::VERDICT_REJECTED, GameAttempt::sole()->verdict);
        $this->assertSame(['trace_malformed'], GameAttempt::sole()->verdict_reasons);
    }

    public function test_a_race_with_a_stretch_of_road_skipped_does_not_count(): void
    {
        $challenge = $this->opened($this->raceForm());

        $this->clockTo('10:05:00');
        $this->joined($challenge);

        $this->driveRecorded($challenge, function (array $run) {
            foreach ($run['trace']['samples'] as $index => &$sample) {
                if ($index >= 200) {
                    $sample[1] += 800;
                }
            }

            return $run;
        })->assertOk()->assertJson(['counted' => false]);

        $this->assertSame(['trace_speed'], GameAttempt::sole()->verdict_reasons);
    }

    public function test_the_games_page_is_told_the_round_and_carries_the_race_bundle(): void
    {
        $challenge = $this->opened($this->raceForm());

        $this->clockTo('10:05:00');
        $this->joined($challenge);

        $this->get(route('games.play', [$challenge, $this->race()]))
            ->assertOk()
            ->assertSee('id="race-root"', false)
            ->assertSee('"circuit":"c01"', false)
            ->assertSee('"laps":1', false);
    }
}
