<?php

namespace Tests\Feature\Games;

use App\Models\Game;
use App\Models\GameAttempt;
use App\Models\GameChallenge;
use App\Models\GamePlayer;
use App\Support\Games\AttemptGate;
use App\Support\Games\AttemptLedger;
use App\Support\Games\AttemptRefused;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Starting a run: who may, how many times, and what they are handed.
 *
 * The one rule everything here circles: an attempt is spent when a run STARTS.
 * Every test that counts runs is checking that nothing a player does afterwards
 * (finishing, quitting, vanishing) gives one back, and that nothing they send
 * can add one.
 *
 * The challenge is the test case's usual one: 10:00 to 13:00 on the office
 * clock, hour-long rounds, three runs a round, entries closing three minutes
 * before each round ends.
 */
class AttemptStartTest extends GamesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->atNineInTheMorning();
    }

    /** An open challenge with the clock five minutes into its first round, and a player in it. */
    private function playing(): GameChallenge
    {
        $challenge = $this->opened();

        $this->clockTo('10:05:00');
        $this->joined($challenge);

        return $challenge;
    }

    /** Use up runs: start one and give it up, so the next can start. */
    private function spend(GameChallenge $challenge, int $runs): void
    {
        for ($i = 0; $i < $runs; $i++) {
            $this->abandonRun($this->startedRun($challenge))->assertOk();
        }
    }

    private function configOf($response): array
    {
        $this->assertSame(1, preg_match(
            '~<script type="application/json" id="game-config">(.*?)</script>~s',
            $response->getContent(),
            $found,
        ), 'The page carries no settings block.');

        return json_decode($found[1], true, flags: JSON_THROW_ON_ERROR);
    }

    /* ---------------------------------------------------------------------
     | What a run is
     * ------------------------------------------------------------------ */

    public function test_starting_hands_out_a_run_and_everything_needed_to_drive_it(): void
    {
        $challenge = $this->playing();
        $player = $this->signedInPlayer();

        $response = $this->startRun($challenge)->assertCreated();

        $response->assertJson([
            'started' => true,
            'attempt' => ['number' => 1, 'allowed' => 3, 'left' => 2],
            'round' => ['number' => 1, 'of' => 3],
            'setup' => ['stage' => 's01', 'time' => 'day', 'weather' => 'clear'],
            'limit_value' => 160000,
            'game' => ['weather' => 'clear', 'limit_ms' => 160000, 'stage' => ['id' => 's01', 'length_m' => 2250]],
            'best' => null,
        ]);

        // The whole stage goes out, not the name of one to look up.
        $this->assertCount(451, $response->json('game.stage.centreline'));
        $this->assertSame((int) now()->format('Uv'), $response->json('server_now'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $attempt = GameAttempt::sole();

        $this->assertSame(GameAttempt::STATUS_RUNNING, $attempt->status);
        $this->assertSame(1, $attempt->sequence);
        $this->assertTrue($attempt->player->is($player));
        $this->assertSame($challenge->id, $attempt->game_challenge_id);
        $this->assertSame(1, $attempt->round->sequence);
        $this->assertNull($attempt->result_value);
        $this->assertNull($attempt->verdict);
        $this->assertSame('127.0.0.1', $attempt->ip_address);
    }

    public function test_the_token_is_never_stored_only_its_hash(): void
    {
        $challenge = $this->playing();

        $token = $this->startedRun($challenge);

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{64}$/', $token);

        $row = (array) DB::table('game_attempts')->first();

        $this->assertSame(hash('sha256', $token), $row['token_hash']);
        $this->assertNotContains($token, $row);
    }

    public function test_a_run_is_timed_to_the_millisecond_and_given_its_limit_plus_time_to_load(): void
    {
        $challenge = $this->opened();

        $this->travelTo($this->localTime('10:05:00')->addMilliseconds(437));
        $this->withSession(['last_activity_at' => now()->timestamp]);
        $this->joined($challenge);

        $response = $this->startRun($challenge)->assertCreated();
        $attempt = GameAttempt::sole();

        $this->assertSame('437', $attempt->started_at->format('v'));
        $this->assertSame(
            (int) $attempt->started_at->format('Uv') + 160000 + AttemptGate::LOAD_ALLOWANCE_SECONDS * 1000,
            (int) $attempt->deadline_at->format('Uv'),
        );
        $this->assertSame((int) $attempt->deadline_at->format('Uv'), $response->json('attempt.deadline_at'));
    }

    public function test_a_run_started_in_the_last_second_of_entries_still_ends_inside_its_round(): void
    {
        $challenge = $this->opened();

        $this->clockTo('10:56:59');
        $this->joined($challenge);
        $this->startRun($challenge)->assertCreated();

        $attempt = GameAttempt::sole();

        $this->assertTrue($attempt->deadline_at->lessThanOrEqualTo($attempt->round->ends_at));
    }

    /* ---------------------------------------------------------------------
     | The limit
     * ------------------------------------------------------------------ */

    public function test_the_fourth_run_in_a_round_is_refused_and_told_when_the_next_round_begins(): void
    {
        $challenge = $this->playing();

        $this->spend($challenge, 3);

        $response = $this->startRun($challenge)->assertStatus(409);

        $response->assertJson(['started' => false, 'refusal' => ['reason' => AttemptRefused::NONE_LEFT]]);
        $this->assertStringContainsString('all 3 of your runs', $response->json('refusal.message'));
        $this->assertStringContainsString('11:00 am', $response->json('refusal.message'));
        $this->assertSame((int) $this->localTime('11:00:00')->format('Uv'), $response->json('refusal.retry_at'));

        $this->assertSame(3, GameAttempt::count());
    }

    public function test_a_run_counts_however_it_ends(): void
    {
        $challenge = $this->playing();

        // One given up.
        $this->abandonRun($this->startedRun($challenge))->assertOk();

        // One never heard from again: it runs out, and the next start closes it.
        $this->startedRun($challenge);
        $this->wait(181_000);

        // One finished, and rejected.
        $token = $this->startedRun($challenge);
        $this->finishRun($token, ['result' => 60000])->assertOk()->assertJson(['counted' => false]);

        $this->assertEqualsCanonicalizing(
            [GameAttempt::STATUS_ABANDONED, GameAttempt::STATUS_EXPIRED, GameAttempt::STATUS_FINISHED],
            GameAttempt::pluck('status')->all(),
        );

        $this->startRun($challenge)->assertStatus(409)->assertJsonPath('refusal.reason', AttemptRefused::NONE_LEFT);
    }

    public function test_a_new_round_brings_a_fresh_set_of_runs(): void
    {
        $challenge = $this->playing();

        $this->spend($challenge, 3);
        $this->startRun($challenge)->assertStatus(409);

        $this->clockTo('11:00:01');

        $this->startRun($challenge)
            ->assertCreated()
            ->assertJson(['attempt' => ['number' => 1, 'left' => 2], 'round' => ['number' => 2]]);
    }

    public function test_in_the_last_round_there_is_no_next_round_to_wait_for(): void
    {
        $challenge = $this->opened();

        $this->clockTo('12:05:00');
        $this->joined($challenge);
        $this->spend($challenge, 3);

        $response = $this->startRun($challenge)->assertStatus(409);

        $this->assertStringContainsString('This was the last round.', $response->json('refusal.message'));
        $this->assertNull($response->json('refusal.retry_at'));
    }

    public function test_each_player_has_their_own_runs(): void
    {
        $challenge = $this->playing();

        $this->spend($challenge, 3);

        $this->joined($challenge, $this->player());

        $this->startRun($challenge)->assertCreated()->assertJsonPath('attempt.number', 1);
    }

    public function test_nothing_the_browser_sends_adds_a_run(): void
    {
        $challenge = $this->playing();

        $this->spend($challenge, 3);

        $this->startRun($challenge, [
            'attempts_per_round' => 99,
            'sequence' => 1,
            'game_round_id' => $challenge->rounds()->where('sequence', 2)->value('id'),
            'left' => 5,
        ])->assertStatus(409)->assertJsonPath('refusal.reason', AttemptRefused::NONE_LEFT);

        $this->assertSame(3, GameAttempt::count());
    }

    /* ---------------------------------------------------------------------
     | One at a time
     * ------------------------------------------------------------------ */

    public function test_a_second_run_cannot_start_while_one_is_in_progress(): void
    {
        $challenge = $this->playing();

        $this->startedRun($challenge);
        $deadline = GameAttempt::sole()->deadline_at;

        $response = $this->startRun($challenge)->assertStatus(409);

        $response->assertJsonPath('refusal.reason', AttemptRefused::IN_PROGRESS);
        $this->assertSame((int) $deadline->format('Uv'), $response->json('refusal.retry_at'));
        $this->assertSame(1, GameAttempt::count());
    }

    public function test_a_run_that_has_run_out_is_closed_off_and_no_longer_blocks(): void
    {
        $challenge = $this->playing();

        $this->startedRun($challenge);

        // To the deadline exactly: still in progress.
        $this->wait(180_000);
        $this->startRun($challenge)->assertStatus(409)->assertJsonPath('refusal.reason', AttemptRefused::IN_PROGRESS);

        $this->wait(1);
        $this->startRun($challenge)->assertCreated()->assertJsonPath('attempt.number', 2);

        $this->assertSame(
            [GameAttempt::STATUS_EXPIRED, GameAttempt::STATUS_RUNNING],
            GameAttempt::orderBy('id')->pluck('status')->all(),
        );
    }

    public function test_a_run_that_ran_out_stays_closed_even_when_the_next_start_is_refused(): void
    {
        $challenge = $this->opened();

        $this->clockTo('10:53:00');
        $this->joined($challenge);
        $this->spend($challenge, 2);
        $this->startedRun($challenge);

        // Past its deadline, and with no runs left: refused, but tidied.
        $this->wait(181_000);
        $this->startRun($challenge)->assertStatus(409)->assertJsonPath('refusal.reason', AttemptRefused::NONE_LEFT);

        $this->assertSame(GameAttempt::STATUS_EXPIRED, GameAttempt::orderByDesc('id')->first()->status);
    }

    public function test_two_starts_at_the_same_instant_cannot_both_be_written(): void
    {
        $challenge = $this->playing();
        $player = $this->signedInPlayer();
        $round = $challenge->rounds()->where('sequence', 1)->firstOrFail();

        /*
         | What the lock normally prevents, forced: at the moment this start
         | writes run number 1, another has just written run number 1. The
         | unique index refuses the second writer, and the player gets a
         | refusal rather than an error page.
         */
        $raced = false;

        GameAttempt::creating(function (GameAttempt $attempt) use (&$raced, $challenge, $player, $round) {
            if ($raced) {
                return;
            }

            $raced = true;

            DB::table('game_attempts')->insert([
                'game_challenge_id' => $challenge->id,
                'game_round_id' => $round->id,
                'game_id' => $this->rally()->id,
                'game_player_id' => $player->id,
                'sequence' => $attempt->sequence,
                'token_hash' => hash('sha256', 'the other tab'),
                'status' => GameAttempt::STATUS_RUNNING,
                'started_at' => now(),
                'deadline_at' => now()->addMinutes(3),
            ]);
        });

        $this->startRun($challenge)
            ->assertStatus(409)
            ->assertJsonPath('refusal.reason', AttemptRefused::BUSY);

        $this->assertTrue($raced);
    }

    /* ---------------------------------------------------------------------
     | When nobody may start
     * ------------------------------------------------------------------ */

    public function test_a_paused_challenge_hands_out_no_runs(): void
    {
        $challenge = $this->playing();

        $challenge->update(['status' => GameChallenge::STATUS_PAUSED]);

        $this->startRun($challenge)->assertStatus(409)->assertJsonPath('refusal.reason', AttemptRefused::PAUSED);
        $this->assertSame(0, GameAttempt::count());

        $challenge->update(['status' => GameChallenge::STATUS_OPEN]);

        $this->startRun($challenge)->assertCreated();
    }

    public function test_paused_is_said_before_out_of_runs(): void
    {
        // The order of the checks is the order of what a player most needs to
        // hear: the thing that is true for everybody at the booth comes first.
        $challenge = $this->playing();

        $this->spend($challenge, 3);
        $challenge->update(['status' => GameChallenge::STATUS_PAUSED]);

        $this->startRun($challenge)->assertStatus(409)->assertJsonPath('refusal.reason', AttemptRefused::PAUSED);
    }

    public function test_no_run_starts_once_entries_for_the_round_have_closed(): void
    {
        $challenge = $this->opened();

        $this->clockTo('10:56:59');
        $this->joined($challenge);
        $this->abandonRun($this->startedRun($challenge));

        $this->clockTo('10:57:00');

        $response = $this->startRun($challenge)->assertStatus(409);

        $response->assertJsonPath('refusal.reason', AttemptRefused::ENTRIES_CLOSED);
        $this->assertStringContainsString('11:00 am', $response->json('refusal.message'));
    }

    public function test_no_run_starts_before_the_window_or_after_it(): void
    {
        $challenge = $this->opened();
        $this->joined($challenge);

        $this->clockTo('09:59:59');
        $before = $this->startRun($challenge)->assertStatus(409);
        $before->assertJsonPath('refusal.reason', AttemptRefused::NOT_STARTED);
        $this->assertStringContainsString('10:00 am', $before->json('refusal.message'));

        $this->clockTo('13:00:00');
        $this->startRun($challenge)->assertStatus(409)->assertJsonPath('refusal.reason', AttemptRefused::OVER);

        $this->assertSame(0, GameAttempt::count());
    }

    public function test_a_closed_challenge_hands_out_no_runs(): void
    {
        $challenge = $this->playing();

        $challenge->update(['status' => GameChallenge::STATUS_CLOSED, 'closed_at' => now()]);

        $this->startRun($challenge)->assertStatus(409)->assertJsonPath('refusal.reason', AttemptRefused::CLOSED);
    }

    public function test_a_draft_and_a_switched_off_module_do_not_exist(): void
    {
        $this->makeEverythingReady();
        $draft = $this->draft(['name' => 'Not Ready Yet', 'slug' => 'not-ready-yet']);

        $challenge = $this->playing();
        $this->joined($draft, $this->signedInPlayer());

        $this->startRun($draft)->assertNotFound();
        $this->get(route('games.play', [$draft, $this->rally()]))->assertNotFound();

        $this->switchGames(false);

        $this->startRun($challenge)->assertNotFound();
        $this->get(route('games.play', [$challenge, $this->rally()]))->assertNotFound();
        $this->assertSame(0, GameAttempt::count());
    }

    public function test_somebody_who_has_not_joined_is_told_to_join(): void
    {
        $challenge = $this->opened();

        $this->clockTo('10:05:00');
        $this->asPlayer();

        $this->startRun($challenge)->assertStatus(409)->assertJsonPath('refusal.reason', AttemptRefused::NOT_JOINED);
        $this->assertSame(0, GameAttempt::count());
    }

    public function test_a_banned_player_is_refused_and_signed_out(): void
    {
        $challenge = $this->playing();
        $player = $this->signedInPlayer();

        $player->forceFill(['banned_at' => now(), 'banned_reason' => 'Two phones.'])->save();

        $this->startRun($challenge)->assertForbidden()->assertJsonPath('refusal.reason', AttemptRefused::BANNED);

        $this->assertNull($this->signedInPlayer());
        $this->assertSame(0, GameAttempt::count());
    }

    public function test_the_gate_itself_refuses_a_banned_player(): void
    {
        // Past the middleware, as a ban made in the same instant would be.
        $challenge = $this->playing();
        $player = $this->signedInPlayer();

        $player->forceFill(['banned_at' => now()])->save();

        try {
            app(AttemptGate::class)->start($player, $challenge, $this->rally(), Request::create('/'));
            $this->fail('A banned player was handed a run.');
        } catch (AttemptRefused $refused) {
            $this->assertSame(AttemptRefused::BANNED, $refused->reason);
        }

        $this->assertSame(0, GameAttempt::count());
    }

    public function test_a_guest_is_answered_in_json_and_not_sent_to_a_form(): void
    {
        $challenge = $this->opened();

        $this->clockTo('10:05:00');
        $this->app['auth']->forgetGuards();

        $this->startRun($challenge)
            ->assertUnauthorized()
            ->assertJson(['started' => false, 'refusal' => ['reason' => 'signed_out']]);
    }

    public function test_a_game_that_is_not_on_the_challenge_cannot_be_played_there(): void
    {
        $challenge = $this->playing();

        $other = Game::create(['slug' => 'other', 'name' => 'Another Game', 'result_kind' => Game::TIME_ASC, 'is_active' => true]);

        $this->postJson(route('games.attempts.start', [$challenge, $other]))->assertNotFound();
        $this->get(route('games.play', [$challenge, $other]))->assertNotFound();
    }

    public function test_a_game_taken_out_of_the_catalogue_stops_handing_out_runs(): void
    {
        $challenge = $this->playing();

        $this->rally()->update(['is_active' => false]);

        $this->startRun($challenge)->assertStatus(409)->assertJsonPath('refusal.reason', AttemptRefused::NOT_PLAYED);
    }

    /* ---------------------------------------------------------------------
     | The page the game runs on
     * ------------------------------------------------------------------ */

    public function test_opening_the_game_spends_nothing_and_tells_it_where_things_stand(): void
    {
        $challenge = $this->playing();

        $response = $this->get(route('games.play', [$challenge, $this->rally()]))->assertOk();
        $config = $this->configOf($response);

        $this->assertSame(0, GameAttempt::count());

        $this->assertSame('challenge', $config['mode']);
        $this->assertSame(route('games.attempts.start', [$challenge, $this->rally()]), $config['urls']['start']);
        $this->assertStringContainsString('/games/attempts/__TOKEN__/finish', $config['urls']['finish']);
        $this->assertStringContainsString('/games/attempts/__TOKEN__/abandon', $config['urls']['abandon']);
        $this->assertSame(route('games.challenge', $challenge), $config['urls']['exit']);
        $this->assertSame(['allowed' => 3, 'left' => 3], $config['attempts']);
        $this->assertSame(1, $config['round']['number']);
        $this->assertNull($config['refusal']);
        $this->assertNull($config['best']);
        $this->assertSame('s01', $config['game']['stage']['id']);
        $this->assertSame(160000, $config['game']['limit_ms']);
        $this->assertSame((int) now()->format('Uv'), $config['server_now']);

        $response->assertSee('id="rally-root"', false);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_the_page_and_the_run_it_then_starts_name_the_same_setup(): void
    {
        $challenge = $this->playing();

        $config = $this->configOf($this->get(route('games.play', [$challenge, $this->rally()])));
        $started = $this->startRun($challenge)->assertCreated();

        $this->assertSame($config['setup_key'], $started->json('setup_key'));

        // An hour on it is another round, and the page can tell.
        $this->abandonRun($started->json('token'));
        $this->clockTo('11:05:00');

        $this->assertNotSame($config['setup_key'], $this->startRun($challenge)->assertCreated()->json('setup_key'));
    }

    public function test_the_page_says_why_when_no_run_can_be_started(): void
    {
        $challenge = $this->playing();

        $this->spend($challenge, 3);

        $config = $this->configOf($this->get(route('games.play', [$challenge, $this->rally()]))->assertOk());

        $this->assertSame(0, $config['attempts']['left']);
        $this->assertSame(AttemptRefused::NONE_LEFT, $config['refusal']['reason']);
        $this->assertSame((int) $this->localTime('11:00:00')->format('Uv'), $config['refusal']['retry_at']);
    }

    public function test_a_name_cannot_break_out_of_the_settings_block(): void
    {
        $challenge = $this->playing();

        $challenge->update(['name' => 'Rally </script><script>alert(1)</script>']);

        $response = $this->get(route('games.play', [$challenge, $this->rally()]))->assertOk();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $response->getContent());
        $this->assertSame('Rally </script><script>alert(1)</script>', $this->configOf($response)['challenge']);
    }

    public function test_the_game_page_sends_people_back_when_they_cannot_be_on_it(): void
    {
        $challenge = $this->opened();
        $page = route('games.play', [$challenge, $this->rally()]);

        // Not signed in.
        $this->app['auth']->forgetGuards();
        $this->clockTo('10:05:00');
        $this->get($page)->assertRedirect(route('games.join'));

        // Signed in, not joined.
        $this->asPlayer();
        $this->get($page)
            ->assertRedirect(route('games.challenge', $challenge))
            ->assertSessionHasErrors('accept');

        // Joined, but there is no round on.
        $this->joined($challenge, $this->signedInPlayer());
        $this->clockTo('09:30:00');
        $this->get($page)
            ->assertRedirect(route('games.challenge', $challenge))
            ->assertSessionHasErrors('play');
    }

    /* ---------------------------------------------------------------------
     | The challenge page
     * ------------------------------------------------------------------ */

    public function test_a_player_who_has_joined_is_offered_the_game_and_told_what_they_have_left(): void
    {
        $challenge = $this->playing();

        $this->spend($challenge, 1);

        $this->get(route('games.challenge', $challenge))
            ->assertOk()
            ->assertSee(route('games.play', [$challenge, $this->rally()]), false)
            ->assertSee('2 of 3')
            ->assertSee('runs left in this round');
    }

    public function test_the_challenge_page_gives_the_reason_instead_of_the_button(): void
    {
        $challenge = $this->playing();

        $this->spend($challenge, 3);

        $this->get(route('games.challenge', $challenge))
            ->assertOk()
            ->assertDontSee(route('games.play', [$challenge, $this->rally()]), false)
            ->assertSee('You have used all 3 of your runs in this round.');
    }

    public function test_somebody_who_has_not_joined_is_not_offered_the_game(): void
    {
        $challenge = $this->opened();

        $this->clockTo('10:05:00');
        $this->asPlayer();

        $this->get(route('games.challenge', $challenge))
            ->assertOk()
            ->assertDontSee(route('games.play', [$challenge, $this->rally()]), false);
    }

    /* ---------------------------------------------------------------------
     | What the record of runs tells the staff screens
     * ------------------------------------------------------------------ */

    public function test_the_ledger_knows_a_challenge_has_been_played_and_by_how_many(): void
    {
        $challenge = $this->playing();
        $ledger = app(AttemptLedger::class);

        $this->assertFalse($ledger->existFor($challenge));
        $this->assertSame([], $ledger->playersByRound($challenge));

        // One player twice, another once: two players, not three.
        $this->spend($challenge, 2);
        $this->joined($challenge, $this->player());
        $this->spend($challenge, 1);

        $first = $challenge->rounds()->where('sequence', 1)->value('id');

        $this->assertTrue($ledger->existFor($challenge));
        $this->assertTrue($challenge->hasAttempts());
        $this->assertSame([$first => 2], $ledger->playersByRound($challenge));
    }

    public function test_once_a_run_has_started_the_rules_of_the_challenge_are_fixed(): void
    {
        $challenge = $this->playing();

        $this->spend($challenge, 1);

        $this->actingAs($this->admin);
        $this->withSession(['last_activity_at' => now()->timestamp]);

        $this->get(route('admin.games.challenges.show', $challenge))
            ->assertOk()
            ->assertSee('Runs have been recorded.');
    }

    public function test_a_players_runs_are_listed_for_staff_with_the_reason_a_result_did_not_count(): void
    {
        $challenge = $this->playing();
        $player = $this->signedInPlayer();

        $token = $this->startedRun($challenge);
        $this->wait(70_000);
        $this->finishRun($token, ['result' => 30000])->assertOk();

        $this->actingAs($this->admin);
        $this->withSession(['last_activity_at' => now()->timestamp]);

        $this->get(route('admin.games.players.show', $player))
            ->assertOk()
            ->assertSee('0:30.000')
            ->assertSee('Rejected')
            ->assertSee('Quicker than the stage can be driven flat out');
    }

    public function test_anonymising_a_player_keeps_their_runs_and_forgets_where_they_were_started(): void
    {
        $challenge = $this->playing();
        $player = $this->signedInPlayer();

        $this->spend($challenge, 1);
        $this->assertNotNull(GameAttempt::sole()->ip_address);

        $this->actingAs($this->admin);
        $this->withSession(['last_activity_at' => now()->timestamp]);

        $this->post(route('admin.games.players.anonymise', $player), ['confirm' => 'ANONYMISE'])
            ->assertSessionHasNoErrors();

        $attempt = GameAttempt::sole();

        $this->assertNull($attempt->ip_address);
        $this->assertNull($attempt->user_agent);
        $this->assertSame($player->id, $attempt->game_player_id);
        $this->assertTrue(GamePlayer::findOrFail($player->id)->isAnonymised());
    }
}
