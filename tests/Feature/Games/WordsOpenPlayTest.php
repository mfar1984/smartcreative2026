<?php

namespace Tests\Feature\Games;

use App\Games\Words\WordsRules;
use App\Models\GameFriendship;
use App\Models\GamePlayer;
use App\Models\WordMatch;
use App\Support\Games\GameSettings;
use App\Support\Words\WordList;

/**
 * Open Play for Smart Words: a game between two players, kept by the server.
 *
 * Creating a game and waiting in its room, sitting down, and whole turns
 * played through the server: words that count, words that are not in the
 * list, changing letters, passing, the ways a game ends, and that nobody is
 * shown anybody else's letters.
 */
class WordsOpenPlayTest extends GamesTestCase
{
    /** Row 6 is the middle of a 13 × 13 board. */
    private const MADU = [[6, 5, 'M'], [6, 6, 'A'], [6, 7, 'D'], [6, 8, 'U']];

    protected function setUp(): void
    {
        parent::setUp();

        $this->atNineInTheMorning();
        $this->switchGames(true);
        $this->switchOpenPlay(true);

        WordList::load('ms', file(database_path('data/words/ms.txt'), FILE_IGNORE_NEW_LINES));
    }

    private function switchOpenPlay(bool $on): void
    {
        GameSettings::put('open_play', $on ? '1' : '0');
        GameSettings::flush();
    }

    private function form(array $overrides = []): array
    {
        return $overrides + ['language' => 'ms', 'size' => 13, 'minutes' => 10, 'wrong_word' => 'keep', 'access' => 'anyone'];
    }

    /** A game created by one player and joined by another: [match, host, guest]. */
    private function begun(array $form = []): array
    {
        $host = $this->player(['display_name' => 'Host Player', 'icon' => 1]);
        $guest = $this->player(['display_name' => 'Guest Player', 'icon' => 2]);

        $this->asPlayer($host);
        $this->post(route('games.words.open.store'), $this->form($form))->assertSessionHasNoErrors();

        $match = WordMatch::firstOrFail();

        $this->asPlayer($guest);
        $this->post(route('games.words.open.join', $match))->assertRedirect(route('games.words.open.room', $match));

        return [$match->refresh(), $host, $guest];
    }

    /** Put chosen letters in both hands and the bag, with the host to play. */
    private function deal(WordMatch $match, string $host, string $guest, string $bag = 'AAAAAAAAAAAAAAAAAAAA'): WordMatch
    {
        $state = $match->state;
        $state['hands'] = ['host' => $host, 'guest' => $guest];
        $state['bag'] = $bag;

        $match->forceFill(['state' => $state, 'turn' => 'host', 'first' => 'host'])->save();

        return $match;
    }

    private function turn(WordMatch $match, GamePlayer $player, array $body)
    {
        $this->asPlayer($player);

        return $this->postJson(route('games.words.open.move', $match), $body);
    }

    private function feed(WordMatch $match, ?string $token = null)
    {
        return $this->getJson(route('games.words.state', ['code' => $match->code]), $token ? ['X-Seat' => $token] : []);
    }

    public function test_it_is_all_not_found_while_open_play_is_switched_off(): void
    {
        [$match] = $this->begun();

        $this->switchOpenPlay(false);

        $this->get(route('games.words.open.create'))->assertNotFound();
        $this->get(route('games.words.open.room', $match))->assertNotFound();
        $this->feed($match)->assertNotFound();

        // The front page stays, and says so.
        $this->get(route('games.words'))->assertOk()->assertSee('Open Play is not switched on just now.');
    }

    public function test_the_front_page_shows_the_three_ways_to_play(): void
    {
        $this->get(route('games.words'))
            ->assertOk()
            ->assertSee('Against the computer')
            ->assertSee('Open Play')
            ->assertSee('League And Bracket')
            ->assertSee('Sign In To Play');

        $this->asPlayer($this->player(['icon' => 3]));

        $this->get(route('games.words'))->assertOk()->assertSee('Create A Game')->assertSee('Have a code?');
    }

    public function test_a_player_without_an_icon_chooses_one_first(): void
    {
        $this->asPlayer($this->player());

        $this->get(route('games.words.open.create'))->assertRedirect(route('games.open.icon'));
    }

    public function test_a_game_is_created_with_what_was_chosen_and_waits_in_its_room(): void
    {
        $host = $this->asPlayer($this->player(['display_name' => 'Host Player', 'icon' => 1]));

        $this->get(route('games.words.open.create'))->assertOk()->assertSee('Bahasa Melayu')->assertSee('No clock');

        $this->post(route('games.words.open.store'), $this->form(['language' => 'en', 'size' => 15, 'minutes' => 0, 'wrong_word' => 'lose', 'access' => 'friends']))
            ->assertRedirect();

        $match = WordMatch::sole();

        $this->assertSame(['en', 15, 0, 'lose', 'friends', 'waiting', $host->id], [$match->language, $match->size, $match->minutes, $match->wrong_word, $match->access, $match->status, $match->host_id]);

        $this->get(route('games.words.open.room', $match))->assertOk()->assertSee('Waiting for an opponent')->assertSee($match->codeText());

        // A second game is not made while the first is open.
        $this->post(route('games.words.open.store'), $this->form())->assertRedirect(route('games.words.open.room', $match));
        $this->assertSame(1, WordMatch::count());

        // Anything made up is refused.
        $this->post(route('games.words.open.close', $match))->assertRedirect(route('games.words'));
        $this->post(route('games.words.open.store'), $this->form(['language' => 'fr', 'size' => 12]))->assertSessionHasErrors(['language', 'size']);
    }

    public function test_a_game_is_found_by_its_code_and_listed_for_those_who_may_join(): void
    {
        $host = $this->player(['display_name' => 'Host Player', 'icon' => 1]);
        $friend = $this->player(['display_name' => 'A Friend', 'icon' => 2]);
        $stranger = $this->player(['display_name' => 'A Stranger', 'icon' => 3]);

        GameFriendship::create(['requester_id' => $host->id, 'addressee_id' => $friend->id, 'accepted_at' => now()]);

        $this->asPlayer($host);
        $this->post(route('games.words.open.store'), $this->form(['access' => 'friends']));

        $match = WordMatch::sole();

        $this->asPlayer($friend);
        $this->get(route('games.words'))->assertOk()->assertSee('Host Player')->assertSee('friends only');

        $this->asPlayer($stranger);
        $this->get(route('games.words'))->assertOk()->assertDontSee('friends only');

        // The code is the invitation: whoever has it may sit down.
        $this->post(route('games.words.open.find'), ['code' => strtolower($match->codeText())])->assertRedirect(route('games.words.open.room', $match));
        $this->post(route('games.words.open.find'), ['code' => 'ZZZZZZZ'])->assertSessionHasErrors('code');
        $this->get(route('games.words.open.room', $match))->assertOk()->assertSee('Play This Game');
    }

    public function test_sitting_down_deals_seven_letters_each_and_starts_the_clock(): void
    {
        [$match, $host, $guest] = $this->begun();

        $this->assertSame(['playing', $guest->id, 600000, 600000], [$match->status, $match->guest_id, $match->host_ms, $match->guest_ms]);
        $this->assertContains($match->first, ['host', 'guest']);
        $this->assertSame($match->first, $match->turn);
        $this->assertSame([7, 7, 66], [strlen($match->state['hands']['host']), strlen($match->state['hands']['guest']), strlen($match->state['bag'])]);

        // Nobody else can sit down now.
        $this->asPlayer($this->player(['icon' => 4]));
        $this->post(route('games.words.open.join', $match))->assertSessionHasErrors('join');
    }

    public function test_a_hand_is_shown_to_its_own_player_and_nobody_else(): void
    {
        [$match, $host, $guest] = $this->begun();
        $this->deal($match, 'MADUITA', 'SEDBKLN');

        // With no token: the board and the scores, and nobody's letters.
        $public = $this->feed($match)->assertOk()->assertJsonPath('rack', null)->assertJsonPath('racks', null)->assertJsonPath('me', null);

        $this->assertStringNotContainsString('MADUITA', $public->getContent());
        $this->assertStringNotContainsString('SEDBKLN', $public->getContent());
        $this->assertSame(['host' => 7, 'guest' => 7], $public->json('held'));
        $this->assertCount(0, $public->headers->getCookies());

        // With a seat's token: that seat's letters, and the other's only among everything unseen.
        $mine = $this->feed($match, $match->seatToken('host'))->assertOk()->assertJsonPath('rack', 'MADUITA')->assertJsonPath('me', 'host');

        $this->assertStringNotContainsString('SEDBKLN', $mine->getContent());
        $this->assertSame(20 + 7, strlen($mine->json('unseen')));

        $this->feed($match, $match->seatToken('guest'))->assertJsonPath('rack', 'SEDBKLN');
        $this->feed($match, str_repeat('a', 40))->assertJsonPath('rack', null);

        // The page each player opens carries their own token and their own letters.
        $this->asPlayer($host);
        $page = $this->get(route('games.words.open.room', $match))->assertOk()->assertSee('id="words-match-root"', false);

        $this->assertStringContainsString($match->seatToken('host'), $page->getContent());
        $this->assertStringNotContainsString($match->seatToken('guest'), $page->getContent());
        $this->assertStringNotContainsString('SEDBKLN', $page->getContent());

        // Somebody who is only watching gets neither.
        $this->asPlayer($this->player(['icon' => 5]));
        $watching = $this->get(route('games.words.open.room', $match))->assertOk();

        $this->assertStringNotContainsString('MADUITA', $watching->getContent());
        $this->assertStringContainsString('"seat":null', $watching->getContent());
    }

    public function test_a_word_scores_fills_the_hand_again_and_passes_the_turn(): void
    {
        [$match, $host, $guest] = $this->begun();
        $this->deal($match, 'MADUITA', 'SEDBKLN', 'RRRRRRRRRRRR');

        $this->turn($match, $guest, ['type' => 'place', 'tiles' => [[6, 6, 'S'], [6, 7, 'E']]])->assertStatus(422)->assertJsonPath('made', false);

        $this->wait(4000);

        $answer = $this->turn($match, $host, ['type' => 'place', 'tiles' => self::MADU])->assertOk();

        $answer->assertJsonPath('made', true)->assertJsonPath('score', 10)->assertJsonPath('state.turn', 'guest')
            ->assertJsonPath('state.scores.host', 10)->assertJsonPath('state.rack', 'ITARRRR')->assertJsonPath('state.bag', 8)
            ->assertJsonPath('state.last', self::MADU);

        $match->refresh();

        // The four seconds the host thought came off the host's clock only.
        $this->assertSame([596000, 600000], [$match->host_ms, $match->guest_ms]);

        // The guest builds down to the U of MADU.
        $this->turn($match, $guest, ['type' => 'place', 'tiles' => [[3, 8, 'S'], [4, 8, 'E'], [5, 8, 'D']]])
            ->assertOk()->assertJsonPath('made', true)->assertJsonPath('score', 12)->assertJsonPath('state.scores.guest', 12)
            ->assertJsonPath('state.turns.1.words.0.0', 'SEDU');
    }

    public function test_a_turn_the_board_or_the_hand_does_not_allow_is_refused_and_changes_nothing(): void
    {
        [$match, $host] = $this->begun();
        $this->deal($match, 'MADUITA', 'SEDBKLN');

        foreach ([
            [[0, 0, 'M'], [0, 1, 'A']],                     // not across the star
            [[6, 6, 'Z'], [6, 7, 'A']],                     // a letter not in the hand
            [[6, 6, 'A'], [6, 7, 'A'], [6, 8, 'A']],        // more of a letter than is held
            [[6, 6, 'M']],                                  // one letter is no word
            'MADU',                                         // not a turn at all
        ] as $tiles) {
            $this->turn($match, $host, ['type' => 'place', 'tiles' => $tiles])->assertStatus(422)->assertJsonPath('made', false);
        }

        $this->turn($match, $host, ['type' => 'dance'])->assertStatus(422);

        $match->refresh();

        $this->assertSame(['host', 0, 'MADUITA'], [$match->turn, $match->host_score, $match->state['hands']['host']]);
        $this->assertSame(WordsRules::emptyBoard(13), $match->state['board']);
    }

    public function test_a_word_that_is_not_in_the_list_goes_back_and_the_player_keeps_the_turn(): void
    {
        [$match, $host] = $this->begun();
        $this->deal($match, 'MADUITX', 'SEDBKLN');

        $this->turn($match, $host, ['type' => 'place', 'tiles' => [[6, 6, 'X'], [6, 7, 'U']]])
            ->assertOk()->assertJsonPath('made', false)->assertJsonPath('rejected', ['XU'])->assertJsonPath('state.turn', 'host')
            ->assertJsonPath('state.rack', 'MADUITX')->assertJsonMissingPath('lost');

        $this->assertSame(WordsRules::emptyBoard(13), $match->refresh()->state['board']);
    }

    public function test_where_the_game_says_so_a_wrong_word_loses_the_turn(): void
    {
        [$match, $host] = $this->begun(['wrong_word' => 'lose']);
        $this->deal($match, 'MADUITX', 'SEDBKLN');

        $this->turn($match, $host, ['type' => 'place', 'tiles' => [[6, 6, 'X'], [6, 7, 'U']]])
            ->assertOk()->assertJsonPath('made', false)->assertJsonPath('lost', true)->assertJsonPath('rejected', ['XU'])
            ->assertJsonPath('state.turn', 'guest')->assertJsonPath('state.rack', 'MADUITX')->assertJsonPath('state.turns.0.type', 'lost');
    }

    public function test_letters_are_changed_for_new_ones_and_the_turn_passes(): void
    {
        [$match, $host, $guest] = $this->begun();
        $this->deal($match, 'MADUITA', 'SEDBKLN', 'RRRRRRR');

        $this->turn($match, $host, ['type' => 'swap', 'letters' => 'ZZ'])->assertStatus(422);

        $this->turn($match, $host, ['type' => 'swap', 'letters' => 'IT'])
            ->assertOk()->assertJsonPath('made', true)->assertJsonPath('state.turn', 'guest')->assertJsonPath('state.bag', 7)
            ->assertJsonPath('state.turns.0.type', 'swap')->assertJsonPath('state.turns.0.count', 2);

        $match->refresh();

        // Two new letters came out of the bag and the two old ones went into it.
        $hand = str_split($match->state['hands']['host']);
        $bag = str_split($match->state['bag']);
        sort($hand);
        sort($bag);

        $this->assertSame('AADMRRU', implode('', $hand));
        $this->assertSame('IRRRRRT', implode('', $bag));

        // With fewer than seven letters left in the bag, nothing can be changed.
        $this->deal($match, 'MADUITA', 'SEDBKLN', 'RRRRRR');
        $this->turn($match, $host, ['type' => 'swap', 'letters' => 'IT'])->assertStatus(422)->assertJsonPath('made', false);
    }

    public function test_four_turns_with_no_word_end_the_game_and_each_loses_what_they_hold(): void
    {
        [$match, $host, $guest] = $this->begun();
        $this->deal($match, 'MADUITA', 'SEDBKLN');

        $this->turn($match, $host, ['type' => 'place', 'tiles' => self::MADU])->assertOk();

        foreach ([$guest, $host, $guest] as $player) {
            $this->turn($match, $player, ['type' => 'pass'])->assertOk()->assertJsonPath('state.status', 'playing');
        }

        $end = $this->turn($match, $host, ['type' => 'pass'])->assertOk();
        $match->refresh();

        $hostHolds = WordsRules::worth($match->state['hands']['host'], 'ms');

        $end->assertJsonPath('state.status', 'finished')->assertJsonPath('state.ending', 'passes')
            ->assertJsonPath('state.scores.host', max(0, 10 - $hostHolds))->assertJsonPath('state.scores.guest', 0);

        // Once it is over both hands are shown, and nothing more can be played.
        $this->assertSame('SEDBKLN', $this->feed($match)->json('racks.guest'));
        $this->turn($match, $guest, ['type' => 'pass'])->assertStatus(422);
    }

    public function test_playing_the_last_letters_ends_the_game_and_takes_what_the_other_holds(): void
    {
        [$match, $host, $guest] = $this->begun();
        $this->deal($match, 'MADU', 'SEDBKLN', '');

        $held = WordsRules::worth('SEDBKLN', 'ms');

        $this->turn($match, $host, ['type' => 'place', 'tiles' => self::MADU])
            ->assertOk()->assertJsonPath('made', true)->assertJsonPath('state.status', 'finished')->assertJsonPath('state.ending', 'out')
            ->assertJsonPath('state.result', 'host')->assertJsonPath('state.scores.host', 10 + $held)->assertJsonPath('state.scores.guest', 0);

        $this->assertSame($host->id, $match->refresh()->winner()?->id);
    }

    public function test_giving_up_gives_the_game_to_the_other_player(): void
    {
        [$match, $host, $guest] = $this->begun();

        $this->asPlayer($this->player(['icon' => 6]));
        $this->postJson(route('games.words.open.resign', $match))->assertStatus(422);

        $this->asPlayer($guest);
        $this->postJson(route('games.words.open.resign', $match))->assertOk()
            ->assertJsonPath('made', true)->assertJsonPath('state.status', 'finished')->assertJsonPath('state.result', 'host')->assertJsonPath('state.ending', 'resign');

        // The page still opens, as the game that was played.
        $this->get(route('games.words.open.room', $match))->assertOk()->assertSee('id="words-match-root"', false);
    }

    public function test_a_clock_that_runs_out_loses_the_game_without_anybody_playing(): void
    {
        [$match, $host, $guest] = $this->begun(['minutes' => 5]);
        $this->deal($match, 'MADUITA', 'SEDBKLN');

        $this->wait(299000);
        $this->feed($match)->assertOk()->assertJsonPath('status', 'playing');

        $this->wait(2000);
        $this->feed($match)->assertOk()->assertJsonPath('status', 'finished')->assertJsonPath('ending', 'timeout')->assertJsonPath('result', 'guest')
            ->assertJsonPath('clocks.host', 0);
    }

    public function test_a_game_with_no_clock_waits_as_long_as_it_takes(): void
    {
        [$match, $host] = $this->begun(['minutes' => 0]);
        $this->deal($match, 'MADUITA', 'SEDBKLN');

        $this->wait(3 * 3600000);

        $this->feed($match)->assertOk()->assertJsonPath('status', 'playing');
        $this->turn($match, $host, ['type' => 'place', 'tiles' => self::MADU])->assertOk()->assertJsonPath('made', true);
    }

    public function test_a_friend_can_be_invited_to_a_game_only_they_then_see(): void
    {
        $host = $this->player(['display_name' => 'Host Player', 'icon' => 1]);
        $friend = $this->player(['display_name' => 'A Friend', 'icon' => 2]);
        $stranger = $this->player(['display_name' => 'A Stranger', 'icon' => 3]);

        GameFriendship::create(['requester_id' => $host->id, 'addressee_id' => $friend->id, 'accepted_at' => now()]);

        $this->asPlayer($host);
        $this->post(route('games.words.open.store'), $this->form(['access' => 'invited']));

        $match = WordMatch::sole();

        $this->post(route('games.words.open.invite', $match), ['player' => $stranger->id])->assertSessionHasErrors('invite');
        $this->post(route('games.words.open.invite', $match), ['player' => $friend->id])->assertSessionHasNoErrors();

        $this->asPlayer($friend);
        $this->get(route('games.words'))->assertOk()->assertSee('invited you');

        $this->asPlayer($stranger);
        $this->get(route('games.words'))->assertOk()->assertDontSee('Host Player');
    }
}
