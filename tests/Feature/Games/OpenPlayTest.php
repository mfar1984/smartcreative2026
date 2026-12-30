<?php

namespace Tests\Feature\Games;

use App\Models\ChessMatch;
use App\Models\GameFriendship;
use App\Models\GamePlayer;
use App\Support\Games\GameSettings;

/**
 * Open Play: chess between two players, open to everybody who has signed in.
 *
 * The switch staff turn on, the icon, friends, creating a game and waiting in
 * its room, sitting down, and a whole game played through the server with its
 * clocks.
 */
class OpenPlayTest extends GamesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->atNineInTheMorning();
        $this->switchGames(true);
        $this->switchOpenPlay(true);
    }

    private function switchOpenPlay(bool $on): void
    {
        GameSettings::put('open_play', $on ? '1' : '0');
        GameSettings::flush();
    }

    /** A player who has already chosen an icon. */
    private function chessPlayer(string $name, int $icon = 1): GamePlayer
    {
        return $this->player(['display_name' => $name, 'icon' => $icon]);
    }

    /** "e2", "e4" → the number the rules use for that move. */
    private static function mv(string $from, string $to): int
    {
        $square = fn (string $name): int => (8 - (int) $name[1]) * 8 + (ord($name[0]) - 97);

        return $square($from) + $square($to) * 64;
    }

    /** A game created by one player and joined by another: [match, white, black]. */
    private function begun(string $time = 'rapid-10-0'): array
    {
        $host = $this->chessPlayer('Host Player');
        $guest = $this->chessPlayer('Guest Player', 2);

        $this->asPlayer($host);
        $this->post(route('games.open.store'), ['time' => $time, 'access' => 'anyone']);

        $match = ChessMatch::firstOrFail();

        $this->asPlayer($guest);
        $this->post(route('games.open.join', $match))->assertRedirect(route('games.open.room', $match));

        $match->refresh();

        $white = $match->white_id === $host->id ? $host : $guest;
        $black = $match->white_id === $host->id ? $guest : $host;

        return [$match, $white, $black];
    }

    private function play(ChessMatch $match, GamePlayer $player, string $from, string $to)
    {
        $this->asPlayer($player);

        return $this->postJson(route('games.open.move', $match), ['move' => self::mv($from, $to)]);
    }

    /* ---------------------------------------------------------------------
     | The switch
     * ------------------------------------------------------------------ */

    public function test_open_play_is_closed_until_staff_switch_it_on(): void
    {
        $this->switchOpenPlay(false);
        $this->asPlayer($this->chessPlayer('Somebody'));

        $this->get(route('games.open'))->assertNotFound();
        $this->get(route('games.open.create'))->assertNotFound();
        $this->get(route('games.open.state', ['code' => 'ABCDEFG']))->assertNotFound();
        $this->get(route('games'))->assertOk()->assertDontSee('Open Play');
    }

    public function test_open_play_is_closed_while_the_games_are_off_whatever_its_own_switch_says(): void
    {
        $this->switchGames(false);

        $this->assertFalse(GameSettings::openPlay());
    }

    public function test_staff_switch_open_play_on_from_settings(): void
    {
        $this->switchOpenPlay(false);
        $this->actingAs($this->superAdmin());

        $this->get(route('admin.games.settings.index', ['tab' => 'general']))->assertOk()->assertSee('Let players play each other');

        $this->put(route('admin.games.settings.update', 'general'), [
            'enabled' => '1', 'board_poll_seconds' => '10', 'closed_listing_days' => '30', 'open_play' => '1',
        ])->assertRedirect();

        GameSettings::flush();

        $this->assertTrue(GameSettings::openPlay());
        $this->get(route('games'))->assertOk()->assertSee('Open Play');
    }

    public function test_somebody_who_has_not_signed_in_is_sent_to_sign_in(): void
    {
        $this->get(route('games.open'))->assertRedirect(route('games.join'));
    }

    /* ---------------------------------------------------------------------
     | The icon
     * ------------------------------------------------------------------ */

    public function test_every_icon_has_its_picture(): void
    {
        $this->assertCount(16, GamePlayer::ICONS);

        foreach (array_keys(GamePlayer::ICONS) as $number) {
            $this->assertFileExists(public_path(GamePlayer::iconPath($number)));
        }
    }

    public function test_a_player_chooses_an_icon_before_anything_else(): void
    {
        $player = $this->asPlayer($this->player());

        $this->get(route('games.open'))->assertRedirect(route('games.open.icon'));
        $this->get(route('games.open.icon'))->assertOk()->assertSee('Gold King')->assertSee('Gold Pawn');

        $this->put(route('games.open.icon.save'), ['icon' => 99])->assertSessionHasErrors('icon');
        $this->put(route('games.open.icon.save'), ['icon' => 7])->assertRedirect(route('games.open'));

        $this->assertSame(7, $player->fresh()->icon);
        $this->get(route('games.open'))->assertOk()->assertSee('avatar-07.webp');
    }

    /* ---------------------------------------------------------------------
     | Friends
     * ------------------------------------------------------------------ */

    public function test_a_friend_is_asked_by_name_and_becomes_one_when_they_accept(): void
    {
        $ali = $this->chessPlayer('Ali');
        $siti = $this->chessPlayer('Siti', 3);

        $this->asPlayer($ali);
        $this->post(route('games.open.friends.add'), ['name' => 'siti'])->assertSessionHasNoErrors();

        $this->assertCount(0, $ali->friends());

        $this->asPlayer($siti);
        $this->get(route('games.open'))->assertOk()->assertSee('wants to be your friend');
        $this->post(route('games.open.friends.accept', GameFriendship::firstOrFail()));

        $this->assertTrue($ali->friends()->contains($siti));
        $this->assertTrue($siti->friends()->contains($ali));
    }

    public function test_asking_somebody_who_has_already_asked_makes_the_two_friends(): void
    {
        $ali = $this->chessPlayer('Ali');
        $siti = $this->chessPlayer('Siti');

        $this->asPlayer($ali);
        $this->post(route('games.open.friends.add'), ['name' => 'Siti']);
        $this->asPlayer($siti);
        $this->post(route('games.open.friends.add'), ['name' => 'Ali']);

        $this->assertSame(1, GameFriendship::count());
        $this->assertTrue($siti->friends()->contains($ali));
    }

    public function test_a_friend_request_cannot_be_for_oneself_or_for_nobody(): void
    {
        $this->asPlayer($this->chessPlayer('Ali'));

        $this->post(route('games.open.friends.add'), ['name' => 'Ali'])->assertSessionHasErrors('name');
        $this->post(route('games.open.friends.add'), ['name' => 'No Such Player'])->assertSessionHasErrors('name');
        $this->assertSame(0, GameFriendship::count());
    }

    public function test_only_the_one_asked_can_accept_and_either_can_end_it(): void
    {
        $ali = $this->chessPlayer('Ali');
        $siti = $this->chessPlayer('Siti');
        $other = $this->chessPlayer('Other');
        $request = GameFriendship::create(['requester_id' => $ali->id, 'addressee_id' => $siti->id]);

        $this->asPlayer($ali);
        $this->post(route('games.open.friends.accept', $request))->assertNotFound();
        $this->asPlayer($other);
        $this->delete(route('games.open.friends.remove', $request))->assertNotFound();

        $this->asPlayer($siti);
        $this->delete(route('games.open.friends.remove', $request))->assertRedirect();
        $this->assertSame(0, GameFriendship::count());
    }

    /* ---------------------------------------------------------------------
     | Creating a game, and its room
     * ------------------------------------------------------------------ */

    public function test_a_player_creates_a_game_and_waits_in_its_room(): void
    {
        $host = $this->asPlayer($this->chessPlayer('Host Player'));

        $this->get(route('games.open.create'))->assertOk()->assertSee('Rapid 10+0')->assertSee('Friends only');
        $this->post(route('games.open.store'), ['time' => 'blitz-3-2', 'access' => 'anyone']);

        $match = ChessMatch::firstOrFail();

        $this->assertSame([$host->id, 3, 2, 'waiting'], [$match->host_id, $match->minutes, $match->increment, $match->status]);
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{7}$/', $match->code);

        $this->get(route('games.open.room', $match))->assertOk()
            ->assertSee('Waiting for an opponent')
            ->assertSee($match->codeText())
            ->assertSee('Close this game');

        // One game at a time.
        $this->post(route('games.open.store'), ['time' => 'blitz-5-0', 'access' => 'anyone'])
            ->assertRedirect(route('games.open.room', $match));
        $this->assertSame(1, ChessMatch::count());
    }

    public function test_a_waiting_game_is_listed_for_whoever_it_is_open_to(): void
    {
        $host = $this->chessPlayer('Host Player');
        $friend = $this->chessPlayer('Good Friend');
        $stranger = $this->chessPlayer('A Stranger');

        GameFriendship::create(['requester_id' => $host->id, 'addressee_id' => $friend->id, 'accepted_at' => now()]);

        $this->asPlayer($host);
        $this->post(route('games.open.store'), ['time' => 'rapid-10-0', 'access' => 'friends']);

        $match = ChessMatch::firstOrFail();

        $this->asPlayer($friend);
        $this->get(route('games.open'))->assertOk()->assertSee(route('games.open.join', $match));

        $this->asPlayer($stranger);
        $this->get(route('games.open'))->assertOk()->assertDontSee(route('games.open.join', $match));

        // The code is the invitation: whoever was sent it can still sit down.
        $this->post(route('games.open.find'), ['code' => strtolower($match->codeText())])->assertRedirect(route('games.open.room', $match));
        $this->get(route('games.open.room', $match))->assertOk()->assertSee('Play This Game');
    }

    public function test_the_host_invites_a_friend_and_the_game_appears_for_them(): void
    {
        $host = $this->chessPlayer('Host Player');
        $friend = $this->chessPlayer('Good Friend');
        $stranger = $this->chessPlayer('A Stranger');

        GameFriendship::create(['requester_id' => $friend->id, 'addressee_id' => $host->id, 'accepted_at' => now()]);

        $this->asPlayer($host);
        $this->post(route('games.open.store'), ['time' => 'rapid-10-0', 'access' => 'invited']);

        $match = ChessMatch::firstOrFail();

        $this->get(route('games.open.room', $match))->assertOk()->assertSee('Good Friend')->assertSee('Invite');
        $this->post(route('games.open.invite', $match), ['player' => $stranger->id])->assertSessionHasErrors('invite');
        $this->post(route('games.open.invite', $match), ['player' => $friend->id])->assertSessionHasNoErrors();

        $this->asPlayer($friend);
        $this->get(route('games.open'))->assertOk()->assertSee(route('games.open.join', $match))->assertSee('invited you');

        $this->asPlayer($stranger);
        $this->get(route('games.open'))->assertOk()->assertDontSee(route('games.open.join', $match));
    }

    public function test_the_host_closes_a_game_nobody_joined(): void
    {
        $this->asPlayer($this->chessPlayer('Host Player'));
        $this->post(route('games.open.store'), ['time' => 'rapid-10-0', 'access' => 'anyone']);

        $match = ChessMatch::firstOrFail();

        $this->post(route('games.open.close', $match))->assertRedirect(route('games.open'));

        $this->assertSame('closed', $match->fresh()->status);
        $this->get(route('games.open.room', $match))->assertNotFound();
    }

    public function test_a_game_left_waiting_too_long_is_not_listed_and_cannot_be_joined(): void
    {
        $this->asPlayer($this->chessPlayer('Host Player'));
        $this->post(route('games.open.store'), ['time' => 'rapid-10-0', 'access' => 'anyone']);

        $match = ChessMatch::firstOrFail();

        $this->wait((ChessMatch::WAIT_MINUTES + 1) * 60000);

        $this->asPlayer($this->chessPlayer('Late Player'));
        $this->get(route('games.open'))->assertOk()->assertDontSee(route('games.open.join', $match));
        $this->post(route('games.open.join', $match));

        $this->assertSame('waiting', $match->fresh()->status);
    }

    /* ---------------------------------------------------------------------
     | Sitting down
     * ------------------------------------------------------------------ */

    public function test_the_game_begins_when_a_second_player_sits_down(): void
    {
        [$match, $white, $black] = $this->begun('rapid-15-10');

        $this->assertSame('playing', $match->status);
        $this->assertNotNull($match->guest_id);
        $this->assertSame([900000, 900000], [$match->white_ms, $match->black_ms]);
        $this->assertNotSame($white->id, $black->id);

        // The same address is now the board, for both of them.
        $this->asPlayer($white);
        $this->get(route('games.open.room', $match))->assertOk()
            ->assertSee('chess-match-root')
            ->assertSee('"me":"white"', false);

        $this->asPlayer($black);
        $this->get(route('games.open.room', $match))->assertOk()->assertSee('"me":"black"', false);
    }

    public function test_the_host_cannot_sit_in_both_seats_and_a_third_player_finds_the_seat_taken(): void
    {
        $host = $this->asPlayer($this->chessPlayer('Host Player'));
        $this->post(route('games.open.store'), ['time' => 'rapid-10-0', 'access' => 'anyone']);

        $match = ChessMatch::firstOrFail();

        $this->post(route('games.open.join', $match));
        $this->assertSame('waiting', $match->fresh()->status);

        $second = $this->asPlayer($this->chessPlayer('Second Player'));
        $this->post(route('games.open.join', $match));

        $this->asPlayer($this->chessPlayer('Third Player'));
        $this->post(route('games.open.join', $match))->assertSessionHasErrors('join');

        $this->assertSame($second->id, $match->fresh()->guest_id);

        // Watching is allowed; moving is not.
        $this->get(route('games.open.room', $match))->assertOk()->assertSee('"me":null', false);
        $this->postJson(route('games.open.move', $match), ['move' => self::mv('e2', 'e4')])->assertStatus(422);
        $this->assertSame([], $match->fresh()->moves);
    }

    /* ---------------------------------------------------------------------
     | Playing
     * ------------------------------------------------------------------ */

    public function test_a_whole_game_is_played_through_the_server_to_checkmate(): void
    {
        [$match, $white, $black] = $this->begun();

        // The quickest mate there is: 1. f3 e5 2. g4 Qh4#
        $this->play($match, $white, 'f2', 'f3')->assertOk()->assertJsonPath('made', true);
        $this->play($match, $black, 'e7', 'e5')->assertOk();
        $this->play($match, $white, 'g2', 'g4')->assertOk();
        $this->play($match, $black, 'd8', 'h4')->assertOk()
            ->assertJsonPath('state.status', 'finished')
            ->assertJsonPath('state.result', 'black')
            ->assertJsonPath('state.ending', 'checkmate');

        $match->refresh();

        $this->assertCount(4, $match->moves);
        $this->assertTrue($match->winner()->is($black));
        $this->assertNotNull($match->finished_at);

        // Nothing more can be played, and both can still look at the board.
        $this->play($match, $white, 'a2', 'a3')->assertStatus(422);
        $this->get(route('games.open.room', $match))->assertOk()->assertSee('"status":"finished"', false);

        // And the next game can be created.
        $this->post(route('games.open.store'), ['time' => 'rapid-10-0', 'access' => 'anyone']);
        $this->assertSame(2, ChessMatch::count());
    }

    public function test_a_move_the_rules_do_not_allow_is_refused_and_nothing_changes(): void
    {
        [$match, $white, $black] = $this->begun();

        // Not their turn.
        $this->play($match, $black, 'e7', 'e5')->assertStatus(422)->assertJsonPath('made', false);
        // A pawn does not go three squares.
        $this->play($match, $white, 'e2', 'e5')->assertStatus(422)->assertJsonPath('message', 'That move is not allowed.');
        // Not a move at all.
        $this->asPlayer($white);
        $this->postJson(route('games.open.move', $match), ['move' => 'e2e4'])->assertStatus(422);

        $this->assertSame([], $match->fresh()->moves);
        $this->assertSame('playing', $match->fresh()->status);
    }

    public function test_each_side_spends_its_own_time_and_gets_the_seconds_added_after_a_move(): void
    {
        [$match, $white, $black] = $this->begun('blitz-3-2');

        $this->wait(5000);
        $this->play($match, $white, 'e2', 'e4')->assertOk()->assertJsonPath('state.white_ms', 180000 - 5000 + 2000);

        $this->wait(12000);
        $this->play($match, $black, 'e7', 'e5')->assertOk()
            ->assertJsonPath('state.black_ms', 180000 - 12000 + 2000)
            ->assertJsonPath('state.white_ms', 177000);
    }

    public function test_a_clock_that_runs_out_loses_the_game_without_anybody_moving(): void
    {
        [$match, $white, $black] = $this->begun('blitz-3-2');

        $this->play($match, $white, 'e2', 'e4')->assertOk();
        $this->wait(179000);

        $this->getJson(route('games.open.state', ['code' => $match->code]))->assertOk()->assertJsonPath('status', 'playing');

        $this->wait(2000);

        $this->getJson(route('games.open.state', ['code' => $match->code]))->assertOk()
            ->assertJsonPath('status', 'finished')
            ->assertJsonPath('result', 'white')
            ->assertJsonPath('ending', 'timeout')
            ->assertJsonPath('black_ms', 0);
    }

    public function test_a_move_made_after_the_time_ran_out_does_not_count(): void
    {
        [$match, $white] = $this->begun('blitz-3-2');

        $this->wait(181000);
        $this->play($match, $white, 'e2', 'e4')->assertStatus(422)->assertJsonPath('state.result', 'black');

        $this->assertSame([], $match->fresh()->moves);
    }

    public function test_a_player_resigns_and_the_other_wins(): void
    {
        [$match, $white, $black] = $this->begun();

        $this->asPlayer($this->chessPlayer('A Watcher'));
        $this->postJson(route('games.open.resign', $match))->assertStatus(422);

        $this->asPlayer($white);
        $this->postJson(route('games.open.resign', $match))->assertOk()
            ->assertJsonPath('state.result', 'black')
            ->assertJsonPath('state.ending', 'resign');

        $this->assertTrue($match->fresh()->winner()->is($black));
    }

    public function test_the_state_feed_says_who_is_playing_and_how_the_game_stands(): void
    {
        [$match, $white, $black] = $this->begun();

        $this->play($match, $white, 'e2', 'e4');

        $this->getJson(route('games.open.state', ['code' => $match->code]))->assertOk()
            ->assertJsonPath('moves', [self::mv('e2', 'e4')])
            ->assertJsonPath('white.name', $white->label())
            ->assertJsonPath('black.name', $black->label())
            ->assertJsonPath('time', '10+0')
            ->assertJsonStructure(['version', 'white_ms', 'black_ms', 'turn_started_ms', 'server_now', 'white' => ['icon']]);
    }
}
