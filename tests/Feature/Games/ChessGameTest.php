<?php

namespace Tests\Feature\Games;

use App\Games\Chess\ChessGame;
use App\Games\GameRegistry;
use App\Models\Game;
use App\Models\GameAttempt;
use App\Models\GameAttemptTrace;
use App\Models\GameChallenge;

/**
 * Chess against the computer on the platform: set up on a challenge, and one
 * game from Start to a place on the board.
 *
 * The game under tests/Fixtures/chess/game-first-round.json was played in Node
 * by the browser's own rules and computer, on the seed the server gives the
 * first round of the first challenge. That is the round these tests play.
 */
class ChessGameTest extends GamesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->atNineInTheMorning();
    }

    private function chess(): Game
    {
        return Game::where('slug', 'chess')->firstOrFail();
    }

    /** What the challenge form posts for a challenge of chess alone. */
    private function chessForm(array $options = [], array $overrides = []): array
    {
        $chess = $this->chess();

        return $overrides + [
            'name' => 'Chess Challenge',
            'slug' => 'chess-challenge',
            'games' => [$chess->id],
            'options' => [$chess->id => $options + [
                'level' => 'easy',
                'limit' => '5',
                'board' => 'marble',
                'light' => 'pearl',
                'dark' => 'navy',
                'background' => 'gold',
            ]],
        ];
    }

    private function recorded(): array
    {
        $game = json_decode((string) file_get_contents(base_path('tests/Fixtures/chess/game-first-round.json')), true);

        return ['result' => $game['result'], 'trace' => $game['trace'], 'seed' => $game['seed']];
    }

    private function startChess(GameChallenge $challenge)
    {
        return $this->postJson(route('games.attempts.start', [$challenge, $this->chess()]));
    }

    /** Start a game, let as long pass as it took, and send it. */
    private function playRecorded(GameChallenge $challenge, ?callable $spoil = null)
    {
        $token = $this->startChess($challenge)->assertCreated()->json('token');
        $run = $this->recorded();

        unset($run['seed']);

        if ($spoil !== null) {
            $run = $spoil($run);
        }

        $this->wait($run['result'] + 4000);

        return $this->finishRun($token, $run);
    }

    public function test_the_game_is_found_by_its_slug_and_times_read_as_times(): void
    {
        $game = GameRegistry::for($this->chess());

        $this->assertInstanceOf(ChessGame::class, $game);
        $this->assertSame(Game::TIME_ASC, $game->resultKind());
        $this->assertSame('1:24.341', $game->formatResult(84341));
        $this->assertFileExists(base_path($game->clientEntry()));
    }

    public function test_every_picture_the_form_shows_is_there(): void
    {
        foreach (GameRegistry::for($this->chess())->optionFields() as $field) {
            foreach ($field['images'] ?? [] as $url) {
                $this->assertFileExists(public_path(ltrim((string) parse_url($url, PHP_URL_PATH), '/')));
            }
        }
    }

    public function test_the_challenge_form_offers_the_boards_and_the_two_sides_colours(): void
    {
        $this->actingAs($this->superAdmin());

        $this->get(route('admin.games.challenges.create'))
            ->assertOk()
            ->assertSee('Smart Chess')
            ->assertSee('Computer Level')
            ->assertSee('Tournament Green')
            ->assertSee("The Player's Pieces")
            ->assertSee('Pearl White')
            ->assertSee("The Computer's Pieces")
            ->assertSee('Dark Red')
            ->assertSee('images/games/chess/board-marble.webp', false);
    }

    public function test_what_was_chosen_is_stored_and_anything_made_up_falls_back(): void
    {
        $challenge = $this->draft($this->chessForm(['level' => 'grandmaster', 'board' => '../etc', 'dark' => 'silver']));

        $this->assertSame(
            ['level' => 'medium', 'limit' => '5', 'board' => 'carbon', 'light' => 'pearl', 'dark' => 'gold', 'background' => 'gold'],
            $challenge->games->firstWhere('slug', 'chess')->pivot->options,
        );
    }

    public function test_saving_makes_room_for_a_game_as_long_as_was_chosen(): void
    {
        $this->actingAs($this->admin = $this->superAdmin());

        // Ten minutes of play and the twenty seconds before entries close.
        $this->post(route('admin.games.challenges.store'), $this->challengeForm($this->chessForm(['limit' => '10'])))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('warning', fn (string $notice) => str_contains($notice, 'raised from 180 to 620 seconds')
                && str_contains($notice, 'Smart Chess'));

        $this->assertSame(620, GameChallenge::sole()->entry_cutoff_seconds);
    }

    public function test_a_game_from_start_to_a_place_on_the_board(): void
    {
        $challenge = $this->opened($this->chessForm());

        $this->clockTo('10:05:00');
        $this->joined($challenge);

        $start = $this->startChess($challenge)->assertCreated();

        $start->assertJsonPath('game.level', 'easy');
        $start->assertJsonPath('game.seed', $this->recorded()['seed']);
        $start->assertJsonPath('game.board', 'marble');
        $start->assertJsonPath('game.light', 'pearl');
        $start->assertJsonPath('game.dark', 'navy');
        $start->assertJsonPath('game.background', 'gold');
        $start->assertJsonPath('game.limit_ms', 300000);

        $run = $this->recorded();
        unset($run['seed']);

        $this->wait($run['result'] + 4000);

        $this->finishRun($start->json('token'), $run)->assertOk()->assertJson([
            'recorded' => true,
            'status' => 'finished',
            'counted' => true,
            'result' => $run['result'],
            'result_text' => '1:24.341',
            'place' => 1,
            'is_best' => true,
            'attempts_left' => 2,
        ]);

        $attempt = GameAttempt::sole();

        $this->assertSame($this->chess()->id, $attempt->game_id);
        $this->assertSame(GameAttempt::VERDICT_ACCEPTED, $attempt->verdict);
        $this->assertSame($run['trace']['moves'], GameAttemptTrace::sole()->trace['moves']);
    }

    public function test_a_made_up_time_with_no_game_behind_it_does_not_count(): void
    {
        $challenge = $this->opened($this->chessForm());

        $this->clockTo('10:05:00');
        $this->joined($challenge);

        $response = $this->playRecorded($challenge, fn (array $run) => ['result' => 20000, 'trace' => ['v' => 1, 'level' => 'easy', 'moves' => []]])
            ->assertOk()
            ->assertJson(['counted' => false]);

        // Which check caught it is not for the player to know.
        $this->assertStringNotContainsString('chess_', $response->getContent());
        $this->assertSame(GameAttempt::VERDICT_REJECTED, GameAttempt::sole()->verdict);
        $this->assertSame(['chess_malformed'], GameAttempt::sole()->verdict_reasons);
    }

    public function test_a_game_in_which_the_computer_was_moved_for_does_not_count(): void
    {
        $challenge = $this->opened($this->chessForm());

        $this->clockTo('10:05:00');
        $this->joined($challenge);

        // The computer's first reply swapped for its second: a move it made, but not then.
        $this->playRecorded($challenge, function (array $run) {
            $run['trace']['moves'][1][0] = $run['trace']['moves'][3][0];

            return $run;
        })->assertOk()->assertJson(['counted' => false]);

        $this->assertContains(GameAttempt::sole()->verdict_reasons[0], ['chess_reply', 'chess_illegal']);
    }

    public function test_a_game_won_on_an_easier_level_than_the_round_plays_does_not_count(): void
    {
        $challenge = $this->opened($this->chessForm(['level' => 'hard']));

        $this->clockTo('10:05:00');
        $this->joined($challenge);

        $this->playRecorded($challenge)->assertOk()->assertJson(['counted' => false]);
        $this->assertSame(['chess_reply'], GameAttempt::sole()->verdict_reasons);
    }

    public function test_staff_can_play_a_recorded_game_back(): void
    {
        $challenge = $this->opened($this->chessForm());

        $this->clockTo('10:05:00');
        $this->joined($challenge);
        $this->playRecorded($challenge)->assertOk();

        $this->actingAs($this->admin);

        $this->get(route('admin.games.results.replay', GameAttempt::sole()))
            ->assertOk()
            ->assertSee('id="chess-root"', false)
            ->assertSee('id="game-config"', false)
            ->assertSee('"mode":"replay"', false);
    }

    public function test_the_page_the_game_is_played_on_mounts_chess_and_gives_the_level_away_but_nothing_else(): void
    {
        $challenge = $this->opened($this->chessForm());

        $this->clockTo('10:05:00');
        $this->joined($challenge);

        $this->get(route('games.play', [$challenge, $this->chess()]))
            ->assertOk()
            ->assertSee('id="chess-root"', false)
            ->assertSee('id="game-config"', false)
            ->assertSee('"level":"easy"', false);
    }

    public function test_test_drive_opens_for_staff_with_nothing_recorded(): void
    {
        $this->actingAs($this->superAdmin());

        $this->get(route('admin.games.catalogue.test', $this->chess()))
            ->assertOk()
            ->assertSee('id="chess-root"', false)
            ->assertDontSee('id="game-config"', false);

        $this->assertSame(0, GameAttempt::count());
    }
}
