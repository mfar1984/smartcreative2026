<?php

namespace Tests\Feature\Games;

use App\Models\ActivityLog;
use App\Models\GameChallenge;
use App\Models\GamePlayer;
use App\Models\GameRoundResult;
use App\Support\Games\GameSettings;
use App\Support\Games\PublicGames;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * What the public is shown: the feed the boards are drawn from, the challenge
 * page, the /games page, the link in the site's menu, and the big screen.
 *
 * Two things are tested harder than the rest, because a mistake in either is
 * not a bug but a leak or an outage. What is IN the feed: a display name and
 * nothing else about a person. And what the feed COSTS: no session, and one
 * build every few seconds however many screens ask.
 *
 * Every challenge here runs 10:00 to 13:00 in three rounds of an hour, pays
 * 25, 18, 15, 12, 10 and gives one point for taking part. Its join code is
 * BOOTH1 and its round prize is an RM50 voucher.
 */
class PublicDisplayTest extends GamesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->atNineInTheMorning();
    }

    /** @return array<int, GamePlayer> */
    private function players(string ...$names): array
    {
        return array_map(fn (string $name) => $this->player(['display_name' => $name]), $names);
    }

    private function feed(GameChallenge|string $challenge)
    {
        return $this->getJson(route('games.board', $challenge instanceof GameChallenge ? $challenge->slug : $challenge));
    }

    /** Ask the feed with nothing kept from the last ask. */
    private function freshFeed(GameChallenge $challenge)
    {
        Cache::flush();

        return $this->feed($challenge);
    }

    /**
     * Round 1 with three results in it, and the clock at twenty past ten.
     *
     * @return array{0: GameChallenge, 1: array<string, GamePlayer>}
     */
    private function playedRound(array $overrides = []): array
    {
        $challenge = $this->opened($overrides);
        [$aina, $badrul, $chong] = $this->players('Aina', 'Badrul', 'Chong');

        $this->recordRun($challenge, $aina, 1, 78165, '10:10:00');
        $this->recordRun($challenge, $aina, 1, 88000, '10:15:00');
        $this->recordRun($challenge, $badrul, 1, 80250, '10:11:00');
        $this->recordRun($challenge, $chong, 1, 83000, '10:12:00');

        $this->clockTo('10:20:00');

        return [$challenge, compact('aina', 'badrul', 'chong')];
    }

    /** A board's lines as [place, name]. */
    private function order(array $rows): array
    {
        return array_map(fn (array $row) => [$row['rank'], $row['name']], $rows);
    }

    /* ---------------------------------------------------------------------
     | The feed: where it answers
     * ------------------------------------------------------------------ */

    public function test_the_feed_is_a_404_while_the_switch_is_off(): void
    {
        $challenge = $this->opened();

        $this->switchGames(false);

        $this->feed($challenge)->assertNotFound();
    }

    public function test_the_feed_does_not_exist_for_a_draft_or_for_an_address_that_is_nothing(): void
    {
        $this->makeEverythingReady();
        $draft = $this->draft();

        $this->feed($draft)->assertNotFound();
        $this->feed('no-such-challenge')->assertNotFound();
    }

    public function test_the_feed_starts_no_session_and_may_be_kept_for_five_seconds(): void
    {
        [$challenge] = $this->playedRound();

        $response = $this->feed($challenge)->assertOk();

        // No cookie of any kind: not the session, not the CSRF token.
        $this->assertSame([], $response->headers->getCookies());

        $cacheControl = (string) $response->headers->get('Cache-Control');

        $this->assertStringContainsString('public', $cacheControl);
        $this->assertStringContainsString('max-age=5', $cacheControl);
        $this->assertStringNotContainsString('private', $cacheControl);
    }

    public function test_asking_the_feed_writes_nothing_to_the_sessions_table(): void
    {
        [$challenge] = $this->playedRound();

        // The route is outside the web group, so there is nothing that could
        // start a session. This is what keeps a hundred phones from writing a
        // hundred rows every ten seconds on the live site.
        $middleware = collect(app('router')->getRoutes()->getByName('games.board')->gatherMiddleware());

        $this->assertSame(['games.enabled'], $middleware->all());
    }

    /* ---------------------------------------------------------------------
     | The feed: what is in it
     * ------------------------------------------------------------------ */

    public function test_the_feed_carries_the_round_being_played_as_a_live_board_without_points(): void
    {
        [$challenge] = $this->playedRound();

        $answer = $this->feed($challenge)->assertOk()->json();

        $this->assertSame('open:live:1', $answer['key']);
        $this->assertSame('On now', $answer['headline']['kicker']);
        $this->assertSame('Round 1 of 3, until 11:00 am', $answer['headline']['title']);

        $this->assertSame(1, $answer['round']['sequence']);
        $this->assertSame('live', $answer['round']['state']);

        $game = $answer['round']['games'][0];

        $this->assertSame('Time', $game['result_label']);
        $this->assertSame(3, $game['total']);

        // Each player once, by their best run.
        $this->assertSame([
            ['rank' => 1, 'name' => 'Aina', 'result' => '1:18.165', 'points' => null],
            ['rank' => 2, 'name' => 'Badrul', 'result' => '1:20.250', 'points' => null],
            ['rank' => 3, 'name' => 'Chong', 'result' => '1:23.000', 'points' => null],
        ], $game['rows']);

        // Nothing is settled, so there are no totals and no winners yet.
        $this->assertSame([], $answer['cumulative']['rows']);
        $this->assertSame(0, $answer['cumulative']['settled']);
        $this->assertSame('Points appear here when the first round is over.', $answer['cumulative']['note']);
        $this->assertNull($answer['last_round']);
    }

    public function test_the_countdown_is_an_instant_on_the_servers_clock(): void
    {
        [$challenge] = $this->playedRound();

        $answer = $this->feed($challenge)->json();

        $this->assertSame($this->localTime('10:20:00')->getTimestamp() * 1000, $answer['server_now']);
        $this->assertSame($this->localTime('11:00:00')->getTimestamp() * 1000, $answer['countdown']['to']);
        $this->assertSame('left in round 1', $answer['countdown']['label']);
        $this->assertSame(GameSettings::boardPollSeconds(), $answer['poll_seconds']);
    }

    public function test_before_the_window_the_countdown_is_to_the_first_round(): void
    {
        $challenge = $this->opened();

        $answer = $this->feed($challenge)->assertOk()->json();

        $this->assertSame('open:before:0', $answer['key']);
        $this->assertSame('Starting soon', $answer['headline']['kicker']);
        $this->assertSame($this->localTime('10:00:00')->getTimestamp() * 1000, $answer['countdown']['to']);
        $this->assertSame('until round 1 starts', $answer['countdown']['label']);
        $this->assertNull($answer['round']);
    }

    public function test_nothing_in_the_feed_says_who_a_player_is_beyond_their_name(): void
    {
        [$challenge, $players] = $this->playedRound();

        $players['aina']->forceFill(['last_ip' => '203.0.113.77'])->save();
        DB::table('game_attempts')->update(['ip_address' => '203.0.113.77', 'user_agent' => 'TestPhone/9']);

        // Settled as well, so that every part of the answer has people in it.
        $this->clockTo('11:01:00');

        $response = $this->feed($challenge)->assertOk();
        $body = $response->getContent();

        $this->assertNotNull($response->json('last_round'));
        $this->assertNotSame([], $response->json('cumulative.rows'));

        $this->assertStringNotContainsString('@', $body);
        $this->assertStringNotContainsString('example.test', $body);
        $this->assertStringNotContainsString('203.0.113.77', $body);
        $this->assertStringNotContainsString('TestPhone', $body);

        // No key anywhere in it that could carry an id, an address or a device.
        $keys = [];

        $answer = $response->json();

        array_walk_recursive($answer, function ($value, $key) use (&$keys) {
            $keys[$key] = true;
        });

        foreach (['id', 'player_id', 'game_player_id', 'email', 'ip', 'ip_address', 'user_agent', 'token'] as $forbidden) {
            $this->assertArrayNotHasKey($forbidden, $keys);
        }

        // What a line is made of, and all it is made of. (A round's own lines
        // are checked whole in the test above.)
        $this->assertSame(['rank', 'name', 'points', 'won'], array_keys($response->json('cumulative.rows.0')));
        $this->assertSame(['place', 'label', 'name', 'result', 'points', 'prize'], array_keys($response->json('last_round.places.0')));
    }

    public function test_a_player_with_no_name_left_is_not_shown_by_their_number(): void
    {
        [$challenge, $players] = $this->playedRound();

        // As anonymising leaves them: results kept, name and address gone.
        $players['badrul']->forceFill(['display_name' => null, 'email' => null, 'anonymised_at' => now()])->save();

        $rows = $this->feed($challenge)->json('round.games.0.rows');

        $this->assertSame('Anonymous', $rows[1]['name']);
        $this->assertStringNotContainsString('Player ' . $players['badrul']->id, json_encode($rows));
    }

    public function test_a_hidden_player_is_left_off_and_everybody_else_keeps_their_real_place(): void
    {
        [$challenge, $players] = $this->playedRound();

        $players['aina']->forceFill(['is_hidden' => true])->save();

        // While the round is being played.
        $live = $this->feed($challenge)->json('round.games.0');

        $this->assertSame([[2, 'Badrul'], [3, 'Chong']], $this->order($live['rows']));
        $this->assertSame(2, $live['total']);

        // And once it is settled: she won it and has the points, and is in none
        // of the three places the public reads.
        $this->clockTo('11:01:00');

        $answer = $this->freshFeed($challenge)->json();

        $this->assertSame(26, GameRoundResult::where('game_player_id', $players['aina']->id)->value('points'));

        $this->assertSame([[2, 'Badrul'], [3, 'Chong']], $this->order($answer['cumulative']['rows']));
        $this->assertSame(19, $answer['cumulative']['rows'][0]['points']);

        // The round pays one place and she holds it, so no winner is named.
        $this->assertNull($answer['last_round']);
        $this->assertStringNotContainsString('Aina', json_encode($answer));
    }

    public function test_a_banned_player_is_left_off(): void
    {
        [$challenge, $players] = $this->playedRound();

        $players['badrul']->forceFill(['banned_at' => now(), 'banned_reason' => 'Cheating'])->save();

        $rows = $this->feed($challenge)->json('round.games.0.rows');

        // Banned players are not ranked at all, so the places close up.
        $this->assertSame([[1, 'Aina'], [2, 'Chong']], $this->order($rows));
    }

    /* ---------------------------------------------------------------------
     | The feed: rounds ending
     * ------------------------------------------------------------------ */

    public function test_the_feed_settles_a_round_that_is_due_and_shows_its_winner_as_provisional(): void
    {
        [$challenge] = $this->playedRound();

        // A screen left alone at the booth is the only thing looking.
        $this->clockTo('11:01:00');

        $answer = $this->feed($challenge)->assertOk()->json();

        $this->assertSame(3, GameRoundResult::count());
        $this->assertNotNull($challenge->rounds()->where('sequence', 1)->value('settled_at'));

        $this->assertSame('open:live:2', $answer['key']);
        $this->assertSame(2, $answer['round']['sequence']);
        $this->assertSame([], $answer['round']['games'][0]['rows']);

        $this->assertSame([
            'sequence' => 1,
            'title' => 'Round 1 winners',
            'provisional' => true,
            'note' => 'Provisional until the organisers have checked and confirmed them.',
            'places' => [
                ['place' => 1, 'label' => '1st', 'name' => 'Aina', 'result' => '1:18.165', 'points' => 26, 'prize' => 'RM50 voucher'],
            ],
        ], $answer['last_round']);

        $this->assertSame([
            ['rank' => 1, 'name' => 'Aina', 'points' => 26, 'won' => 1],
            ['rank' => 2, 'name' => 'Badrul', 'points' => 19, 'won' => 0],
            ['rank' => 3, 'name' => 'Chong', 'points' => 16, 'won' => 0],
        ], $answer['cumulative']['rows']);

        $this->assertSame(
            '1 of 3 rounds counted. Round 2 is being played and is not included yet.',
            $answer['cumulative']['note'],
        );
    }

    public function test_a_round_with_no_round_prizes_shows_its_top_three_without_a_prize(): void
    {
        [$challenge] = $this->playedRound(['prize_mode' => 'cumulative']);

        $this->clockTo('11:01:00');

        $last = $this->feed($challenge)->json('last_round');

        $this->assertSame('Round 1 top places', $last['title']);
        $this->assertSame(['1st', '2nd', '3rd'], array_column($last['places'], 'label'));
        $this->assertSame([null, null, null], array_column($last['places'], 'prize'));
    }

    public function test_winners_staff_have_confirmed_are_no_longer_provisional(): void
    {
        [$challenge] = $this->playedRound();

        $this->clockTo('11:01:00');
        $this->feed($challenge);

        app(\App\Support\Games\WinnerBook::class)->confirm(
            $challenge->rounds()->where('sequence', 1)->firstOrFail(),
            $this->admin,
            now(),
        );

        $last = $this->freshFeed($challenge)->json('last_round');

        $this->assertFalse($last['provisional']);
        $this->assertSame('Confirmed by the organisers.', $last['note']);
    }

    public function test_after_the_last_round_the_feed_closes_the_challenge_and_shows_the_final_boards(): void
    {
        [$challenge, $players] = $this->playedRound();

        $this->recordRun($challenge, $players['chong'], 3, 77000, '12:30:00');

        // Ten seconds after the window: the last round is over and inside its
        // grace, so it is on show and not yet settled.
        $this->clockTo('13:00:10');

        $answer = $this->feed($challenge)->json();

        $this->assertSame('open:after:0', $answer['key']);
        $this->assertSame('The last round has ended', $answer['headline']['title']);
        $this->assertNull($answer['countdown']);
        $this->assertSame(3, $answer['round']['sequence']);
        $this->assertSame('checking', $answer['round']['state']);

        // And once the grace is over, whoever asks next closes it.
        $this->clockTo('13:01:00');

        $answer = $this->feed($challenge)->json();

        $this->assertTrue($challenge->refresh()->isClosed());
        $this->assertTrue(ActivityLog::where('action', 'games.challenges.close')->exists());

        $this->assertSame('closed:none:0', $answer['key']);
        $this->assertSame('This challenge is over', $answer['headline']['title']);
        $this->assertSame('settled', $answer['round']['state']);
        $this->assertSame([[1, 'Chong']], $this->order($answer['round']['games'][0]['rows']));
        $this->assertSame(26, $answer['round']['games'][0]['rows'][0]['points']);

        $this->assertSame('Final standings, from 3 rounds.', $answer['cumulative']['note']);
        $this->assertSame([[1, 'Chong'], [2, 'Aina'], [3, 'Badrul']], $this->order($answer['cumulative']['rows']));
        $this->assertSame(42, $answer['cumulative']['rows'][0]['points']);
    }

    /* ---------------------------------------------------------------------
     | The feed: what it costs
     * ------------------------------------------------------------------ */

    public function test_the_boards_are_built_once_and_handed_out_for_five_seconds(): void
    {
        [$challenge, $players] = $this->playedRound();

        $first = $this->feed($challenge)->json();

        // A faster run arrives a second later.
        $this->recordRun($challenge, $players['chong'], 1, 70000, '10:20:00.500');
        $this->wait(1000);

        $second = $this->feed($challenge)->json();

        // The same boards, and a later time: the clock is never what is kept.
        $this->assertSame($first['round'], $second['round']);
        $this->assertSame($first['server_now'] + 1000, $second['server_now']);

        $this->wait(5000);

        $third = $this->feed($challenge)->json();

        $this->assertSame([1, 'Chong'], $this->order($third['round']['games'][0]['rows'])[0]);
    }

    public function test_an_answer_that_is_being_kept_costs_no_query_for_the_challenge(): void
    {
        [$challenge] = $this->playedRound();

        $this->feed($challenge)->assertOk();

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });

        $this->feed($challenge)->assertOk();

        // The settings (the master switch) and nothing about challenges,
        // rounds, runs or players. On the live site the cache read is one more.
        $about = array_filter($queries, fn (string $sql) => str_contains($sql, 'game_'));

        $this->assertSame([], array_values($about));
    }

    /* ---------------------------------------------------------------------
     | The challenge page
     * ------------------------------------------------------------------ */

    public function test_the_challenge_page_carries_the_boards_and_where_to_ask_again(): void
    {
        [$challenge] = $this->playedRound();

        $this->get(route('games.challenge', $challenge))
            ->assertOk()
            ->assertSee('data-url="' . route('games.board', $challenge->slug) . '"', false)
            ->assertSee('data-b="initial"', false)
            ->assertSee('"name":"Aina"', false)
            ->assertSee('"result":"1:18.165"', false)
            ->assertSee('Round 1 of 3, until 11:00 am')
            ->assertSee('left in round 1')
            // Forty minutes left, written into the page before any script runs.
            ->assertSee('40:00')
            ->assertSee('Join In')
            ->assertDontSee('example.test');
    }

    public function test_the_page_shows_a_run_at_once_and_does_not_wait_for_the_feed_to_catch_up(): void
    {
        [$challenge, $players] = $this->playedRound();

        $this->feed($challenge);

        $this->recordRun($challenge, $players['chong'], 1, 70000, '10:20:00.500');
        $this->wait(1000);

        // The feed is still handing out the board it built a second ago.
        $this->assertSame('Aina', $this->feed($challenge)->json('round.games.0.rows.0.name'));

        // The page builds its own.
        $this->get(route('games.challenge', $challenge))->assertSee('"result":"1:10.000"', false);
    }

    public function test_the_page_marks_the_line_of_whoever_is_looking_and_nobody_elses(): void
    {
        [$challenge, $players] = $this->playedRound();

        $this->get(route('games.challenge', $challenge))->assertDontSee('data-me=', false);

        $this->joined($challenge, $players['badrul']);

        $this->get(route('games.challenge', $challenge))->assertSee('data-me="Badrul"', false);
    }

    public function test_a_hidden_player_is_not_in_the_page_either(): void
    {
        [$challenge, $players] = $this->playedRound();

        $players['aina']->forceFill(['is_hidden' => true])->save();

        $this->get(route('games.challenge', $challenge))
            ->assertOk()
            ->assertSee('"name":"Badrul"', false)
            ->assertDontSee('Aina');
    }

    public function test_a_name_cannot_end_the_block_the_boards_are_written_in(): void
    {
        [$challenge] = $this->playedRound();

        // Not a name the form would accept. Written straight in, to prove the
        // page does not depend on the form having said no.
        GamePlayer::where('display_name', 'Chong')->update(['display_name' => '</script><b>x']);

        $this->get(route('games.challenge', $challenge))
            ->assertOk()
            ->assertDontSee('</script><b>x', false)
            // Written as JSON escapes instead (~ stands for the backslash).
            ->assertSee(str_replace('~', chr(92), '~u003C/script~u003E~u003Cb~u003Ex'), false);
    }

    /* ---------------------------------------------------------------------
     | /games
     * ------------------------------------------------------------------ */

    public function test_the_games_page_lists_what_is_open_and_not_what_is_being_prepared(): void
    {
        $open = $this->opened();
        $paused = $this->opened(['name' => 'Paused Rally', 'slug' => 'paused-rally']);
        $this->post(route('admin.games.challenges.pause', $paused))->assertSessionHasNoErrors();
        $this->draft(['name' => 'Next Month', 'slug' => 'next-month']);

        $this->clockTo('10:20:00');
        PublicGames::flush();

        $this->get(route('games'))
            ->assertOk()
            ->assertSee('Open now')
            ->assertSee('Rally Challenge')
            ->assertSee('href="' . route('games.challenge', $open) . '"', false)
            ->assertSee('Round 1 of 3, until 11:00 am')
            ->assertSee('Paused Rally')
            ->assertSee('Paused')
            ->assertDontSee('Next Month')
            ->assertDontSee('No challenge is running right now');
    }

    public function test_a_challenge_opened_ahead_of_its_window_is_listed_as_starting_soon(): void
    {
        $this->opened();

        $this->get(route('games'))
            ->assertOk()
            ->assertSee('Starting soon')
            ->assertSee('Round 1 starts on 12 Dec 2026, 10:00 am');
    }

    public function test_a_finished_challenge_is_listed_for_the_days_in_settings_and_then_is_not(): void
    {
        $challenge = $this->opened();

        $this->clockTo('13:01:00');
        PublicGames::flush();

        // Looking at the page is what closes it, and it is listed as finished
        // in the same breath.
        $this->get(route('games'))
            ->assertOk()
            ->assertSee('Recently finished')
            ->assertSee('Rally Challenge')
            ->assertSee('Final standings')
            ->assertDontSee('Open now');

        $this->assertTrue($challenge->refresh()->isClosed());

        // Twenty-nine days on, still there. Thirty-one, gone: the page says
        // nothing is running, and the challenge's own page still opens.
        $this->travelTo(CarbonImmutable::instance($challenge->closed_at)->addDays(29));
        PublicGames::flush();

        $this->get(route('games'))->assertSee('Recently finished');

        $this->travelTo(CarbonImmutable::instance($challenge->closed_at)->addDays(31));
        PublicGames::flush();

        $this->get(route('games'))
            ->assertDontSee('Recently finished')
            ->assertSee('No challenge is running right now');

        $this->get(route('games.challenge', $challenge))->assertOk()->assertSee('This challenge is over');
    }

    public function test_with_the_days_set_to_nothing_a_finished_challenge_is_never_listed(): void
    {
        $this->opened();

        GameSettings::put('closed_listing_days', '0');
        GameSettings::flush();

        $this->clockTo('13:01:00');
        PublicGames::flush();

        $this->get(route('games'))->assertOk()->assertSee('No challenge is running right now');
    }

    /* ---------------------------------------------------------------------
     | The link in the site's menu
     * ------------------------------------------------------------------ */

    /** Whether the public header offers Games. Read from /contact, a page with nothing of its own about games. */
    private function menuOffersGames(): bool
    {
        PublicGames::flush();

        return str_contains(
            $this->get(route('contact'))->assertOk()->getContent(),
            'href="' . route('games') . '"',
        );
    }

    public function test_the_menu_has_no_games_link_while_the_switch_is_off(): void
    {
        $this->opened();
        $this->clockTo('10:20:00');

        $this->assertTrue($this->menuOffersGames());

        $this->switchGames(false);

        $this->assertFalse($this->menuOffersGames());
    }

    public function test_the_menu_has_no_games_link_while_there_is_nothing_to_show(): void
    {
        $this->makeEverythingReady();

        $this->assertFalse($this->menuOffersGames());

        // A draft is not something to show.
        $this->draft();

        $this->assertFalse($this->menuOffersGames());
    }

    public function test_the_menu_offers_games_while_a_challenge_is_open_and_while_one_has_just_finished(): void
    {
        $challenge = $this->opened();

        $this->assertTrue($this->menuOffersGames());

        $this->clockTo('13:01:00');
        $this->get(route('games'));

        $this->assertTrue($challenge->refresh()->isClosed());
        $this->assertTrue($this->menuOffersGames());

        $this->travelTo(CarbonImmutable::instance($challenge->closed_at)->addDays(31));

        $this->assertFalse($this->menuOffersGames());
    }

    public function test_with_the_switch_off_the_menu_asks_nothing_about_challenges(): void
    {
        $this->opened();
        $this->switchGames(false);
        PublicGames::flush();

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });

        $this->get(route('contact'))->assertOk();

        $this->assertSame([], array_values(array_filter($queries, fn (string $sql) => str_contains($sql, 'game_'))));
    }

    /* ---------------------------------------------------------------------
     | The big screen
     * ------------------------------------------------------------------ */

    public function test_the_big_screen_is_the_boards_with_no_website_around_them(): void
    {
        [$challenge] = $this->playedRound();

        $this->get(route('games.screen', $challenge))
            ->assertOk()
            ->assertSee('Rally Challenge')
            ->assertSee('Scan to play')
            ->assertSee('data-url="' . route('games.board', $challenge->slug) . '"', false)
            ->assertSee('data-rows="10"', false)
            ->assertSee('"name":"Aina"', false)
            ->assertSee('40:00')
            // Neither the site's menu nor its footer.
            ->assertDontSee('mobile-menu-toggle', false)
            ->assertDontSee(route('contact'), false);
    }

    public function test_the_big_screen_does_not_exist_for_a_draft_or_while_the_switch_is_off(): void
    {
        $this->makeEverythingReady();
        $draft = $this->draft();

        $this->get(route('games.screen', $draft))->assertNotFound();

        $this->post(route('admin.games.challenges.open', $draft))->assertSessionHasNoErrors();
        $this->get(route('games.screen', $draft))->assertOk();

        $this->switchGames(false);
        $this->get(route('games.screen', $draft))->assertNotFound();
    }

    public function test_the_screens_qr_code_carries_the_join_code_only_when_opened_from_the_staff_link(): void
    {
        $challenge = $this->opened();
        $withCode = e(route('games.challenge', ['challenge' => $challenge, 'code' => 'BOOTH1']));

        // Somebody who guessed the address: the boards, and a QR code that
        // leads to the page, where the code is asked for.
        $this->get(route('games.screen', $challenge))
            ->assertOk()
            ->assertSee('data-qr="' . route('games.challenge', $challenge) . '"', false)
            ->assertSee('Ask at the booth for the join code.')
            ->assertDontSee('BOOTH1');

        // The link on the staff side.
        $this->get($challenge->screenUrl())
            ->assertOk()
            ->assertSee('data-qr="' . $withCode . '"', false)
            ->assertDontSee('Ask at the booth for the join code.');

        // A signature for one challenge does not open another's code.
        $other = $this->opened(['name' => 'Other', 'slug' => 'other', 'join_code' => 'SECRET9']);
        $signature = parse_url($challenge->screenUrl(), PHP_URL_QUERY);

        $this->get(route('games.screen', $other) . '?' . $signature)
            ->assertOk()
            ->assertDontSee('SECRET9');
    }

    public function test_a_challenge_with_no_join_code_has_a_plain_qr_code_on_any_screen(): void
    {
        $challenge = $this->opened(['join_code' => '']);

        $this->get(route('games.screen', $challenge))
            ->assertOk()
            ->assertSee('data-qr="' . route('games.challenge', $challenge) . '"', false)
            ->assertDontSee('Ask at the booth for the join code.');
    }

    public function test_the_staff_page_shows_the_same_qr_code_and_the_signed_link_to_the_screen(): void
    {
        $challenge = $this->opened();

        $this->get(route('admin.games.challenges.show', $challenge))
            ->assertOk()
            ->assertSee('Booth And Big Screen')
            ->assertSee('data-qr="' . e(route('games.challenge', ['challenge' => $challenge, 'code' => 'BOOTH1'])) . '"', false)
            ->assertSee('href="' . e($challenge->screenUrl()) . '"', false)
            ->assertSee('Open The Big Screen');

        $this->assertStringContainsString('signature=', $challenge->screenUrl());
    }
}
