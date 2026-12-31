<?php

namespace Tests\Feature\Games;

use App\Models\GamePlayer;
use App\Models\WordChange;
use App\Models\WordEntry;
use App\Models\WordMatch;
use App\Models\WordPairing;
use App\Models\WordTournament;
use App\Support\Words\WordList;
use App\Support\Words\WordTournamentDirector;
use Illuminate\Http\UploadedFile;

/**
 * Smart Words tournaments as people meet them: staff setting one up and
 * running it, players joining and playing, and everybody else watching. And
 * the word list staff keep.
 *
 * Who is paired with whom is covered by WordTournamentDirectorTest, and the
 * turns of a game by WordsOpenPlayTest.
 */
class WordTournamentPagesTest extends GamesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->atNineInTheMorning();
        $this->switchGames(true);

        WordList::load('ms', file(database_path('data/words/ms.txt'), FILE_IGNORE_NEW_LINES));
    }

    private function form(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Borneo Word Cup', 'slug' => '', 'format' => 'bracket', 'league_rounds' => 3, 'upper_size' => 4, 'lower_bracket' => '0',
            'max_players' => 8, 'language' => 'ms', 'wrong_word' => 'keep', 'size' => 11, 'minutes' => 10, 'replay_minutes' => 5,
            'bonus' => 40, 'look' => 'board', 'prize_places' => 2, 'hall_of_fame' => '1', 'rules_note' => 'Be on time.',
        ];
    }

    /** A two-player final, started: [tournament, pairing, a, b]. */
    private function started(): array
    {
        $tournament = WordTournament::create([
            'name' => 'Borneo Word Cup', 'slug' => 'borneo-word-cup', 'status' => 'registration', 'format' => 'bracket',
            'language' => 'ms', 'size' => 11, 'minutes' => 10, 'prize_places' => 2,
        ]);
        $director = app(WordTournamentDirector::class);
        $a = $this->player(['display_name' => 'Aina', 'icon' => 1]);
        $b = $this->player(['display_name' => 'Badrul', 'icon' => 2]);

        $director->join($tournament, $a);
        $director->join($tournament, $b);
        $this->assertNull($director->start($tournament));

        $pairing = $tournament->pairings()->with(['a', 'b'])->firstOrFail();

        return [$tournament->refresh(), $pairing, $pairing->a, $pairing->b];
    }

    /** Both players press Ready; returns the game that begins. */
    private function bothReady(WordTournament $tournament, WordPairing $pairing, GamePlayer $a, GamePlayer $b): WordMatch
    {
        $this->asPlayer($a);
        $this->post(route('games.words.ready', [$tournament, $pairing]))->assertRedirect(route('games.words.show', $tournament));

        $this->asPlayer($b);
        $response = $this->post(route('games.words.ready', [$tournament, $pairing]));
        $match = WordMatch::firstOrFail();

        $response->assertRedirect(route('games.words.play', [$tournament, $match]));

        return $match;
    }

    /* ---------------------------------------------------------------------
     | Staff
     * ------------------------------------------------------------------ */

    public function test_staff_set_a_tournament_up_on_the_form_and_it_is_a_draft(): void
    {
        $this->actingAs($this->superAdmin());

        $this->get(route('admin.games.words.create'))->assertOk()
            ->assertSee('New Word Tournament')->assertSee('The Words')->assertSee('The Board')->assertSee('Bahasa Melayu')->assertSee('Blackboard');

        $this->post(route('admin.games.words.store'), $this->form())->assertSessionHasNoErrors();

        $tournament = WordTournament::sole();

        $this->assertSame(
            ['borneo-word-cup', 'draft', 'bracket', 'ms', 'keep', 11, 10, 5, 40, 'board', 2, true],
            [$tournament->slug, $tournament->status, $tournament->format, $tournament->language, $tournament->wrong_word, $tournament->size,
                $tournament->minutes, $tournament->replay_minutes, $tournament->bonus, $tournament->look, $tournament->prize_places, $tournament->hall_of_fame],
        );

        $this->get(route('admin.games.words.index'))->assertOk()->assertSee('Borneo Word Cup')->assertSee('Word List');
        $this->get(route('admin.games.words.show', $tournament))->assertOk()->assertSee('Borneo Word Cup');
        $this->get(route('admin.games.words.edit', $tournament))->assertOk()->assertSee('Save Tournament');

        // A draft is nobody's business but the staff's.
        $this->get(route('games.words.show', $tournament))->assertNotFound();
    }

    public function test_what_the_form_cannot_mean_is_refused(): void
    {
        $this->actingAs($this->superAdmin());

        $this->post(route('admin.games.words.store'), $this->form(['language' => 'fr', 'size' => 12, 'minutes' => 0, 'look' => 'neon', 'slug' => 'open']))
            ->assertSessionHasErrors(['language', 'size', 'minutes', 'look', 'slug']);

        // English has no words loaded here: a tournament in it could never be played.
        $this->post(route('admin.games.words.store'), $this->form(['language' => 'en']))->assertSessionHasErrors('language');

        $this->assertSame(0, WordTournament::count());
    }

    public function test_staff_open_it_put_players_in_start_it_and_give_a_game_away(): void
    {
        $this->actingAs($this->superAdmin());
        $this->post(route('admin.games.words.store'), $this->form());

        $tournament = WordTournament::sole();
        $this->player(['display_name' => 'Aina']);
        $this->player(['display_name' => 'Badrul']);

        $this->post(route('admin.games.words.open', $tournament))->assertSessionHasNoErrors();
        $this->post(route('admin.games.words.players.add', $tournament), ['name' => 'Aina'])->assertSessionHasNoErrors();
        $this->post(route('admin.games.words.players.add', $tournament), ['name' => 'Nobody Here'])->assertSessionHasErrors('name');
        $this->post(route('admin.games.words.start', $tournament))->assertSessionHasErrors('tournament');

        $this->post(route('admin.games.words.players.add', $tournament), ['name' => 'Badrul'])->assertSessionHasNoErrors();
        $this->post(route('admin.games.words.start', $tournament))->assertSessionHasNoErrors();

        $pairing = $tournament->pairings()->sole();

        $this->get(route('admin.games.words.show', $tournament))->assertOk()->assertSee('Give to Aina')->assertSee('Give to Badrul');

        $this->post(route('admin.games.words.walkover', [$tournament, $pairing]), ['seat' => 'a'])->assertSessionHasNoErrors();

        $tournament->refresh();

        $this->assertSame('finished', $tournament->status);
        $this->assertSame($pairing->fresh()->a_id, $tournament->entries()->where('place', 1)->value('game_player_id'));

        // What decides who plays whom cannot change any more; the look still can.
        $this->put(route('admin.games.words.update', $tournament), $this->form(['language' => 'en', 'size' => 15, 'look' => 'midnight']))->assertSessionHasNoErrors();
        $this->assertSame(['ms', 11, 'midnight'], [$tournament->refresh()->language, $tournament->size, $tournament->look]);

        // The winners are on the public pages.
        $this->get(route('games.words.show', $tournament))->assertOk()->assertSee('Final result');
        $this->get(route('games.words'))->assertOk()->assertSee('Champions');
        $this->get(route('games.hall-of-fame'))->assertOk()->assertSee('Smart Words champions')->assertSee('Borneo Word Cup');

        $this->delete(route('admin.games.words.destroy', $tournament))->assertRedirect(route('admin.games.words.index'));
        $this->assertSame(0, WordTournament::count());
    }

    /* ---------------------------------------------------------------------
     | Players and the public
     * ------------------------------------------------------------------ */

    public function test_a_player_joins_while_it_is_open_and_leaves_again(): void
    {
        $tournament = WordTournament::create(['name' => 'Open Cup', 'slug' => 'open-cup', 'status' => 'registration', 'format' => 'bracket']);

        $this->get(route('games.words.show', $tournament))->assertOk()->assertSee('Sign In To Join');
        $this->get(route('games.words'))->assertOk()->assertSee('Open Cup')->assertSee('Join now');

        $player = $this->asPlayer($this->player(['icon' => 1]));

        $this->post(route('games.words.join', $tournament))->assertSessionHasNoErrors();
        $this->assertSame([$player->id], $tournament->entries()->pluck('game_player_id')->all());
        $this->get(route('games.words.show', $tournament))->assertOk()->assertSee('You are in');

        $this->post(route('games.words.leave', $tournament))->assertSessionHasNoErrors();
        $this->assertSame(0, $tournament->entries()->count());
    }

    public function test_both_players_press_ready_and_each_gets_a_board_with_their_own_letters(): void
    {
        [$tournament, $pairing, $a, $b] = $this->started();

        $this->asPlayer($a);
        $this->get(route('games.words.show', $tournament))->assertOk()->assertSee('Your next game');

        $match = $this->bothReady($tournament, $pairing, $a, $b);

        $this->assertSame(['playing', $a->id, $b->id, 11, 'ms'], [$match->status, $match->host_id, $match->guest_id, $match->size, $match->language]);

        // Seat b is the guest: their page has the guest's token and nothing of the host's.
        $page = $this->get(route('games.words.play', [$tournament, $match]))->assertOk()->assertSee('id="words-match-root"', false);

        $this->assertStringContainsString($match->seatToken('guest'), $page->getContent());
        $this->assertStringNotContainsString($match->seatToken('host'), $page->getContent());
        $this->assertStringContainsString('"rack":"' . $match->state['hands']['guest'] . '"', $page->getContent());

        // Whoever is not in the game is sent to watch, and sees no hand and the sponsors' place.
        $this->asPlayer($this->player(['icon' => 3]));
        $this->get(route('games.words.play', [$tournament, $match]))->assertRedirect(route('games.words.watch', [$tournament, $match]));

        $watch = $this->get(route('games.words.watch', [$tournament, $match]))->assertOk();

        $this->assertStringContainsString('"seat":null', $watch->getContent());
        $this->assertStringContainsString('"screen":{"sponsors":[]}', $watch->getContent());
        $this->assertStringNotContainsString($match->state['hands']['host'] . '"', $watch->getContent());
    }

    public function test_a_game_is_played_through_the_tournaments_own_address_and_decides_it(): void
    {
        [$tournament, $pairing, $a, $b] = $this->started();
        $match = $this->bothReady($tournament, $pairing, $a, $b);

        $state = $match->state;
        $state['hands'] = ['host' => 'MADUITA', 'guest' => 'SEDBKLN'];
        $match->forceFill(['state' => $state, 'turn' => 'host', 'first' => 'host'])->save();

        // 11 × 11: the middle row is 5.
        $this->asPlayer($a);
        $this->postJson(route('games.words.move', [$tournament, $match]), ['type' => 'place', 'tiles' => [[5, 4, 'M'], [5, 5, 'A'], [5, 6, 'D'], [5, 7, 'U']]])
            ->assertOk()->assertJsonPath('made', true)->assertJsonPath('state.scores.host', 10)->assertJsonPath('state.turn', 'guest');

        // A game of another tournament cannot be reached through this one.
        $other = WordTournament::create(['name' => 'Other Cup', 'slug' => 'other-cup', 'status' => 'registration']);
        $this->postJson(route('games.words.move', [$other, $match]), ['type' => 'pass'])->assertNotFound();

        $this->asPlayer($b);
        $this->postJson(route('games.words.resign', [$tournament, $match]))->assertOk()->assertJsonPath('state.result', 'host');

        $pairing->refresh();
        $tournament->refresh();

        $this->assertSame(['done', 'a', $a->id, 10, 0], [$pairing->status, $pairing->result, $pairing->winner_id, $pairing->a_score, $pairing->b_score]);
        $this->assertSame('finished', $tournament->status);
        $this->assertSame([1 => $a->id, 2 => $b->id], $tournament->entries()->orderBy('place')->pluck('game_player_id', 'place')->all());
    }

    public function test_the_list_of_live_games_shows_every_board_and_nobodys_letters(): void
    {
        [$tournament, $pairing, $a, $b] = $this->started();

        $this->get(route('games.words.live', $tournament))->assertOk()->assertSee('id="words-live-root"', false);
        $this->getJson(route('games.words.feed', ['slug' => $tournament->slug]))->assertOk()->assertJsonCount(0, 'games');

        $match = $this->bothReady($tournament, $pairing, $a, $b);

        $feed = $this->getJson(route('games.words.feed', ['slug' => $tournament->slug]))->assertOk();

        $feed->assertJsonCount(1, 'games')->assertJsonPath('games.0.code', $match->code)->assertJsonPath('games.0.label', 'Final')
            ->assertJsonPath('games.0.rack', null)->assertJsonPath('games.0.host.name', $a->display_name)
            ->assertJsonPath('games.0.url', route('games.words.watch', [$tournament, $match]));

        $this->assertStringNotContainsString($match->state['hands']['host'], $feed->getContent());
        $this->assertCount(0, $feed->headers->getCookies());

        // A clock that has run out is noticed by the feed, so a game nobody looks at still ends.
        $this->wait(601000);
        $this->getJson(route('games.words.feed', ['slug' => $tournament->slug]))->assertOk()->assertJsonCount(0, 'games');
        $this->assertSame(['finished', 'timeout'], [$match->refresh()->status, $match->ending]);
        $this->assertSame('finished', $tournament->refresh()->status);

        $this->getJson(route('games.words.feed', ['slug' => 'no-such-cup']))->assertNotFound();
    }

    /* ---------------------------------------------------------------------
     | The word list
     * ------------------------------------------------------------------ */

    public function test_staff_check_add_block_and_take_back_a_word(): void
    {
        $this->actingAs($admin = $this->superAdmin());

        $this->get(route('admin.games.words.list'))->assertOk()->assertSee('Word List')->assertSee('Check A Word')->assertSee('Changes Made By Staff');
        $this->get(route('admin.games.words.list', ['language' => 'ms', 'word' => 'madu']))->assertOk()->assertSee('can be played');
        $this->get(route('admin.games.words.list', ['language' => 'ms', 'word' => 'kolomee']))->assertOk()->assertSee('It is not in the list.');
        $this->get(route('admin.games.words.list', ['language' => 'ms', 'word' => 'nasi-lemak']))->assertOk()->assertSee('cannot be a word on the board');

        $this->post(route('admin.games.words.list.store'), ['language' => 'ms', 'change' => 'added', 'word' => 'kolomee', 'note' => 'Local dish'])->assertSessionHasNoErrors();
        $this->post(route('admin.games.words.list.store'), ['language' => 'ms', 'change' => 'blocked', 'word' => 'MADU'])->assertSessionHasNoErrors();

        $this->assertTrue(WordList::has('ms', 'KOLOMEE'));
        $this->assertFalse(WordList::has('ms', 'MADU'));
        $this->assertSame($admin->id, WordChange::where('word', 'KOLOMEE')->value('user_id'));

        $this->get(route('admin.games.words.list'))->assertOk()->assertSee('KOLOMEE')->assertSee('Local dish')->assertSee('Take Back');

        // Changes that would change nothing are not kept, and what is not a word is refused.
        $this->post(route('admin.games.words.list.store'), ['language' => 'ms', 'change' => 'blocked', 'word' => 'ZZZZZ'])->assertSessionHasNoErrors();
        $this->post(route('admin.games.words.list.store'), ['language' => 'ms', 'change' => 'added', 'word' => 'nasi lemak'])->assertSessionHasErrors('word');
        $this->assertSame(2, WordChange::count());

        $this->delete(route('admin.games.words.list.destroy', WordChange::where('word', 'MADU')->sole()))->assertSessionHasNoErrors();
        $this->assertTrue(WordList::has('ms', 'MADU'));
    }

    public function test_staff_load_a_list_from_a_file_and_their_own_changes_are_kept(): void
    {
        $this->actingAs($this->superAdmin());

        WordChange::create(['language' => 'en', 'word' => 'KOLOMEE', 'change' => 'added']);

        $file = UploadedFile::fake()->createWithContent('english.txt', "\u{FEFF}apple\nBanana,fruit\nco-op\nLondon\nx\nabcdefghijklmnopq\ncherry\n# a comment\n");

        $this->post(route('admin.games.words.list.import'), ['language' => 'en', 'file' => $file])
            ->assertRedirect(route('admin.games.words.list', ['language' => 'en']));

        // A hyphen, a name, one letter and seventeen letters are left out.
        $this->assertSame(['APPLE', 'CHERRY'], WordEntry::where('language', 'en')->orderBy('word')->pluck('word')->all());
        $this->assertSame(3, WordList::count('en'));

        $again = UploadedFile::fake()->createWithContent('english.csv', "damson\n");

        $this->post(route('admin.games.words.list.import'), ['language' => 'en', 'file' => $again, 'replace' => '1'])->assertSessionHasNoErrors();

        $this->assertSame(['DAMSON'], WordEntry::where('language', 'en')->pluck('word')->all());
        $this->assertTrue(WordList::has('en', 'KOLOMEE'));
        $this->assertSame(3224, WordList::count('ms'));
    }

    public function test_somebody_who_may_only_look_cannot_change_the_list(): void
    {
        $this->actingAs($this->userWithRole('referee'));

        $this->get(route('admin.games.words.list'))->assertForbidden();
        $this->post(route('admin.games.words.list.store'), ['language' => 'ms', 'change' => 'added', 'word' => 'KOLOMEE'])->assertForbidden();

        $this->assertSame(0, WordChange::count());
    }
}
