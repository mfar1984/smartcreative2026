<?php

namespace Tests\Feature\Games;

use App\Games\Rally\TraceValidator;
use App\Models\GameAttempt;
use App\Models\GameAttemptTrace;
use App\Models\GameChallenge;
use App\Support\Games\ResultIntake;
use Illuminate\Support\Facades\Route;

/**
 * The end of a run: taking a result, and deciding whether to believe it.
 *
 * Two things are being protected here, and they pull in opposite directions.
 * A leaderboard that decides prizes must not take a time nobody drove; and a
 * person who did drive one must not lose it to a session that expired or a
 * connection that dropped at the line. So: no session, the token is the proof,
 * a token works once, and the server's own clock fences the claim in from both
 * sides.
 *
 * The recordings sent are real ones, driven by the game's own model
 * (tests/Fixtures/rally). The clean run takes 78.165 seconds.
 */
class AttemptFinishTest extends GamesTestCase
{
    private const CLEAN = 78165;

    private const RESET = 83215;

    protected function setUp(): void
    {
        parent::setUp();

        $this->atNineInTheMorning();
    }

    private function playing(): GameChallenge
    {
        $challenge = $this->opened();

        $this->clockTo('10:05:00');
        $this->joined($challenge);

        return $challenge;
    }

    /** The reasons a result did not count are never in what the player is sent. */
    private function assertSaysNothingOfWhy($response): void
    {
        $body = $response->getContent();

        foreach (['verdict', 'reason', 'floor', 'clock', 'trace_', 'late', 'malformed', 'rejected'] as $word) {
            $this->assertStringNotContainsString($word, $body, "The answer to the player mentions \"$word\".");
        }
    }

    /* ---------------------------------------------------------------------
     | A run that was driven
     * ------------------------------------------------------------------ */

    public function test_a_driven_run_is_accepted_and_the_player_is_told_where_they_stand(): void
    {
        $challenge = $this->playing();

        $response = $this->driveRun($challenge)->assertOk();

        $response->assertJson([
            'recorded' => true,
            'status' => 'finished',
            'counted' => true,
            'result' => self::CLEAN,
            'result_text' => '1:18.165',
            'place' => 1,
            'is_best' => true,
            'best' => self::CLEAN,
            'attempts_left' => 2,
            'entries_open' => true,
        ]);
        $this->assertSame((int) now()->format('Uv'), $response->json('server_now'));

        $attempt = GameAttempt::sole();

        $this->assertSame(GameAttempt::STATUS_FINISHED, $attempt->status);
        $this->assertSame(GameAttempt::VERDICT_ACCEPTED, $attempt->verdict);
        $this->assertNull($attempt->verdict_reasons);
        $this->assertSame(self::CLEAN, $attempt->result_value);
        $this->assertSame(self::CLEAN + 4000, $attempt->server_elapsed_ms);
        $this->assertCount(5, $attempt->splits);
        $this->assertSame(self::CLEAN, $attempt->splits[4]);
        $this->assertTrue($attempt->finished_at->equalTo(now()));
        $this->assertTrue($attempt->counts());
    }

    public function test_the_official_time_is_the_one_reported_not_the_servers_measurement(): void
    {
        // A slow phone spends longer loading. Its driver's time is not made
        // slower for it.
        $challenge = $this->playing();

        $token = $this->startedRun($challenge);
        $this->wait(self::CLEAN + 15_000);

        $this->finishRun($token, $this->recordedRun())->assertOk()->assertJsonPath('result', self::CLEAN);

        $attempt = GameAttempt::sole();

        $this->assertSame(self::CLEAN, $attempt->result_value);
        $this->assertSame(self::CLEAN + 15_000, $attempt->server_elapsed_ms);
    }

    public function test_the_recording_of_a_finished_run_is_kept(): void
    {
        $challenge = $this->playing();

        $this->driveRun($challenge)->assertOk();

        $trace = GameAttemptTrace::sole();

        $this->assertSame(GameAttempt::sole()->id, $trace->game_attempt_id);
        $this->assertSame(1, $trace->trace['v']);
        $this->assertCount(783, $trace->trace['samples']);
        $this->assertSame(self::CLEAN, $trace->trace['total']);
        $this->assertNotNull($trace->created_at);
    }

    public function test_a_run_that_left_the_road_and_was_put_back_is_accepted(): void
    {
        $challenge = $this->playing();

        $this->driveRun($challenge, 'reset')->assertOk()->assertJson(['counted' => true, 'result' => self::RESET]);
    }

    /* ---------------------------------------------------------------------
     | No session, and once only
     * ------------------------------------------------------------------ */

    public function test_a_result_is_taken_on_the_token_alone(): void
    {
        $challenge = $this->playing();

        $token = $this->startedRun($challenge);
        $this->wait(self::CLEAN + 4000);

        // The session is gone and nobody is signed in: an hour-old tab, a
        // browser that dropped its cookies, a sign-out on another screen.
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        $response = $this->finishRun($token, $this->recordedRun())->assertOk()->assertJson(['counted' => true]);

        $this->assertSame([], $response->headers->getCookies(), 'Taking a result started a session.');
    }

    public function test_the_result_routes_run_without_a_session_or_a_csrf_check(): void
    {
        foreach (['games.attempts.finish', 'games.attempts.abandon'] as $name) {
            $middleware = Route::getRoutes()->getByName($name)->gatherMiddleware();

            $this->assertNotContains('web', $middleware, "$name is behind the web group.");
            $this->assertContains('games.enabled', $middleware, "$name ignores the master switch.");
            $this->assertContains('throttle:games-result', $middleware);
        }
    }

    public function test_a_token_is_good_for_one_result(): void
    {
        $challenge = $this->playing();

        $token = $this->startedRun($challenge);
        $run = $this->recordedRun();

        $this->wait(self::CLEAN + 4000);
        $this->finishRun($token, $run)->assertOk()->assertJson(['counted' => true]);

        // The same token again, this time claiming a better time.
        $better = ['result' => 50000] + $run;

        $this->finishRun($token, $better)->assertStatus(409)->assertJson(['recorded' => false]);

        $attempt = GameAttempt::sole();

        $this->assertSame(self::CLEAN, $attempt->result_value);
        $this->assertSame(1, GameAttemptTrace::count());
    }

    public function test_a_token_nobody_was_handed_is_not_known(): void
    {
        $this->playing();

        $this->finishRun(str_repeat('a', 64), $this->recordedRun())->assertNotFound()->assertJson(['recorded' => false]);
        $this->finishRun('not-a-token', $this->recordedRun())->assertNotFound();
        $this->abandonRun(str_repeat('a', 64))->assertNotFound();
    }

    public function test_the_result_routes_obey_the_master_switch(): void
    {
        $challenge = $this->playing();
        $token = $this->startedRun($challenge);

        $this->switchGames(false);

        $this->finishRun($token, $this->recordedRun())->assertNotFound();
        $this->abandonRun($token)->assertNotFound();
        $this->assertSame(GameAttempt::STATUS_RUNNING, GameAttempt::sole()->status);
    }

    public function test_one_run_cannot_be_reported_over_and_over(): void
    {
        $challenge = $this->playing();
        $token = $this->startedRun($challenge);

        for ($i = 0; $i < 12; $i++) {
            $this->abandonRun($token)->assertOk();
        }

        $this->abandonRun($token)->assertStatus(429);
    }

    public function test_a_body_larger_than_any_run_is_refused_unread(): void
    {
        $challenge = $this->playing();
        $token = $this->startedRun($challenge);

        $this->finishRun($token, ['result' => self::CLEAN, 'padding' => str_repeat('x', 320_000)])->assertStatus(413);

        $this->assertSame(GameAttempt::STATUS_RUNNING, GameAttempt::sole()->status);
    }

    /* ---------------------------------------------------------------------
     | The platform's fences
     * ------------------------------------------------------------------ */

    public function test_a_time_longer_than_really_passed_is_rejected(): void
    {
        // Seventy-eight seconds claimed, twenty seconds after the run began.
        $challenge = $this->playing();

        $token = $this->startedRun($challenge);
        $this->wait(20_000);

        $response = $this->finishRun($token, $this->recordedRun())->assertOk();

        $response->assertJson(['recorded' => true, 'status' => 'finished', 'counted' => false, 'attempts_left' => 2]);
        $response->assertJsonMissingPath('result');
        $response->assertJsonMissingPath('place');
        $this->assertSame('This run could not be verified, so it does not count. The attempt has been used.', $response->json('message'));
        $this->assertSaysNothingOfWhy($response);

        $attempt = GameAttempt::sole();

        $this->assertSame(GameAttempt::VERDICT_REJECTED, $attempt->verdict);
        $this->assertSame([ResultIntake::REASON_FASTER_THAN_CLOCK], $attempt->verdict_reasons);
        $this->assertFalse($attempt->counts());
    }

    public function test_the_tolerance_on_the_servers_clock_is_the_one_staff_set(): void
    {
        $challenge = $this->playing();

        // Two seconds by default: a result that is 1.9 s "too long" is let
        // through to the game's own check, and 2.1 s is not.
        $token = $this->startedRun($challenge);
        $this->wait(self::CLEAN - 1900);
        $this->finishRun($token, $this->recordedRun())->assertOk()->assertJson(['counted' => true]);

        $token = $this->startedRun($challenge);
        $this->wait(self::CLEAN - 2100);
        $this->finishRun($token, $this->recordedRun())->assertOk()->assertJson(['counted' => false]);

        $this->assertSame([ResultIntake::REASON_FASTER_THAN_CLOCK], GameAttempt::orderByDesc('id')->first()->verdict_reasons);
    }

    public function test_a_time_quicker_than_the_stage_can_be_driven_is_rejected(): void
    {
        // 2,250 m at 50 m/s is 45 seconds. Nothing gets there sooner.
        $challenge = $this->playing();

        $token = $this->startedRun($challenge);
        $this->wait(60_000);

        $response = $this->finishRun($token, ['result' => 44_999] + $this->recordedRun())->assertOk();

        $response->assertJson(['counted' => false]);
        $this->assertSaysNothingOfWhy($response);
        $this->assertSame([ResultIntake::REASON_BELOW_FLOOR], GameAttempt::sole()->verdict_reasons);
    }

    public function test_a_result_that_arrives_after_its_round_was_cut_short_is_rejected(): void
    {
        $challenge = $this->playing();

        $token = $this->startedRun($challenge);
        $attempt = GameAttempt::sole();

        // Staff close the challenge a minute into the run: the round ends there.
        $this->wait(60_000);
        $attempt->round->update(['ends_at' => now()]);

        // Thirty seconds of grace for the network, and not a second more.
        $this->wait(31_000);

        $response = $this->finishRun($token, $this->recordedRun())->assertOk();

        $response->assertJson(['counted' => false]);
        $this->assertSaysNothingOfWhy($response);
        $this->assertSame([ResultIntake::REASON_LATE], $attempt->refresh()->verdict_reasons);
    }

    public function test_a_result_inside_the_grace_after_the_round_is_still_taken(): void
    {
        $challenge = $this->playing();

        $token = $this->startedRun($challenge);
        $attempt = GameAttempt::sole();

        $this->wait(self::CLEAN + 4000 - 20_000);
        $attempt->round->update(['ends_at' => now()]);
        $this->wait(20_000);

        $this->finishRun($token, $this->recordedRun())->assertOk()->assertJson(['counted' => true]);
    }

    public function test_a_result_that_arrives_after_the_runs_own_deadline_is_too_late_to_be_one(): void
    {
        $challenge = $this->playing();

        $token = $this->startedRun($challenge);
        $this->wait(180_001);

        $response = $this->finishRun($token, $this->recordedRun())->assertOk();

        $response->assertJson(['recorded' => true, 'status' => 'expired', 'counted' => false, 'attempts_left' => 2]);
        $this->assertStringContainsString('time limit', $response->json('message'));

        $attempt = GameAttempt::sole();

        $this->assertSame(GameAttempt::STATUS_EXPIRED, $attempt->status);
        $this->assertNull($attempt->verdict);
        $this->assertNull($attempt->result_value);
        $this->assertSame(0, GameAttemptTrace::count());
    }

    public function test_a_result_that_is_not_a_number_is_rejected(): void
    {
        $challenge = $this->playing();

        foreach ([[], ['result' => 'fast'], ['result' => -5], ['result' => 0], ['result' => 78165.5], ['result' => [1]]] as $body) {
            $token = $this->startedRun($challenge);
            $this->wait(90_000);

            $this->finishRun($token, $body)->assertOk()->assertJson(['counted' => false]);

            $attempt = GameAttempt::orderByDesc('id')->first();

            $this->assertSame([ResultIntake::REASON_MALFORMED], $attempt->verdict_reasons);
            $this->assertNull($attempt->result_value);

            // Each of these used a run; make room for the next.
            GameAttempt::query()->update(['sequence' => \Illuminate\Support\Facades\DB::raw('sequence + 10')]);
            $attempt->challenge->update(['attempts_per_round' => 50]);
        }
    }

    /* ---------------------------------------------------------------------
     | The game's own reading of the recording
     * ------------------------------------------------------------------ */

    public function test_a_recording_no_car_could_have_driven_is_rejected_and_kept(): void
    {
        $challenge = $this->playing();
        $run = $this->recordedRun();

        // One sample pushed ten metres down the road.
        $run['trace']['samples'][200][2] += 1000;

        $token = $this->startedRun($challenge);
        $this->wait(self::CLEAN + 4000);

        $response = $this->finishRun($token, $run)->assertOk();

        $response->assertJson(['counted' => false]);
        $this->assertSaysNothingOfWhy($response);

        $attempt = GameAttempt::sole();

        $this->assertSame(GameAttempt::VERDICT_REJECTED, $attempt->verdict);
        $this->assertContains($attempt->verdict_reasons[0], [TraceValidator::SPEED, TraceValidator::OFF_ROAD]);

        // A rejected run is exactly the one somebody will want to look at again.
        $this->assertSame(1, GameAttemptTrace::count());
    }

    public function test_a_result_with_no_recording_is_rejected(): void
    {
        $challenge = $this->playing();

        $token = $this->startedRun($challenge);
        $this->wait(self::CLEAN + 4000);

        $this->finishRun($token, ['result' => self::CLEAN, 'splits' => $this->recordedRun()['splits']])
            ->assertOk()
            ->assertJson(['counted' => false]);

        $this->assertSame([TraceValidator::MALFORMED], GameAttempt::sole()->verdict_reasons);
    }

    public function test_a_result_reported_long_after_the_run_is_counted_and_flagged_for_staff(): void
    {
        // Driven in 78 seconds, reported 25 seconds later than loading and the
        // countdown explain. A slowed-down phone looks like this; so does a
        // bad connection, which is why it counts.
        $challenge = $this->playing();

        $token = $this->startedRun($challenge);
        $this->wait(self::CLEAN + 25_000);

        $response = $this->finishRun($token, $this->recordedRun())->assertOk();

        $response->assertJson(['counted' => true, 'place' => 1]);
        $this->assertSaysNothingOfWhy($response);

        $attempt = GameAttempt::sole();

        $this->assertSame(GameAttempt::VERDICT_FLAGGED, $attempt->verdict);
        $this->assertSame([TraceValidator::CLOCK_GAP], $attempt->verdict_reasons);
        $this->assertTrue($attempt->counts());
    }

    /* ---------------------------------------------------------------------
     | Place, best, and what is left
     * ------------------------------------------------------------------ */

    public function test_a_player_is_placed_by_their_best_run_of_the_round(): void
    {
        $challenge = $this->playing();
        $first = $this->signedInPlayer();

        // The slower run first, then the quicker one.
        $this->driveRun($challenge, 'reset')->assertJson(['place' => 1, 'is_best' => true, 'best' => self::RESET, 'attempts_left' => 2]);
        $this->driveRun($challenge, 'clean')->assertJson(['place' => 1, 'is_best' => true, 'best' => self::CLEAN, 'attempts_left' => 1]);

        // A slower third run does not move their best.
        $this->driveRun($challenge, 'reset')->assertJson([
            'place' => 1,
            'is_best' => false,
            'result' => self::RESET,
            'best' => self::CLEAN,
            'best_text' => '1:18.165',
            'attempts_left' => 0,
            'entries_open' => true,
        ]);

        // Somebody else, slower than that best: second.
        $this->joined($challenge, $this->player());
        $this->driveRun($challenge, 'reset')->assertJson(['place' => 2, 'is_best' => true]);

        // And the next start hands the first player's best back to them.
        $this->asPlayer($first);
        $challenge->update(['attempts_per_round' => 4]);

        $this->startRun($challenge)->assertCreated()->assertJson([
            'best' => ['result' => self::CLEAN, 'result_text' => '1:18.165'],
        ]);
    }

    public function test_a_rejected_run_is_never_a_players_best(): void
    {
        $challenge = $this->playing();

        $token = $this->startedRun($challenge);
        $this->wait(60_000);
        $this->finishRun($token, ['result' => 46_000] + $this->recordedRun())->assertJson(['counted' => false]);

        $this->driveRun($challenge)->assertJson(['is_best' => true, 'best' => self::CLEAN, 'place' => 1]);
    }

    public function test_players_kept_off_the_boards_do_not_take_a_place(): void
    {
        $challenge = $this->playing();

        $this->driveRun($challenge, 'clean');
        $this->signedInPlayer()->forceFill(['is_hidden' => true])->save();

        $this->joined($challenge, $this->player());

        $this->driveRun($challenge, 'reset')->assertJson(['place' => 1]);
    }

    public function test_a_best_from_one_round_is_not_carried_into_the_next(): void
    {
        $challenge = $this->playing();

        $this->driveRun($challenge)->assertJson(['is_best' => true]);

        $this->clockTo('11:05:00');

        $this->startRun($challenge)->assertCreated()->assertJson(['best' => null, 'attempt' => ['number' => 1]]);
    }

    public function test_after_the_last_run_before_cut_off_the_player_is_told_entries_have_closed(): void
    {
        $challenge = $this->opened();

        $this->clockTo('10:56:00');
        $this->joined($challenge);

        // Started with a minute of entries left; finished after they closed.
        $this->driveRun($challenge)->assertJson(['counted' => true, 'entries_open' => false, 'attempts_left' => 2]);
    }

    /* ---------------------------------------------------------------------
     | Giving up
     * ------------------------------------------------------------------ */

    public function test_giving_up_ends_the_run_and_frees_the_player_to_start_another(): void
    {
        $challenge = $this->playing();

        $token = $this->startedRun($challenge);
        $this->wait(12_345);

        $this->abandonRun($token)->assertOk()->assertJson(['abandoned' => true, 'attempts_left' => 2]);

        $attempt = GameAttempt::sole();

        $this->assertSame(GameAttempt::STATUS_ABANDONED, $attempt->status);
        $this->assertSame(12_345, $attempt->server_elapsed_ms);
        $this->assertNull($attempt->verdict);

        $this->startRun($challenge)->assertCreated()->assertJsonPath('attempt.number', 2);
    }

    public function test_a_run_given_up_cannot_then_be_finished(): void
    {
        $challenge = $this->playing();

        $token = $this->startedRun($challenge);
        $this->abandonRun($token)->assertOk();

        $this->wait(self::CLEAN + 4000);

        $this->finishRun($token, $this->recordedRun())->assertStatus(409);
        $this->assertSame(GameAttempt::STATUS_ABANDONED, GameAttempt::sole()->status);
    }

    public function test_giving_up_a_run_that_already_finished_changes_nothing(): void
    {
        $challenge = $this->playing();

        $token = $this->startedRun($challenge);
        $this->wait(self::CLEAN + 4000);
        $this->finishRun($token, $this->recordedRun())->assertOk();

        $this->abandonRun($token)->assertOk()->assertJson(['abandoned' => false]);

        $attempt = GameAttempt::sole();

        $this->assertSame(GameAttempt::STATUS_FINISHED, $attempt->status);
        $this->assertSame(self::CLEAN, $attempt->result_value);
    }
}
