<?php

namespace Tests\Feature\Games;

use App\Games\GameRegistry;
use App\Games\Words\WordsGame;
use App\Models\Game;
use App\Models\GameAttempt;
use App\Models\GameAttemptTrace;
use App\Models\GameChallenge;
use App\Models\WordChange;
use App\Support\Words\WordList;

/**
 * Smart Words against the computer on the platform: set up on a challenge,
 * and one game from Start to a place on the board.
 *
 * The game under tests/Fixtures/words/game-first-round.json was played in Node
 * by the browser's own rules and computer, with the starter Bahasa Melayu list,
 * on the seed the server gives the first round of the first challenge. That is
 * the round these tests play.
 */
class WordsGameTest extends GamesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->atNineInTheMorning();

        WordList::load('ms', file(database_path('data/words/ms.txt'), FILE_IGNORE_NEW_LINES));
    }

    private function words(): Game
    {
        return Game::where('slug', 'words')->firstOrFail();
    }

    /** What the challenge form posts for a challenge of Smart Words alone. */
    private function wordsForm(array $options = [], array $overrides = []): array
    {
        $words = $this->words();

        return $overrides + [
            'name' => 'Word Challenge',
            'slug' => 'word-challenge',
            'games' => [$words->id],
            'options' => [$words->id => $options + [
                'language' => 'ms',
                'level' => 'medium',
                'turns' => '10',
                'limit' => '15',
                'size' => '13',
                'look' => 'midnight',
            ]],
        ];
    }

    private function recorded(): array
    {
        return json_decode((string) file_get_contents(base_path('tests/Fixtures/words/game-first-round.json')), true);
    }

    private function startWords(GameChallenge $challenge)
    {
        return $this->postJson(route('games.attempts.start', [$challenge, $this->words()]));
    }

    /** Start a game, let as long pass as it took, and send it. */
    private function playRecorded(GameChallenge $challenge, ?callable $spoil = null)
    {
        $token = $this->startWords($challenge)->assertCreated()->json('token');
        $game = $this->recorded();
        $run = ['result' => $game['result'], 'trace' => $game['trace']];

        if ($spoil !== null) {
            $run = $spoil($run);
        }

        $this->wait($game['last_at'] + 4000);

        return $this->finishRun($token, $run);
    }

    private function ready(array $options = []): GameChallenge
    {
        $challenge = $this->opened($this->wordsForm($options));

        $this->clockTo('10:05:00');
        $this->joined($challenge);

        return $challenge;
    }

    public function test_the_game_is_found_by_its_slug_and_its_result_is_a_score(): void
    {
        $game = GameRegistry::for($this->words());

        $this->assertInstanceOf(WordsGame::class, $game);
        $this->assertSame(Game::SCORE_DESC, $game->resultKind());
        $this->assertSame('170 points', $game->formatResult(170));
        $this->assertFileExists(base_path($game->clientEntry()));
    }

    public function test_the_challenge_form_offers_both_languages_and_the_boards(): void
    {
        $this->actingAs($this->superAdmin());

        $this->get(route('admin.games.challenges.create'))
            ->assertOk()
            ->assertSee('Smart Words')
            ->assertSee('Bahasa Melayu')
            ->assertSee('English')
            ->assertSee('Blackboard');
    }

    public function test_what_was_chosen_is_stored_and_anything_made_up_falls_back(): void
    {
        $challenge = $this->draft($this->wordsForm(['language' => 'fr', 'level' => 'genius', 'turns' => '99', 'size' => '12', 'look' => '../etc']));
        $options = $challenge->games->firstWhere('slug', 'words')->pivot->options;

        $this->assertSame(['ms', 'medium', '10', '13', 'paper'], [$options['language'], $options['level'], $options['turns'], $options['size'], $options['look']]);
    }

    public function test_a_game_from_start_to_a_place_on_the_board(): void
    {
        $challenge = $this->ready();
        $game = $this->recorded();

        $start = $this->startWords($challenge)->assertCreated();

        $start->assertJsonPath('game.language', 'ms');
        $start->assertJsonPath('game.size', 13);
        $start->assertJsonPath('game.look', 'midnight');
        $start->assertJsonPath('game.level', 'medium');
        $start->assertJsonPath('game.turns', 10);
        $start->assertJsonPath('game.seed', $game['settings']['seed']);
        $start->assertJsonPath('game.limit_ms', 900000);
        $this->assertStringContainsString('/games/words/list/ms.txt', $start->json('game.words_url'));

        $this->wait($game['last_at'] + 4000);

        $this->finishRun($start->json('token'), ['result' => $game['result'], 'trace' => $game['trace']])->assertOk()->assertJson([
            'recorded' => true,
            'status' => 'finished',
            'counted' => true,
            'result' => $game['result'],
            'result_text' => $game['result'] . ' points',
            'place' => 1,
            'is_best' => true,
        ]);

        $attempt = GameAttempt::sole();

        $this->assertSame($this->words()->id, $attempt->game_id);
        $this->assertSame(GameAttempt::VERDICT_ACCEPTED, $attempt->verdict);
        $this->assertSame($game['trace']['moves'], GameAttemptTrace::sole()->trace['moves']);
    }

    public function test_more_points_than_the_words_make_do_not_count(): void
    {
        $challenge = $this->ready();

        $response = $this->playRecorded($challenge, fn (array $run) => ['result' => $run['result'] + 50] + $run)
            ->assertOk()->assertJson(['counted' => false]);

        // Which check caught it is not for the player to know.
        $this->assertStringNotContainsString('words_', $response->getContent());
        $this->assertSame(['words_score'], GameAttempt::sole()->verdict_reasons);
    }

    public function test_points_with_no_game_behind_them_do_not_count(): void
    {
        $challenge = $this->ready();

        $this->playRecorded($challenge, fn (array $run) => ['result' => 500, 'trace' => ['v' => 1, 'moves' => 'none']])
            ->assertOk()->assertJson(['counted' => false]);

        $this->assertSame(['words_malformed'], GameAttempt::sole()->verdict_reasons);
    }

    public function test_a_word_staff_have_blocked_does_not_count(): void
    {
        $challenge = $this->ready();
        $first = implode('', array_column($this->recorded()['trace']['moves'][0][2], 2));

        // The player's first turn laid one word on an empty board: block exactly that word.
        WordChange::create(['language' => 'ms', 'word' => $first, 'change' => WordChange::BLOCKED]);
        WordList::touched('ms');

        $this->playRecorded($challenge)->assertOk()->assertJson(['counted' => false]);
        $this->assertSame(['words_word'], GameAttempt::sole()->verdict_reasons);
    }

    public function test_a_letter_the_player_never_held_does_not_count(): void
    {
        $challenge = $this->ready();

        $this->playRecorded($challenge, function (array $run) {
            // Z is not in the first seven letters of this bag.
            $run['trace']['moves'][0][2][0][2] = 'Z';

            return $run;
        })->assertOk()->assertJson(['counted' => false]);

        $this->assertSame(['words_hand'], GameAttempt::sole()->verdict_reasons);
    }

    public function test_more_turns_than_the_round_gives_do_not_count(): void
    {
        $challenge = $this->ready(['turns' => '6']);

        $this->playRecorded($challenge)->assertOk()->assertJson(['counted' => false]);
        $this->assertContains(GameAttempt::sole()->verdict_reasons[0], ['words_turns', 'words_malformed']);
    }

    public function test_the_word_list_is_served_to_the_page_without_a_session(): void
    {
        $this->switchGames(true);

        $response = $this->get(route('games.words.list', ['language' => 'ms']))->assertOk();

        $this->assertStringContainsString('text/plain', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString("\nMADU\n", $response->getContent());
        $this->assertCount(0, $response->headers->getCookies());

        // A word staff add is in the list at once, and the address changes with it.
        $before = WordList::version('ms');

        WordChange::create(['language' => 'ms', 'word' => 'KOLOMEE', 'change' => WordChange::ADDED]);
        WordList::touched('ms');

        $this->assertNotSame($before, WordList::version('ms'));
        $this->assertStringContainsString("\nKOLOMEE\n", $this->get(route('games.words.list', ['language' => 'ms']))->getContent());
        $this->get(route('games.words.list', ['language' => 'fr']))->assertNotFound();
    }

    public function test_staff_can_look_at_a_recorded_game_and_try_the_game_out(): void
    {
        $challenge = $this->ready();
        $this->playRecorded($challenge)->assertOk();

        $this->actingAs($this->superAdmin());

        $this->get(route('admin.games.results.replay', GameAttempt::sole()))
            ->assertOk()
            ->assertSee('id="words-root"', false)
            ->assertSee('"mode":"replay"', false);

        $this->get(route('admin.games.catalogue.test', $this->words()))
            ->assertOk()
            ->assertSee('id="words-root"', false)
            ->assertDontSee('id="game-config"', false);
    }

    public function test_the_page_the_game_is_played_on_mounts_smart_words(): void
    {
        $challenge = $this->ready();

        $this->get(route('games.play', [$challenge, $this->words()]))
            ->assertOk()
            ->assertSee('id="words-root"', false)
            ->assertSee('"language":"ms"', false);
    }
}
