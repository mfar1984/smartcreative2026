<?php

namespace Tests\Feature\Games;

use App\Models\ActivityLog;
use App\Models\GameAttempt;
use App\Models\GameChallenge;
use App\Models\GamePlayer;
use App\Models\GameRound;
use App\Models\GameRoundResult;
use App\Support\Games\RoundSettler;

/**
 * Turning a round that has ended into places and points.
 *
 * Nothing runs this on a timer: there is no scheduled task on this hosting. A
 * round is settled by whichever request touches its challenge first after it
 * has ended, so most of what is tested is that it happens exactly once, in
 * order, whoever gets there first and however late they are.
 *
 * Every challenge here runs 10:00 to 13:00 in three rounds of an hour, pays
 * 25, 18, 15, 12, 10 and gives one point for taking part. A result is given
 * thirty seconds after the end of its round to arrive, so a round is due at
 * thirty-one seconds past the hour.
 */
class RoundSettlerTest extends GamesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->atNineInTheMorning();
    }

    private function settler(): RoundSettler
    {
        return app(RoundSettler::class);
    }

    /** Settle whatever is due at a time of day; returns how many rounds that was. */
    private function settleAt(GameChallenge $challenge, string $time): int
    {
        $this->clockTo($time);

        return $this->settler()->settleDue($challenge, now());
    }

    private function round(GameChallenge $challenge, int $sequence): GameRound
    {
        return $challenge->rounds()->where('sequence', $sequence)->firstOrFail();
    }

    /**
     * A round's stored board as plain rows: [place, player's name, result, points].
     *
     * @return array<int, array{0: int, 1: string, 2: int, 3: int}>
     */
    private function board(GameChallenge $challenge, int $sequence): array
    {
        return GameRoundResult::query()
            ->where('game_round_id', $this->round($challenge, $sequence)->id)
            ->with('player')
            ->orderBy('rank')
            ->get()
            ->map(fn (GameRoundResult $row) => [$row->rank, $row->player->display_name, $row->best_value, $row->points])
            ->all();
    }

    /** @return array<int, GamePlayer> */
    private function players(string ...$names): array
    {
        return array_map(fn (string $name) => $this->player(['display_name' => $name]), $names);
    }

    /* ---------------------------------------------------------------------
     | When
     * ------------------------------------------------------------------ */

    public function test_a_round_is_left_alone_while_it_is_played_and_while_results_may_still_arrive(): void
    {
        $challenge = $this->opened();
        [$aina] = $this->players('Aina');

        $this->recordRun($challenge, $aina, 1, 80000, '10:20:00');

        $this->assertSame(0, $this->settleAt($challenge, '10:59:59'));
        $this->assertSame(0, $this->settleAt($challenge, '11:00:00'));

        // Thirty seconds are given to a result that is on its way.
        $this->assertSame(0, $this->settleAt($challenge, '11:00:30'));
        $this->assertNull($this->round($challenge, 1)->settled_at);
        $this->assertSame(0, GameRoundResult::count());

        $this->assertSame(1, $this->settleAt($challenge, '11:00:31'));
        $this->assertSame('2026-12-12 03:00:31', $this->round($challenge, 1)->settled_at->toDateTimeString());
        $this->assertSame(1, GameRoundResult::count());
    }

    public function test_a_draft_and_a_challenge_not_yet_started_have_nothing_to_settle(): void
    {
        $this->makeEverythingReady();

        $draft = $this->draft();
        $this->assertSame(0, $this->settleAt($draft, '15:00:00'));

        $this->clockTo('09:00:00');
        $this->post(route('admin.games.challenges.open', $draft))->assertSessionHasNoErrors();

        $this->assertSame(0, $this->settleAt($draft->refresh(), '09:30:00'));
        $this->assertTrue($draft->refresh()->isOpen());
    }

    /* ---------------------------------------------------------------------
     | What is written
     * ------------------------------------------------------------------ */

    public function test_each_player_is_placed_by_their_best_result_and_paid_from_the_table(): void
    {
        $challenge = $this->opened();
        [$aina, $badrul, $chong] = $this->players('Aina', 'Badrul', 'Chong');

        // Aina improves on her third run; Badrul's first is his best.
        $this->recordRun($challenge, $aina, 1, 84000, '10:10:00');
        $this->recordRun($challenge, $aina, 1, 86000, '10:20:00');
        $best = $this->recordRun($challenge, $aina, 1, 79500, '10:30:00');
        $this->recordRun($challenge, $badrul, 1, 81000, '10:12:00');
        $this->recordRun($challenge, $badrul, 1, 83000, '10:40:00');
        $this->recordRun($challenge, $chong, 1, 90250, '10:50:00');

        $this->assertSame(1, $this->settleAt($challenge, '11:05:00'));

        // 25, 18 and 15 for the places, and one each for taking part.
        $this->assertSame([
            [1, 'Aina', 79500, 26],
            [2, 'Badrul', 81000, 19],
            [3, 'Chong', 90250, 16],
        ], $this->board($challenge, 1));

        $row = GameRoundResult::where('game_player_id', $aina->id)->firstOrFail();

        $this->assertSame($best->id, $row->game_attempt_id);
        $this->assertSame($challenge->id, $row->game_challenge_id);
        $this->assertSame($this->rally()->id, $row->game_id);
        $this->assertSame('2026-12-12 02:30:00.000', $row->achieved_at->format('Y-m-d H:i:s.v'));
    }

    public function test_only_a_result_that_stands_earns_a_place(): void
    {
        $challenge = $this->opened();
        [$aina, $badrul, $chong, $devi, $evan] = $this->players('Aina', 'Badrul', 'Chong', 'Devi', 'Evan');

        $this->recordRun($challenge, $aina, 1, 80000, '10:10:00');

        // Quicker than Aina, and none of them counts.
        $this->recordRun($challenge, $badrul, 1, 50000, '10:11:00', ['verdict' => GameAttempt::VERDICT_REJECTED, 'verdict_reasons' => ['trace_speed']]);
        $this->recordRun($challenge, $chong, 1, 60000, '10:12:00', ['voided_at' => now(), 'void_reason' => 'Two people on one phone']);
        $this->recordRun($challenge, $devi, 1, 0, '10:13:00', ['status' => GameAttempt::STATUS_ABANDONED, 'result_value' => null, 'verdict' => null]);

        // Flagged is believed until staff say otherwise.
        $this->recordRun($challenge, $evan, 1, 79000, '10:14:00', ['verdict' => GameAttempt::VERDICT_FLAGGED, 'verdict_reasons' => ['near_floor']]);

        // Badrul also has a slower run that is good.
        $this->recordRun($challenge, $badrul, 1, 95000, '10:30:00');

        $this->settleAt($challenge, '11:05:00');

        $this->assertSame([
            [1, 'Evan', 79000, 26],
            [2, 'Aina', 80000, 19],
            [3, 'Badrul', 95000, 16],
        ], $this->board($challenge, 1));
    }

    public function test_the_same_result_is_separated_by_who_finished_first_to_the_millisecond(): void
    {
        $challenge = $this->opened();
        [$aina, $badrul, $chong] = $this->players('Aina', 'Badrul', 'Chong');

        // Written in this order, so the earlier row is the later run.
        $this->recordRun($challenge, $aina, 1, 80000, '10:30:00.400');
        $this->recordRun($challenge, $badrul, 1, 80000, '10:30:00.399');
        $this->recordRun($challenge, $chong, 1, 80000, '10:15:00.000');

        $this->settleAt($challenge, '11:05:00');

        // No shared places: three results the same are first, second and third.
        $this->assertSame([
            [1, 'Chong', 80000, 26],
            [2, 'Badrul', 80000, 19],
            [3, 'Aina', 80000, 16],
        ], $this->board($challenge, 1));
    }

    public function test_a_place_beyond_the_table_still_earns_the_point_for_taking_part(): void
    {
        $challenge = $this->opened();

        foreach ($this->players('P1', 'P2', 'P3', 'P4', 'P5', 'P6', 'P7') as $index => $player) {
            $this->recordRun($challenge, $player, 1, 80000 + $index * 1000, '10:10:0' . $index);
        }

        $this->settleAt($challenge, '11:05:00');

        $this->assertSame([26, 19, 16, 13, 11, 1, 1], array_column($this->board($challenge, 1), 3));
    }

    public function test_a_banned_player_holds_no_place_and_a_hidden_one_does(): void
    {
        $challenge = $this->opened();
        [$aina, $badrul, $chong] = $this->players('Aina', 'Badrul', 'Chong');

        $this->recordRun($challenge, $aina, 1, 78000, '10:10:00');
        $this->recordRun($challenge, $badrul, 1, 80000, '10:11:00');
        $this->recordRun($challenge, $chong, 1, 82000, '10:12:00');

        $aina->forceFill(['banned_at' => now(), 'banned_reason' => 'A bot'])->save();
        $badrul->forceFill(['is_hidden' => true])->save();

        $this->settleAt($challenge, '11:05:00');

        // Hidden is about what the public screens show, not about who competed.
        $this->assertSame([
            [1, 'Badrul', 80000, 26],
            [2, 'Chong', 82000, 19],
        ], $this->board($challenge, 1));
    }

    public function test_a_round_nobody_finished_is_settled_with_nothing_in_it(): void
    {
        $challenge = $this->opened();

        $this->assertSame(1, $this->settleAt($challenge, '11:05:00'));

        $this->assertNotNull($this->round($challenge, 1)->settled_at);
        $this->assertSame(0, GameRoundResult::count());
    }

    public function test_a_run_never_heard_from_again_is_closed_off_when_its_round_is_settled(): void
    {
        $challenge = $this->opened();
        [$aina] = $this->players('Aina');

        $lost = $this->recordRun($challenge, $aina, 1, 0, '10:50:00', [
            'status' => GameAttempt::STATUS_RUNNING, 'result_value' => null, 'verdict' => null, 'finished_at' => null,
        ]);
        $later = $this->recordRun($challenge, $aina, 2, 0, '11:03:00', [
            'status' => GameAttempt::STATUS_RUNNING, 'result_value' => null, 'verdict' => null, 'finished_at' => null,
        ]);

        $this->settleAt($challenge, '11:05:00');

        $this->assertSame(GameAttempt::STATUS_EXPIRED, $lost->refresh()->status);

        // The round being played is not this one's business.
        $this->assertSame(GameAttempt::STATUS_RUNNING, $later->refresh()->status);
    }

    /* ---------------------------------------------------------------------
     | Once, and in order
     * ------------------------------------------------------------------ */

    public function test_settling_twice_writes_one_set_of_results(): void
    {
        $challenge = $this->opened();
        [$aina, $badrul] = $this->players('Aina', 'Badrul');

        $this->recordRun($challenge, $aina, 1, 80000, '10:10:00');
        $this->recordRun($challenge, $badrul, 1, 81000, '10:11:00');

        $this->assertSame(1, $this->settleAt($challenge, '11:05:00'));

        $before = GameRoundResult::orderBy('id')->get()->toArray();
        $stamp = $this->round($challenge, 1)->settled_at->toDateTimeString();

        $this->assertSame(0, $this->settleAt($challenge, '11:05:01'));
        $this->assertSame(0, $this->settleAt($challenge, '11:40:00'));

        $this->assertSame($before, GameRoundResult::orderBy('id')->get()->toArray());
        $this->assertSame($stamp, $this->round($challenge, 1)->settled_at->toDateTimeString());
    }

    public function test_a_round_somebody_else_is_already_writing_is_left_to_them(): void
    {
        $challenge = $this->opened();
        [$aina] = $this->players('Aina');

        $run = $this->recordRun($challenge, $aina, 1, 80000, '10:10:00');

        // What a second request finds if it was not made to wait for the first:
        // the row it is about to write is already there.
        GameRoundResult::create([
            'game_challenge_id' => $challenge->id,
            'game_round_id' => $run->game_round_id,
            'game_id' => $run->game_id,
            'game_player_id' => $aina->id,
            'game_attempt_id' => $run->id,
            'best_value' => 80000,
            'achieved_at' => $run->finished_at,
            'rank' => 1,
            'points' => 26,
        ]);

        // It backs out whole: no second row, no stamp of its own, no error.
        $this->assertSame(0, $this->settleAt($challenge, '11:05:00'));
        $this->assertSame(1, GameRoundResult::count());
        $this->assertNull($this->round($challenge, 1)->settled_at);
    }

    public function test_rounds_left_unsettled_are_all_settled_in_order(): void
    {
        $challenge = $this->opened();
        $challenge = $this->extended($challenge, 1);
        [$aina, $badrul] = $this->players('Aina', 'Badrul');

        $this->recordRun($challenge, $aina, 1, 80000, '10:10:00');
        $this->recordRun($challenge, $badrul, 1, 81000, '10:11:00');
        $this->recordRun($challenge, $badrul, 2, 79000, '11:10:00');
        $this->recordRun($challenge, $aina, 3, 85000, '12:10:00');

        // Nobody looked for three hours.
        $this->assertSame(3, $this->settleAt($challenge, '13:20:00'));

        $this->assertSame([[1, 'Aina', 80000, 26], [2, 'Badrul', 81000, 19]], $this->board($challenge, 1));
        $this->assertSame([[1, 'Badrul', 79000, 26]], $this->board($challenge, 2));
        $this->assertSame([[1, 'Aina', 85000, 26]], $this->board($challenge, 3));

        // Oldest first: the rows of round 1 were written before those of round 3.
        $this->assertSame(
            [1, 1, 2, 3],
            GameRoundResult::orderBy('id')->get()->map(fn ($row) => $row->round->sequence)->all(),
        );

        // Round 4 is being played, so the challenge goes on.
        $this->assertNull($this->round($challenge, 4)->settled_at);
        $this->assertTrue($challenge->refresh()->isOpen());
    }

    /** The challenge with rounds added to its end, as Extend does it. */
    private function extended(GameChallenge $challenge, int $rounds): GameChallenge
    {
        $this->post(route('admin.games.challenges.extend', $challenge), ['rounds' => (string) $rounds])
            ->assertSessionHasNoErrors();

        return $challenge->refresh();
    }

    /* ---------------------------------------------------------------------
     | The end of the challenge
     * ------------------------------------------------------------------ */

    public function test_settling_the_last_round_closes_the_challenge(): void
    {
        $challenge = $this->opened();
        [$aina] = $this->players('Aina');

        $this->recordRun($challenge, $aina, 3, 80000, '12:10:00');

        // The window is over, and the last round still has its thirty seconds.
        $this->assertSame(2, $this->settleAt($challenge, '13:00:30'));
        $this->assertTrue($challenge->refresh()->isOpen());

        $this->assertSame(1, $this->settleAt($challenge, '13:00:31'));

        $challenge->refresh();

        $this->assertTrue($challenge->isClosed());
        $this->assertSame('2026-12-12 05:00:31', $challenge->closed_at->toDateTimeString());
        $this->assertSame(3, $challenge->rounds()->whereNotNull('settled_at')->count());

        $line = ActivityLog::where('action', 'games.challenges.close')->firstOrFail();

        $this->assertSame('Games (automatic)', $line->actor_label);
        $this->assertStringContainsString('closed itself', $line->description);

        // And it happens once.
        $this->assertSame(0, $this->settleAt($challenge, '13:05:00'));
        $this->assertSame(1, ActivityLog::where('action', 'games.challenges.close')->count());
    }

    public function test_a_paused_challenge_is_settled_and_closed_all_the_same(): void
    {
        $challenge = $this->opened();
        [$aina] = $this->players('Aina');

        $this->recordRun($challenge, $aina, 1, 80000, '10:10:00');
        $this->post(route('admin.games.challenges.pause', $challenge));

        // A pause stops new runs. It does not stop the clock.
        $this->assertSame(1, $this->settleAt($challenge->refresh(), '11:05:00'));
        $this->assertTrue($challenge->refresh()->isPaused());

        $this->assertSame(2, $this->settleAt($challenge, '13:10:00'));
        $this->assertTrue($challenge->refresh()->isClosed());
    }

    public function test_staff_closing_a_challenge_settles_the_round_it_cut_short_at_once(): void
    {
        $challenge = $this->opened();
        [$aina, $badrul] = $this->players('Aina', 'Badrul');

        $this->recordRun($challenge, $aina, 1, 80000, '10:10:00');
        $this->recordRun($challenge, $badrul, 2, 82000, '11:10:00');

        $onTheRoad = $this->recordRun($challenge, $aina, 2, 0, '11:19:00', [
            'status' => GameAttempt::STATUS_RUNNING, 'result_value' => null, 'verdict' => null, 'finished_at' => null,
        ]);

        $this->clockTo('11:20:00');

        $this->post(route('admin.games.challenges.close', $challenge), ['confirm' => $challenge->slug])
            ->assertSessionHas('status', 'The challenge is closed and its 2 rounds are settled. It cannot be opened again.');

        // No thirty seconds: closed means final in the same breath.
        $this->assertSame([[1, 'Aina', 80000, 26]], $this->board($challenge, 1));
        $this->assertSame([[1, 'Badrul', 82000, 26]], $this->board($challenge, 2));
        $this->assertSame(2, $challenge->rounds()->count());
        $this->assertSame(0, $challenge->rounds()->whereNull('settled_at')->count());

        // The run that was out on the road went with the round.
        $this->assertSame(GameAttempt::STATUS_EXPIRED, $onTheRoad->refresh()->status);
    }

    /* ---------------------------------------------------------------------
     | Who gets there first
     * ------------------------------------------------------------------ */

    public function test_a_player_starting_a_run_in_the_next_round_settles_the_one_before(): void
    {
        $challenge = $this->opened();
        [$aina, $badrul] = $this->players('Aina', 'Badrul');

        $this->recordRun($challenge, $aina, 1, 80000, '10:10:00');

        $this->clockTo('11:05:00');
        $this->joined($challenge, $badrul);

        $this->startRun($challenge)->assertCreated();

        $this->assertSame([[1, 'Aina', 80000, 26]], $this->board($challenge, 1));
    }

    public function test_opening_the_public_challenge_page_settles_what_is_due(): void
    {
        $challenge = $this->opened();
        [$aina] = $this->players('Aina');

        $this->recordRun($challenge, $aina, 1, 80000, '10:10:00');

        $this->clockTo('11:05:00');
        $this->app['auth']->forgetGuards();

        $this->get(route('games.challenge', $challenge))->assertOk();

        $this->assertSame([[1, 'Aina', 80000, 26]], $this->board($challenge, 1));
    }

    public function test_the_staff_screens_settle_what_is_due(): void
    {
        $first = $this->opened();
        $second = $this->opened(['name' => 'Second Rally', 'slug' => 'second-rally', 'join_code' => '']);
        $third = $this->opened(['name' => 'Third Rally', 'slug' => 'third-rally', 'join_code' => '']);

        $this->clockTo('11:05:00');

        $this->get(route('admin.games.challenges.show', $first))->assertOk();
        $this->assertNotNull($this->round($first, 1)->settled_at);
        $this->assertNull($this->round($second, 1)->settled_at);

        $this->get(route('admin.games.leaderboard.index', ['challenge' => $second->id]))->assertOk();
        $this->assertNotNull($this->round($second, 1)->settled_at);
        $this->assertNull($this->round($third, 1)->settled_at);

        // The list looks after every challenge that is running.
        $this->get(route('admin.games.challenges.index'))->assertOk();
        $this->assertNotNull($this->round($third, 1)->settled_at);
    }

    public function test_a_start_after_the_window_finds_the_challenge_finished(): void
    {
        $challenge = $this->opened();

        $this->clockTo('13:05:00');
        $this->joined($challenge);

        $this->startRun($challenge)
            ->assertStatus(409)
            ->assertJsonPath('refusal.reason', 'closed');

        $this->assertTrue($challenge->refresh()->isClosed());
    }

    /* ---------------------------------------------------------------------
     | Working a round out again
     * ------------------------------------------------------------------ */

    public function test_resettling_rewrites_one_round_and_touches_no_other(): void
    {
        $challenge = $this->opened();
        [$aina, $badrul, $chong] = $this->players('Aina', 'Badrul', 'Chong');

        $struck = $this->recordRun($challenge, $aina, 1, 78000, '10:10:00');
        $this->recordRun($challenge, $aina, 1, 88000, '10:20:00');
        $this->recordRun($challenge, $badrul, 1, 80000, '10:11:00');
        $this->recordRun($challenge, $chong, 1, 82000, '10:12:00');
        $this->recordRun($challenge, $aina, 2, 79000, '11:10:00');
        $this->recordRun($challenge, $badrul, 2, 81000, '11:11:00');

        $this->settleAt($challenge, '12:05:00');

        $roundTwo = GameRoundResult::where('game_round_id', $this->round($challenge, 2)->id)->orderBy('id')->get()->toArray();
        $stamp = $this->round($challenge, 1)->settled_at->toDateTimeString();

        $struck->forceFill(['voided_at' => now(), 'void_reason' => 'Shared phone'])->save();

        $this->clockTo('12:30:00');
        $this->assertTrue($this->settler()->resettle($this->round($challenge, 1)));

        // Aina falls back on her other run, and everybody behind her moves up.
        $this->assertSame([
            [1, 'Badrul', 80000, 26],
            [2, 'Chong', 82000, 19],
            [3, 'Aina', 88000, 16],
        ], $this->board($challenge, 1));

        // When it was first settled is still when it was settled.
        $this->assertSame($stamp, $this->round($challenge, 1)->settled_at->toDateTimeString());

        // Round 2: the same rows, with the same ids.
        $this->assertSame($roundTwo, GameRoundResult::where('game_round_id', $this->round($challenge, 2)->id)->orderBy('id')->get()->toArray());
    }

    public function test_a_round_still_being_played_has_nothing_to_redo(): void
    {
        $challenge = $this->opened();
        [$aina] = $this->players('Aina');

        $this->recordRun($challenge, $aina, 1, 80000, '10:10:00');
        $this->clockTo('10:30:00');

        $this->assertFalse($this->settler()->resettle($this->round($challenge, 1)));
        $this->assertSame(0, GameRoundResult::count());
        $this->assertNull($this->round($challenge, 1)->settled_at);
    }

    public function test_banning_a_player_takes_them_out_of_rounds_already_settled_and_lifting_it_puts_them_back(): void
    {
        $challenge = $this->opened();
        [$aina, $badrul] = $this->players('Aina', 'Badrul');

        $this->recordRun($challenge, $aina, 1, 78000, '10:10:00');
        $this->recordRun($challenge, $badrul, 1, 80000, '10:11:00');
        $this->recordRun($challenge, $aina, 2, 79000, '11:10:00');
        $this->recordRun($challenge, $badrul, 2, 81000, '11:11:00');

        // Round 1 is settled; round 2 is being played.
        $this->settleAt($challenge, '11:30:00');

        $this->post(route('admin.games.players.ban', $aina), ['reason' => 'Automated driving'])
            ->assertSessionHas('status', 'The player is banned. They are signed out, cannot start a run, and are off every board. One settled round was worked out again.');

        $this->assertSame([[1, 'Badrul', 80000, 26]], $this->board($challenge, 1));

        // Round 2 is settled later, with her still banned.
        $this->settleAt($challenge, '12:05:00');
        $this->assertSame([[1, 'Badrul', 81000, 26]], $this->board($challenge, 2));

        $this->post(route('admin.games.players.unban', $aina))
            ->assertSessionHas('status', 'The ban is lifted. They can sign in and play again. 2 settled rounds were worked out again.');

        $this->assertSame([[1, 'Aina', 78000, 26], [2, 'Badrul', 80000, 19]], $this->board($challenge, 1));
        $this->assertSame([[1, 'Aina', 79000, 26], [2, 'Badrul', 81000, 19]], $this->board($challenge, 2));
    }

    public function test_banning_somebody_with_no_settled_result_redoes_nothing(): void
    {
        $challenge = $this->opened();
        [$aina] = $this->players('Aina');

        $this->recordRun($challenge, $aina, 1, 78000, '10:10:00');
        $this->clockTo('10:30:00');

        $this->post(route('admin.games.players.ban', $aina), ['reason' => 'Automated driving'])
            ->assertSessionHas('status', 'The player is banned. They are signed out, cannot start a run, and are off every board.');
    }
}
