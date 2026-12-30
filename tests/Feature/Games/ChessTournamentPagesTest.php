<?php

namespace Tests\Feature\Games;

use App\Models\ChessMatch;
use App\Models\ChessPairing;
use App\Models\ChessTournament;
use App\Support\Chess\TournamentDirector;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Chess tournaments as staff and players meet them: the pages, who may do
 * what, and one game played over HTTP from Ready to the result.
 *
 * The rules themselves are ChessTournamentDirectorTest's.
 */
class ChessTournamentPagesTest extends GamesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->switchGames(true);
        $this->atNineInTheMorning();
    }

    private function form(array $over = []): array
    {
        return $over + [
            'name' => 'Booth Cup', 'slug' => '', 'format' => 'league_bracket', 'league_rounds' => 3,
            'upper_size' => 4, 'lower_bracket' => 1, 'max_players' => 16, 'minutes' => 5, 'increment' => 2,
            'replay_minutes' => 3, 'prize_places' => 3, 'rules_note' => 'Be on time.', 'board' => 'marble',
            'light_pieces' => ['silver', 'ice'], 'dark_pieces' => ['gold', 'navy'], 'background' => 'gold',
        ];
    }

    private function tournament(array $attributes = [], int $players = 0): ChessTournament
    {
        $tournament = ChessTournament::create($attributes + [
            'name' => 'Booth Cup', 'slug' => 'booth-cup', 'status' => 'registration', 'format' => 'league',
            'league_rounds' => 1, 'light_pieces' => ['silver', 'ice'], 'dark_pieces' => ['gold', 'navy'],
        ]);

        for ($i = 1; $i <= $players; $i++) {
            app(TournamentDirector::class)->join($tournament, $this->player(['display_name' => "Player{$i}"]));
        }

        return $tournament;
    }

    /* ---------------------------------------------------------------------
     | Staff
     * ------------------------------------------------------------------ */

    public function test_staff_set_a_tournament_up_and_it_starts_as_a_draft(): void
    {
        Storage::fake('public');

        $this->actingAs($this->superAdmin())
            ->get(route('admin.games.chess.create'))
            ->assertOk()->assertSee('League, then Upper and Lower brackets')->assertSee('Tournament Green')->assertSee('Dark Blue');

        $this->post(route('admin.games.chess.store'), $this->form([
            'background_picture' => UploadedFile::fake()->image('hall.jpg', 1920, 1080),
            'sponsor_logos' => [UploadedFile::fake()->image('acme-corp.png', 300, 120), UploadedFile::fake()->image('borneo_bank.png', 300, 120)],
        ]))->assertRedirect(route('admin.games.chess.show', 'booth-cup'));

        $tournament = ChessTournament::firstOrFail();

        $this->assertSame(['draft', 'booth-cup', 'league_bracket', 4, 4, 5, 2, 'marble', 'gold'], [
            $tournament->status, $tournament->slug, $tournament->format, $tournament->upper_size, $tournament->lower_size,
            $tournament->minutes, $tournament->increment, $tournament->board, $tournament->background,
        ]);
        $this->assertSame([['silver', 'ice'], ['gold', 'navy']], [$tournament->light_pieces, $tournament->dark_pieces]);
        $this->assertSame(['Acme Corp', 'Borneo Bank'], array_column($tournament->sponsors, 'name'));
        Storage::disk('public')->assertExists($tournament->background_path);
        Storage::disk('public')->assertExists($tournament->sponsors[0]['path']);

        $this->get(route('admin.games.chess.index'))->assertOk()->assertSee('Booth Cup')->assertSee('Draft');
        $this->get(route('admin.games.chess.show', $tournament))->assertOk()->assertSee('Open For Players');
        $this->get(route('admin.games.chess.edit', $tournament))->assertOk()->assertSee('Acme Corp');

        // A logo is taken away on its own.
        $this->delete(route('admin.games.chess.sponsors.remove', [$tournament, 0]))->assertRedirect();
        $this->assertSame(['Borneo Bank'], array_column($tournament->refresh()->sponsors, 'name'));
    }

    public function test_the_form_refuses_what_it_cannot_use(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('admin.games.chess.store'), $this->form(['name' => 'Live', 'light_pieces' => [], 'board' => 'glass']))
            ->assertSessionHasErrors(['slug', 'light_pieces', 'board']);

        // A dark colour is never offered to the light side.
        $this->post(route('admin.games.chess.store'), $this->form(['light_pieces' => ['navy']]))->assertSessionHasErrors('light_pieces.0');

        $this->assertSame(0, ChessTournament::count());
    }

    public function test_staff_open_it_add_players_and_start_it(): void
    {
        $tournament = $this->tournament(['status' => 'draft']);
        $this->player(['display_name' => 'Aina']);
        $this->player(['display_name' => 'Badrul']);

        $this->actingAs($this->superAdmin());

        $this->post(route('admin.games.chess.start', $tournament))->assertSessionHasErrors('tournament');
        $this->post(route('admin.games.chess.open', $tournament))->assertSessionHasNoErrors();
        $this->post(route('admin.games.chess.players.add', $tournament), ['name' => 'Nobody'])->assertSessionHasErrors('name');
        $this->post(route('admin.games.chess.players.add', $tournament), ['name' => 'aina'])->assertSessionHasNoErrors();
        $this->post(route('admin.games.chess.start', $tournament))->assertSessionHasErrors('tournament');
        $this->post(route('admin.games.chess.players.add', $tournament), ['name' => 'Badrul'])->assertSessionHasNoErrors();
        $this->post(route('admin.games.chess.start', $tournament))->assertSessionHasNoErrors();

        $this->assertSame('league', $tournament->refresh()->status);

        $pairing = $tournament->pairings()->firstOrFail();

        $this->get(route('admin.games.chess.show', $tournament))
            ->assertOk()->assertSee('League Table')->assertSee('Give to Aina')->assertSee('Waiting for the players');

        // What decides who plays whom is locked now; the look is not.
        $this->put(route('admin.games.chess.update', $tournament), $this->form(['slug' => 'booth-cup', 'format' => 'bracket', 'minutes' => 30, 'board' => 'walnut']))
            ->assertSessionHasNoErrors();
        $this->assertSame(['league', 5, 'walnut'], [$tournament->refresh()->format, $tournament->minutes, $tournament->board]);

        // A running tournament is not deleted.
        $this->delete(route('admin.games.chess.destroy', $tournament))->assertSessionHasErrors('tournament');

        // With the game already on the board, giving it away stops it there.
        app(TournamentDirector::class)->ready($pairing, $pairing->a);
        app(TournamentDirector::class)->ready($pairing, $pairing->b);
        $this->get(route('admin.games.chess.show', $tournament))->assertOk()->assertSee('Being played')->assertSee('Watch');

        $this->post(route('admin.games.chess.walkover', [$tournament, $pairing]), ['seat' => $pairing->a->display_name === 'Aina' ? 'a' : 'b'])
            ->assertSessionHasNoErrors();

        $this->assertSame('finished', $tournament->refresh()->status);
        $this->assertSame(['finished', 'walkover'], [ChessMatch::first()->status, ChessMatch::first()->ending]);
        $this->get(route('admin.games.chess.show', $tournament))->assertOk()->assertSee('Final Places');

        $this->delete(route('admin.games.chess.destroy', $tournament))->assertRedirect(route('admin.games.chess.index'));
        $this->assertSame(0, ChessTournament::count() + ChessPairing::count() + ChessMatch::count());
    }

    public function test_only_staff_with_the_challenge_permissions_get_in(): void
    {
        $tournament = $this->tournament();

        $this->get(route('admin.games.chess.index'))->assertRedirect();

        $this->actingAs($this->userWithRole('game-marshal'));

        $this->get(route('admin.games.chess.index'))->assertOk();
        $this->get(route('admin.games.chess.show', $tournament))->assertOk();
        $this->get(route('admin.games.chess.create'))->assertForbidden();
        $this->delete(route('admin.games.chess.destroy', $tournament))->assertForbidden();
    }

    /* ---------------------------------------------------------------------
     | Players and the public
     * ------------------------------------------------------------------ */

    public function test_a_draft_is_not_shown_and_nothing_is_while_the_games_are_off(): void
    {
        $draft = $this->tournament(['status' => 'draft']);
        $open = $this->tournament(['slug' => 'open-cup', 'name' => 'Open Cup']);

        $this->get(route('games.chess'))->assertOk()->assertSee('Open Cup')->assertDontSee('Booth Cup');
        $this->get(route('games.chess.show', $draft))->assertNotFound();
        $this->get(route('games.chess.live', $draft))->assertNotFound();
        $this->get(route('games.chess.feed', ['slug' => $draft->slug]))->assertNotFound();
        $this->get(route('games.chess.show', $open))->assertOk()->assertSee('Sign In To Join');
        $this->get(route('games'))->assertOk()->assertSee('Open Cup');

        $this->switchGames(false);

        $this->get(route('games.chess'))->assertNotFound();
        $this->get(route('games.chess.show', $open))->assertNotFound();
    }

    public function test_a_player_joins_chooses_colours_and_leaves(): void
    {
        $tournament = $this->tournament();
        $player = $this->player(['display_name' => 'Aina']);

        $this->post(route('games.chess.join', $tournament))->assertRedirect(route('games.join'));

        $this->asPlayer($player);

        $this->get(route('games.chess.show', $tournament))->assertOk()->assertSee('Join The Tournament');
        $this->post(route('games.chess.join', $tournament))->assertRedirect(route('games.chess.show', $tournament));
        $this->get(route('games.chess.show', $tournament))->assertOk()->assertSee('You are in')->assertSee('Your pieces')->assertSee('Players so far');

        // Only a colour of the right side, and only one the tournament offers.
        $this->put(route('games.chess.pieces', $tournament), ['light' => 'navy', 'dark' => 'gold'])->assertSessionHasErrors('light');
        $this->put(route('games.chess.pieces', $tournament), ['light' => 'pearl', 'dark' => 'gold'])->assertSessionHasErrors('light');
        $this->put(route('games.chess.pieces', $tournament), ['light' => 'ice', 'dark' => 'navy'])->assertSessionHasNoErrors();

        $entry = $tournament->entries()->firstOrFail();

        $this->assertSame(['ice', 'navy'], [$entry->light, $entry->dark]);

        $this->post(route('games.chess.leave', $tournament))->assertSessionHasNoErrors();
        $this->assertSame(0, $tournament->entries()->count());
    }

    public function test_a_game_is_played_from_ready_to_the_result(): void
    {
        Storage::fake('public');

        $tournament = $this->tournament([
            'sponsors' => [['name' => 'Acme', 'path' => 'chess/tournaments/acme.png']],
            'background_path' => 'chess/tournaments/hall.jpg',
        ], 2);

        app(TournamentDirector::class)->start($tournament);

        $pairing = $tournament->pairings()->with(['a', 'b'])->firstOrFail();
        $white = $pairing->{$pairing->white};
        $black = $pairing->{$pairing->white === 'a' ? 'b' : 'a'};

        // The first to press Ready waits; the second starts the clocks and lands on the board.
        $this->asPlayer($white);
        $this->get(route('games.chess.show', $tournament))->assertOk()->assertSee('Your next game')->assertSee("I'm Ready, Play", false);
        $this->post(route('games.chess.ready', [$tournament, $pairing]))->assertRedirect(route('games.chess.show', $tournament));
        $this->get(route('games.chess.show', $tournament))->assertOk()->assertSee('You are ready');
        $this->assertSame(0, ChessMatch::count());

        $this->asPlayer($black);
        $this->get(route('games.chess.show', $tournament))->assertOk()->assertSee('is ready and waiting');

        $match = null;
        $response = $this->post(route('games.chess.ready', [$tournament, $pairing]));
        $match = ChessMatch::firstOrFail();
        $response->assertRedirect(route('games.chess.play', [$tournament, $match]));

        // The player's own board: their side, the tournament's look, no sponsor band.
        $this->get(route('games.chess.play', [$tournament, $match]))
            ->assertOk()
            ->assertSee('"me":"black"', false)
            ->assertSee('"screen":null', false)
            ->assertSee('chess/tournaments/hall.jpg', false)
            ->assertSee('Booth Cup');

        // It is not an Open Play game, and works with Open Play switched off.
        $this->get(route('games.open.state', ['code' => $match->code]))->assertOk()->assertJsonPath('status', 'playing');

        // Black may not move first.
        $e7e5 = 12 + 28 * 64;
        $e2e4 = 52 + 36 * 64;

        $this->postJson(route('games.chess.move', [$tournament, $match]), ['move' => $e7e5])->assertStatus(422);

        $this->asPlayer($white);
        $this->postJson(route('games.chess.move', [$tournament, $match]), ['move' => $e2e4])->assertOk()->assertJsonPath('made', true);

        // Anybody may watch: the big screen, with the sponsors.
        auth('player')->logout();

        $this->get(route('games.chess.live', $tournament))->assertOk()->assertSee('chess-live-root', false)->assertSee($match->code);
        $this->get(route('games.chess.feed', ['slug' => $tournament->slug]))
            ->assertOk()
            ->assertJsonCount(1, 'games')
            ->assertJsonPath('games.0.moves', [$e2e4])
            ->assertJsonPath('games.0.label', 'Round 1 · Board 1');
        $this->get(route('games.chess.watch', [$tournament, $match]))
            ->assertOk()
            ->assertSee('"me":null', false)
            ->assertSee('"name":"Acme"', false)
            ->assertSee('All live games');

        // Somebody who is not in the game is sent to watch, and cannot move.
        $this->asPlayer($this->player(['display_name' => 'Outsider']));
        $this->get(route('games.chess.play', [$tournament, $match]))->assertRedirect(route('games.chess.watch', [$tournament, $match]));
        $this->postJson(route('games.chess.move', [$tournament, $match]), ['move' => $e7e5])->assertStatus(422);

        // Black resigns: White wins the game, the league and the tournament.
        $this->asPlayer($black);
        $this->postJson(route('games.chess.resign', [$tournament, $match]))->assertOk()->assertJsonPath('state.result', 'white');

        $this->assertSame('finished', $tournament->refresh()->status);
        $this->assertSame($white->id, $tournament->entries()->where('place', 1)->value('game_player_id'));

        $this->get(route('games.chess.show', $tournament))->assertOk()->assertSee('Final result')->assertSee($white->display_name);
        $this->get(route('games.chess'))->assertOk()->assertSee('Champions');
        $this->get(route('games.hall-of-fame'))->assertOk()->assertSee('Smart Chess champions')->assertSee($white->display_name);
        $this->get(route('games.chess.feed', ['slug' => $tournament->slug]))->assertOk()->assertJsonCount(0, 'games')->assertJsonPath('status', 'finished');
    }

    public function test_a_game_of_another_tournament_is_not_shown_under_this_one(): void
    {
        $one = $this->tournament([], 2);
        $two = $this->tournament(['slug' => 'other-cup', 'name' => 'Other Cup'], 0);

        app(TournamentDirector::class)->start($one);

        $pairing = $one->pairings()->with(['a', 'b'])->firstOrFail();
        app(TournamentDirector::class)->ready($pairing, $pairing->a);
        app(TournamentDirector::class)->ready($pairing, $pairing->b);

        $match = ChessMatch::firstOrFail();

        $this->get(route('games.chess.watch', [$two, $match]))->assertNotFound();
        $this->get(route('games.chess.watch', [$one, $match]))->assertOk();

        // Nor is it an Open Play game anybody can sit down at.
        $this->switchOpenPlay();
        $this->asPlayer($this->player());
        $this->get(route('games.open.room', $match))->assertNotFound();
    }

    private function switchOpenPlay(): void
    {
        \App\Support\Games\GameSettings::put('open_play', '1');
        \App\Support\Games\GameSettings::flush();
    }
}
