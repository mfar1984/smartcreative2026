<?php

namespace Tests\Feature\Games;

use App\Models\ActivityLog;
use App\Models\AuditLog;
use App\Models\GameChallenge;
use App\Models\GamePlayer;
use App\Models\GameRound;
use App\Models\GameWinner;
use App\Models\User;
use App\Support\Games\PublicBoard;
use App\Support\Games\PublicGames;
use App\Support\Games\RoundSettler;
use App\Support\Games\VoidRefused;
use App\Support\Games\ResultVoider;
use App\Support\Games\WinnerBook;
use App\Support\Games\WinnerRefused;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Phase 8: winners and prizes. WinnerBook's rules, the lock it puts on voiding,
 * the Winners screen, Replay, and the public hall of fame.
 *
 * Every challenge here runs 10:00 to 13:00 in three rounds of an hour, pays
 * 25, 18, 15, 12, 10 plus one point for taking part, gives one round prize
 * ("RM50 voucher") and three overall prizes (Headset, Mouse, Mousepad), and lets
 * each player win one round prize only, unless a test says otherwise.
 */
class WinnersTest extends GamesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->atNineInTheMorning();
    }

    private function book(): WinnerBook
    {
        return app(WinnerBook::class);
    }

    private function round(GameChallenge $challenge, int $sequence): GameRound
    {
        return $challenge->rounds()->where('sequence', $sequence)->firstOrFail();
    }

    /** Settle whatever is due at a time of day on the office clock. */
    private function settleAt(GameChallenge $challenge, string $time): void
    {
        $this->clockTo($time);
        app(RoundSettler::class)->settleDue($challenge, now());
        $challenge->refresh();
    }

    /** @return array<int, GamePlayer> */
    private function players(string ...$names): array
    {
        return array_map(fn (string $name) => $this->player(['display_name' => $name]), $names);
    }

    /**
     * Aina wins rounds 1 and 2 outright; Badrul is second in both, Chong third.
     * Rounds 1 and 2 are settled; the clock is at 12:05.
     */
    private function twoRoundsPlayed(array $overrides = []): array
    {
        $challenge = $this->opened($overrides);
        [$aina, $badrul, $chong] = $this->players('Aina', 'Badrul', 'Chong');

        $this->recordRun($challenge, $aina, 1, 78000, '10:10:00');
        $this->recordRun($challenge, $badrul, 1, 80000, '10:11:00');
        $this->recordRun($challenge, $chong, 1, 83000, '10:12:00');

        $this->recordRun($challenge, $aina, 2, 77000, '11:10:00');
        $this->recordRun($challenge, $badrul, 2, 79000, '11:11:00');
        $this->recordRun($challenge, $chong, 2, 82000, '11:12:00');

        $this->settleAt($challenge, '12:05:00');

        return [$challenge, compact('aina', 'badrul', 'chong')];
    }

    private function staff(): User
    {
        return $this->admin ??= $this->superAdmin();
    }

    /* ---------------------------------------------------------------------
     | Provisional
     * ------------------------------------------------------------------ */

    public function test_a_settled_round_has_provisional_winners_and_nothing_is_stored(): void
    {
        [$challenge] = $this->twoRoundsPlayed();

        $lines = $this->book()->provisional($this->round($challenge, 1));

        $this->assertSame([[1, 'Aina', 'RM50 voucher', 1, 26]], $lines->map(fn ($line) => [
            $line->place, $line->player->display_name, $line->prize, $line->rank, $line->points,
        ])->all());
        $this->assertSame(0, GameWinner::count());

        $last = app(PublicBoard::class)->of($challenge, now())['last_round'];

        $this->assertTrue($last['provisional']);
    }

    public function test_a_round_still_being_played_has_no_winners_and_cannot_be_confirmed(): void
    {
        [$challenge] = $this->twoRoundsPlayed();

        $this->assertTrue($this->book()->provisional($this->round($challenge, 3))->isEmpty());

        $this->expectException(WinnerRefused::class);
        $this->expectExceptionMessage('Round 3 has not been settled yet');

        $this->book()->confirm($this->round($challenge, 3), $this->staff(), now());
    }

    /* ---------------------------------------------------------------------
     | Confirming
     * ------------------------------------------------------------------ */

    public function test_confirming_copies_the_winners_into_the_record(): void
    {
        [$challenge, $who] = $this->twoRoundsPlayed();

        $winners = $this->book()->confirm($this->round($challenge, 1), $this->staff(), now());

        $this->assertCount(1, $winners);

        $winner = GameWinner::firstOrFail();

        $this->assertSame(1, $winner->round_sequence);
        $this->assertSame(1, $winner->place);
        $this->assertSame($who['aina']->id, $winner->game_player_id);
        $this->assertSame('Aina', $winner->display_name);
        $this->assertSame('RM50 voucher', $winner->prize_label);
        $this->assertSame(['rank' => 1, 'points' => 26, 'result' => '1:18.000', 'value' => 78000], $winner->figures);
        $this->assertTrue($winner->is_shown);
        $this->assertSame($this->staff()->id, $winner->confirmed_by);
        $this->assertNotNull($this->round($challenge, 1)->winners_confirmed_at);

        $last = app(PublicBoard::class)->of($challenge->refresh(), now())['last_round'];

        // The last settled round is round 2, still provisional.
        $this->assertSame(2, $last['sequence']);
        $this->assertTrue($last['provisional']);
    }

    public function test_a_round_is_confirmed_once(): void
    {
        [$challenge] = $this->twoRoundsPlayed();

        $this->book()->confirm($this->round($challenge, 1), $this->staff(), now());

        $this->expectException(WinnerRefused::class);
        $this->expectExceptionMessage('already confirmed');

        $this->book()->confirm($this->round($challenge, 1), $this->staff(), now());
    }

    public function test_a_confirmed_round_is_shown_in_public_from_the_record(): void
    {
        [$challenge, $who] = $this->twoRoundsPlayed();

        $this->book()->confirm($this->round($challenge, 1), $this->staff(), now());
        $this->book()->confirm($this->round($challenge, 2), $this->staff(), now());

        // The name changes after the prize was confirmed. The board names the
        // winner as announced.
        $who['badrul']->update(['display_name' => 'Badrul Renamed']);

        $last = app(PublicBoard::class)->of($challenge->refresh(), now())['last_round'];

        $this->assertFalse($last['provisional']);
        $this->assertSame('Confirmed by the organisers.', $last['note']);
        $this->assertSame([['place' => 1, 'label' => '1st', 'name' => 'Badrul', 'result' => '1:19.000', 'points' => 19, 'prize' => 'RM50 voucher']], $last['places']);
    }

    /* ---------------------------------------------------------------------
     | One round prize each
     * ------------------------------------------------------------------ */

    public function test_a_player_who_already_won_a_round_is_passed_over_and_keeps_their_points(): void
    {
        [$challenge, $who] = $this->twoRoundsPlayed();

        $this->book()->confirm($this->round($challenge, 1), $this->staff(), now());

        $lines = $this->book()->provisional($this->round($challenge, 2));

        $this->assertSame([
            [null, 'Aina', 1, 26, 1],
            [1, 'Badrul', 2, 19, null],
        ], $lines->map(fn ($line) => [$line->place, $line->player->display_name, $line->rank, $line->points, $line->holdsRound])->all());

        $this->book()->confirm($this->round($challenge, 2), $this->staff(), now());

        $this->assertSame(
            [[1, 'Aina'], [2, 'Badrul']],
            GameWinner::orderBy('round_sequence')->get()->map(fn ($w) => [$w->round_sequence, $w->display_name])->all(),
        );

        // Aina still won round 2 on the board, with first place's points.
        $this->assertSame(26 * 2, app(\App\Support\Games\Leaderboard::class)->cumulative($challenge)->first()->points);
        $this->assertSame('Aina', app(\App\Support\Games\Leaderboard::class)->cumulative($challenge)->first()->player->display_name);
    }

    public function test_before_round_one_is_confirmed_round_two_is_shown_as_it_will_come_out(): void
    {
        [$challenge] = $this->twoRoundsPlayed();

        // Nothing confirmed yet: round 1's provisional winner is counted too.
        $places = app(PublicBoard::class)->of($challenge, now())['last_round']['places'];

        $this->assertSame(['Badrul'], array_column($places, 'name'));
    }

    public function test_with_one_prize_each_rounds_are_confirmed_in_order(): void
    {
        [$challenge] = $this->twoRoundsPlayed();

        try {
            $this->book()->confirm($this->round($challenge, 2), $this->staff(), now());
            $this->fail('Round 2 was confirmed before round 1.');
        } catch (WinnerRefused $refusal) {
            $this->assertStringContainsString('Confirm round 1 first', $refusal->getMessage());
        }

        $this->assertSame(0, GameWinner::count());
    }

    public function test_with_one_prize_each_rounds_are_withdrawn_in_reverse(): void
    {
        [$challenge] = $this->twoRoundsPlayed();

        $this->book()->confirm($this->round($challenge, 1), $this->staff(), now());
        $this->book()->confirm($this->round($challenge, 2), $this->staff(), now());

        try {
            $this->book()->withdraw($this->round($challenge, 1));
            $this->fail('Round 1 was withdrawn while round 2 stood on it.');
        } catch (WinnerRefused $refusal) {
            $this->assertStringContainsString('Withdraw round 2 first', $refusal->getMessage());
        }

        $this->assertSame(2, GameWinner::count());
    }

    public function test_without_the_rule_a_player_can_win_every_round_in_any_order(): void
    {
        [$challenge] = $this->twoRoundsPlayed(['one_round_prize_per_player' => '0']);

        $this->book()->confirm($this->round($challenge, 2), $this->staff(), now());
        $this->book()->confirm($this->round($challenge, 1), $this->staff(), now());

        $this->assertSame(['Aina', 'Aina'], GameWinner::pluck('display_name')->all());
    }

    /* ---------------------------------------------------------------------
     | Withdrawing and claiming
     * ------------------------------------------------------------------ */

    public function test_withdrawing_takes_the_record_away_and_makes_the_round_provisional_again(): void
    {
        [$challenge] = $this->twoRoundsPlayed();

        $this->book()->confirm($this->round($challenge, 1), $this->staff(), now());
        $this->assertSame(1, $this->book()->withdraw($this->round($challenge, 1)));

        $this->assertSame(0, GameWinner::count());
        $this->assertNull($this->round($challenge, 1)->winners_confirmed_at);
    }

    public function test_a_prize_is_claimed_once_and_the_second_press_says_by_whom(): void
    {
        [$challenge] = $this->twoRoundsPlayed();

        $this->book()->confirm($this->round($challenge, 1), $this->staff(), now());
        $winner = GameWinner::firstOrFail();

        $this->book()->claim($winner, $this->staff(), ' IC checked ', now());

        $winner->refresh();
        $this->assertNotNull($winner->claimed_at);
        $this->assertSame($this->staff()->id, $winner->claimed_by);
        $this->assertSame('IC checked', $winner->claim_note);

        $other = $this->userWithRole('game-marshal');

        try {
            $this->book()->claim($winner, $other, null, now());
            $this->fail('A prize was claimed twice.');
        } catch (WinnerRefused $refusal) {
            $this->assertStringContainsString('already handed over by ' . $this->staff()->name, $refusal->getMessage());
        }

        $this->assertSame($this->staff()->id, $winner->refresh()->claimed_by);
    }

    public function test_a_confirmation_with_a_prize_handed_over_cannot_be_withdrawn(): void
    {
        [$challenge] = $this->twoRoundsPlayed();

        $this->book()->confirm($this->round($challenge, 1), $this->staff(), now());
        $this->book()->claim(GameWinner::firstOrFail(), $this->staff(), null, now());

        $this->expectException(WinnerRefused::class);
        $this->expectExceptionMessage('already been handed over');

        $this->book()->withdraw($this->round($challenge, 1));
    }

    /* ---------------------------------------------------------------------
     | The record does not move
     * ------------------------------------------------------------------ */

    public function test_the_record_is_unchanged_by_a_new_name_a_ban_or_anonymising(): void
    {
        [$challenge, $who] = $this->twoRoundsPlayed();

        $this->book()->confirm($this->round($challenge, 1), $this->staff(), now());
        $before = GameWinner::firstOrFail()->only(['display_name', 'figures', 'place', 'prize_label', 'is_shown']);

        $who['aina']->update(['display_name' => 'Somebody Else']);
        $this->assertSame($before, GameWinner::firstOrFail()->only(array_keys($before)));

        $this->actingAs($this->staff());
        $this->post(route('admin.games.players.ban', $who['aina']), ['reason' => 'Shared a phone'])->assertSessionHasNoErrors();
        $this->assertSame($before, GameWinner::firstOrFail()->only(array_keys($before)));

        $this->post(route('admin.games.players.anonymise', $who['aina']), ['confirm' => 'ANONYMISE'])->assertSessionHasNoErrors();
        $this->assertTrue($who['aina']->refresh()->isAnonymised());
        $this->assertSame($before, GameWinner::firstOrFail()->only(array_keys($before)));
    }

    /* ---------------------------------------------------------------------
     | The lock on voiding
     * ------------------------------------------------------------------ */

    public function test_a_result_in_a_confirmed_round_cannot_be_voided_or_restored(): void
    {
        $challenge = $this->opened();
        [$aina, $badrul] = $this->players('Aina', 'Badrul');

        $run = $this->recordRun($challenge, $aina, 1, 78000, '10:10:00');
        $struck = $this->recordRun($challenge, $badrul, 1, 79000, '10:11:00');
        $this->settleAt($challenge, '11:05:00');

        app(ResultVoider::class)->void($struck, $this->staff(), 'Two on one phone', now());
        $this->book()->confirm($this->round($challenge, 1), $this->staff(), now());

        foreach ([fn () => app(ResultVoider::class)->void($run->refresh(), $this->staff(), 'Wrong car', now()),
                  fn () => app(ResultVoider::class)->restore($struck->refresh())] as $attempt) {
            try {
                $attempt();
                $this->fail('A result changed while its round was confirmed.');
            } catch (VoidRefused $refusal) {
                $this->assertStringContainsString("Round 1's winners have been confirmed", $refusal->getMessage());
            }
        }

        $this->assertNull($run->refresh()->voided_at);
        $this->assertNotNull($struck->refresh()->voided_at);

        // Withdraw, correct, confirm again.
        $this->book()->withdraw($this->round($challenge, 1));
        app(ResultVoider::class)->void($run->refresh(), $this->staff(), 'Wrong car', now());

        $this->assertNotNull($run->refresh()->voided_at);
    }

    public function test_the_leaderboard_hides_void_and_says_why_while_a_round_is_confirmed(): void
    {
        [$challenge] = $this->twoRoundsPlayed();
        $this->book()->confirm($this->round($challenge, 1), $this->staff(), now());

        $this->actingAs($this->staff())
            ->get(route('admin.games.leaderboard.index', ['challenge' => $challenge->id, 'round' => 1]))
            ->assertOk()
            ->assertSee("This round's winners are confirmed")
            ->assertDontSee('Void This Result')
            ->assertSee('Replay');

        $this->get(route('admin.games.leaderboard.index', ['challenge' => $challenge->id, 'round' => 2]))
            ->assertSee('Void This Result');
    }

    /* ---------------------------------------------------------------------
     | Overall
     * ------------------------------------------------------------------ */

    public function test_the_overall_winners_wait_for_the_challenge_to_close(): void
    {
        [$challenge] = $this->twoRoundsPlayed();

        try {
            $this->book()->confirmOverall($challenge, $this->staff(), now());
            $this->fail('Overall winners were confirmed while rounds were still to be played.');
        } catch (WinnerRefused $refusal) {
            $this->assertStringContainsString('once the challenge has closed', $refusal->getMessage());
        }

        $this->settleAt($challenge, '13:05:00');
        $this->assertTrue($challenge->isClosed());

        $winners = $this->book()->confirmOverall($challenge, $this->staff(), now());

        $this->assertSame([
            [0, 1, 'Aina', 'Headset', ['rank' => 1, 'points' => 52, 'won' => 2]],
            [0, 2, 'Badrul', 'Mouse', ['rank' => 2, 'points' => 38, 'won' => 0]],
            [0, 3, 'Chong', 'Mousepad', ['rank' => 3, 'points' => 32, 'won' => 0]],
        ], $winners->map(fn ($w) => [$w->round_sequence, $w->place, $w->display_name, $w->prize_label, $w->figures])->all());
        $this->assertNotNull($challenge->refresh()->overall_confirmed_at);
    }

    public function test_while_the_overall_winners_are_confirmed_no_result_can_be_voided(): void
    {
        $challenge = $this->opened(['prize_mode' => 'cumulative']);
        [$aina] = $this->players('Aina');
        $run = $this->recordRun($challenge, $aina, 1, 78000, '10:10:00');

        $this->settleAt($challenge, '13:05:00');
        $this->book()->confirmOverall($challenge, $this->staff(), now());

        $this->expectException(VoidRefused::class);
        $this->expectExceptionMessage('overall winners of this challenge have been confirmed');

        app(ResultVoider::class)->void($run, $this->staff(), 'Wrong car', now());
    }

    public function test_a_challenge_without_round_prizes_has_no_round_winners(): void
    {
        [$challenge] = $this->twoRoundsPlayed(['prize_mode' => 'cumulative']);

        $this->assertTrue($this->book()->provisional($this->round($challenge, 1))->isEmpty());

        $this->expectException(WinnerRefused::class);
        $this->expectExceptionMessage('gives no round prizes');

        $this->book()->confirm($this->round($challenge, 1), $this->staff(), now());
    }

    /* ---------------------------------------------------------------------
     | Hidden players
     * ------------------------------------------------------------------ */

    public function test_a_hidden_winner_still_wins_but_is_never_named_in_public(): void
    {
        [$challenge, $who] = $this->twoRoundsPlayed();
        $who['aina']->update(['is_hidden' => true]);

        $this->book()->confirm($this->round($challenge, 1), $this->staff(), now());

        $winner = GameWinner::firstOrFail();
        $this->assertSame('Aina', $winner->display_name);
        $this->assertFalse($winner->is_shown);

        $this->switchGames(true);
        PublicGames::flush();

        $this->get(route('games.hall-of-fame'))->assertOk()->assertDontSee('Aina')->assertSee('No winners yet');
    }

    /* ---------------------------------------------------------------------
     | The Winners screen
     * ------------------------------------------------------------------ */

    public function test_the_screen_shows_provisional_winners_and_the_buttons_the_permissions_allow(): void
    {
        [$challenge] = $this->twoRoundsPlayed();

        $this->actingAs($this->staff())
            ->get(route('admin.games.winners.index', ['challenge' => $challenge->id]))
            ->assertOk()
            ->assertSeeInOrder(['Challenge On Screen', 'Rally Challenge'])
            ->assertSeeInOrder(['Round 1', 'Provisional', 'RM50 voucher', 'Aina', 'Confirm Round 1 Winners'])
            ->assertSeeInOrder(['Round 2', 'Provisional', 'Passed over', 'Already won round 1', 'Badrul', 'Confirm round 1 first'])
            ->assertSeeInOrder(['Round 3', 'Being played'])
            ->assertSeeInOrder(['Overall', 'Opens when the challenge closes', 'Headset']);
    }

    public function test_a_marshal_sees_the_winners_and_hands_prizes_over_but_cannot_confirm(): void
    {
        [$challenge] = $this->twoRoundsPlayed();
        $this->book()->confirm($this->round($challenge, 1), $this->staff(), now());

        $marshal = $this->userWithRole('game-marshal');
        $this->actingAs($marshal);

        $this->get(route('admin.games.winners.index', ['challenge' => $challenge->id]))
            ->assertOk()
            ->assertSee('Mark As Handed Over')
            ->assertDontSee('Confirm Round 2 Winners')
            ->assertDontSee('Withdraw Confirmation');

        $this->post(route('admin.games.winners.rounds.confirm', $this->round($challenge, 2)))->assertForbidden();
        $this->post(route('admin.games.winners.rounds.withdraw', $this->round($challenge, 1)), ['reason' => 'Mistake'])->assertForbidden();

        $this->post(route('admin.games.winners.claim', GameWinner::firstOrFail()), ['note' => 'Collected at booth'])
            ->assertRedirect(route('admin.games.winners.index', ['challenge' => $challenge->id]))
            ->assertSessionHas('status', 'Marked as handed over to Aina.');

        $this->assertSame($marshal->id, GameWinner::firstOrFail()->claimed_by);
        $this->assertTrue(ActivityLog::where('action', 'games.winners.claim')->exists());

        $this->post(route('admin.games.winners.claim', GameWinner::firstOrFail()))
            ->assertSessionHasErrors('winners');
    }

    public function test_confirming_and_withdrawing_from_the_screen_are_logged(): void
    {
        [$challenge] = $this->twoRoundsPlayed();
        $this->actingAs($this->staff());

        $this->post(route('admin.games.winners.rounds.confirm', $this->round($challenge, 1)))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');

        $this->assertTrue(ActivityLog::where('action', 'games.winners.confirm')->where('description', 'like', '%1st Aina%')->exists());
        $this->assertTrue(AuditLog::where('event', 'winners.confirm')->exists());

        $this->post(route('admin.games.winners.rounds.withdraw', $this->round($challenge, 1)), ['reason' => ''])
            ->assertSessionHasErrors('reason');
        $this->assertSame(1, GameWinner::count());

        $this->post(route('admin.games.winners.rounds.withdraw', $this->round($challenge, 1)), ['reason' => 'Result under review'])
            ->assertSessionHasNoErrors();

        $this->assertSame(0, GameWinner::count());
        $this->assertTrue(ActivityLog::where('action', 'games.winners.withdraw')->where('description', 'like', '%Result under review%')->exists());
    }

    public function test_a_refusal_comes_back_as_a_sentence_on_the_screen(): void
    {
        [$challenge] = $this->twoRoundsPlayed();

        $this->actingAs($this->staff())
            ->post(route('admin.games.winners.rounds.confirm', $this->round($challenge, 2)))
            ->assertRedirect(route('admin.games.winners.index', ['challenge' => $challenge->id]))
            ->assertSessionHasErrors(['winners' => 'Confirm round 1 first. Each player can win one round prize only, so who wins round 2 depends on who won the rounds before it.']);
    }

    public function test_the_overall_block_is_confirmed_from_the_screen_once_the_challenge_closes(): void
    {
        [$challenge] = $this->twoRoundsPlayed();
        $this->settleAt($challenge, '13:05:00');

        $this->actingAs($this->staff())
            ->get(route('admin.games.winners.index', ['challenge' => $challenge->id]))
            ->assertSee('Confirm Overall Winners');

        $this->post(route('admin.games.winners.overall.confirm', $challenge))->assertSessionHasNoErrors();

        $this->assertSame(3, GameWinner::where('round_sequence', 0)->count());

        $this->get(route('admin.games.winners.index', ['challenge' => $challenge->id]))
            ->assertSeeInOrder(['Overall', 'Confirmed', 'Headset', 'Aina']);
    }

    /* ---------------------------------------------------------------------
     | Replay
     * ------------------------------------------------------------------ */

    public function test_a_finished_run_can_be_watched_again(): void
    {
        $challenge = $this->opened();
        $this->joined($challenge);
        $this->clockTo('10:05:00');
        $this->driveRun($challenge)->assertOk();

        $attempt = \App\Models\GameAttempt::firstOrFail();

        $page = $this->actingAs($this->staff())
            ->get(route('admin.games.results.replay', $attempt))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('id="game-config"', false)
            ->assertSee('"mode":"replay"', false)
            ->assertSee('"result":"1:18.165"', false);

        preg_match('/<script type="application\/json" id="game-config">(.*?)<\/script>/s', $page->getContent(), $found);
        $config = json_decode($found[1], true);

        $this->assertSame($this->recordedRun()['trace']['samples'], $config['replay']['trace']['samples']);
        $this->assertSame(1, $config['replay']['round']);
        $this->assertArrayHasKey('stage', $config['game']);
        $this->assertArrayNotHasKey('csrf', $config);
    }

    public function test_replay_needs_the_leaderboard_permission(): void
    {
        $challenge = $this->opened();
        [$aina] = $this->players('Aina');
        $run = $this->recordRun($challenge, $aina, 1, 78000, '10:10:00');

        $this->actingAs($this->userWithRole('referee'))
            ->get(route('admin.games.results.replay', $run))
            ->assertForbidden();
    }

    public function test_a_run_with_no_recording_is_sent_back_to_the_board(): void
    {
        $challenge = $this->opened();
        [$aina] = $this->players('Aina');
        $run = $this->recordRun($challenge, $aina, 1, 78000, '10:10:00');

        $this->actingAs($this->staff())
            ->get(route('admin.games.results.replay', $run))
            ->assertRedirect()
            ->assertSessionHasErrors(['replay' => 'That run has no recording. Only a run that reached the finish and sent its result has one.']);
    }

    /* ---------------------------------------------------------------------
     | The hall of fame
     * ------------------------------------------------------------------ */

    public function test_the_hall_of_fame_lists_confirmed_winners_by_their_names_on_record(): void
    {
        [$challenge, $who] = $this->twoRoundsPlayed();
        $this->book()->confirm($this->round($challenge, 1), $this->staff(), now());
        $this->settleAt($challenge, '13:05:00');
        $this->book()->confirmOverall($challenge, $this->staff(), now());

        $who['aina']->update(['display_name' => 'Renamed Later']);
        PublicGames::flush();

        $this->get(route('games.hall-of-fame'))
            ->assertOk()
            ->assertSeeInOrder(['Hall of Fame', 'Rally Challenge', 'Overall', '1st', 'Aina', 'Headset', '2nd', 'Badrul', '3rd', 'Chong', 'Round winners', 'Round 1', 'Aina', 'RM50 voucher'])
            ->assertDontSee('Renamed Later')
            ->assertDontSee('player1@example.test');
    }

    public function test_the_hall_of_fame_is_behind_the_switch_and_says_when_it_is_empty(): void
    {
        $this->switchGames(false);
        $this->get(route('games.hall-of-fame'))->assertNotFound();

        $this->switchGames(true);
        $this->get(route('games.hall-of-fame'))->assertOk()->assertSee('No winners yet');
    }

    public function test_winners_keep_the_games_link_after_their_challenge_stops_being_listed(): void
    {
        [$challenge] = $this->twoRoundsPlayed();
        $this->book()->confirm($this->round($challenge, 1), $this->staff(), now());
        $this->settleAt($challenge, '13:05:00');

        // Long after the listing days are over.
        $this->travelTo(CarbonImmutable::parse('2027-03-01 12:00:00', 'UTC'));
        PublicGames::flush();

        $this->assertTrue(PublicGames::finished()->isEmpty());
        $this->assertTrue(PublicGames::hasHallOfFame());
        $this->assertFalse(PublicGames::isEmpty());

        $this->get(route('games'))
            ->assertOk()
            ->assertSee('Hall of Fame')
            ->assertSee(route('games.hall-of-fame'), false);
    }

    public function test_the_feed_shows_the_confirmed_winners_after_its_cache_runs_out(): void
    {
        [$challenge] = $this->twoRoundsPlayed();
        $this->switchGames(true);

        $this->getJson(route('games.board', $challenge->slug))->assertJsonPath('last_round.provisional', true);

        $this->book()->confirm($this->round($challenge, 1), $this->staff(), now());
        $this->book()->confirm($this->round($challenge, 2), $this->staff(), now());
        Cache::flush();

        $this->getJson(route('games.board', $challenge->slug))
            ->assertJsonPath('last_round.provisional', false)
            ->assertJsonPath('last_round.places.0.name', 'Badrul');
    }

    /* ---------------------------------------------------------------------
     | Deleting a challenge that has been played
     * ------------------------------------------------------------------ */

    public function test_a_played_challenge_is_deleted_with_everything_recorded_on_it(): void
    {
        [$challenge, $who] = $this->twoRoundsPlayed();
        $this->book()->confirm($this->round($challenge, 1), $this->staff(), now());

        // One run driven for real, so that there is a replay to go as well.
        $this->joined($challenge);
        $this->driveRun($challenge)->assertOk();

        // And another challenge beside it, which is nobody's business here.
        $other = $this->opened(['name' => 'The Other One', 'slug' => 'the-other-one']);
        $kept = $this->recordRun($other, $who['aina'], 1, 90000, '10:30:00');

        $id = $challenge->id;
        $players = GamePlayer::count();

        $this->assertSame(7, \App\Models\GameAttempt::where('game_challenge_id', $id)->count());
        $this->assertGreaterThan(0, \App\Models\GameRoundResult::where('game_challenge_id', $id)->count());
        $this->assertGreaterThan(0, GameWinner::where('game_challenge_id', $id)->count());
        $this->assertSame(1, \App\Models\GameAttemptTrace::count());

        $this->actingAs($this->staff());

        // The page says what would go before it is asked for.
        $this->get(route('admin.games.challenges.show', $challenge))
            ->assertOk()
            ->assertSee('Delete Challenge And Results')
            ->assertSee('7 runs');

        // Not without the address typed.
        $this->delete(route('admin.games.challenges.destroy', $challenge), ['confirm_delete' => 'yes'])
            ->assertSessionHasErrors('confirm_delete');
        $this->assertSame(7, \App\Models\GameAttempt::where('game_challenge_id', $id)->count());

        $this->delete(route('admin.games.challenges.destroy', $challenge), ['confirm_delete' => $challenge->slug])
            ->assertRedirect(route('admin.games.challenges.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn (string $status) => str_contains($status, '7 runs'));

        $this->assertNull(GameChallenge::find($id));
        $this->assertSame(0, \App\Models\GameAttempt::where('game_challenge_id', $id)->count());
        $this->assertSame(0, \App\Models\GameRoundResult::where('game_challenge_id', $id)->count());
        $this->assertSame(0, GameWinner::where('game_challenge_id', $id)->count());
        $this->assertSame(0, \App\Models\GameAttemptTrace::count());
        $this->assertSame(0, GameRound::where('game_challenge_id', $id)->count());
        $this->assertSame(0, \App\Models\GameEnrolment::where('game_challenge_id', $id)->count());

        // The people stay, and so does everything on the other challenge.
        $this->assertSame($players, GamePlayer::count());
        $this->assertNotNull($kept->fresh());
        $this->assertNotNull($other->fresh());
        $this->assertGreaterThan(0, $other->rounds()->count());

        // Gone from the public site, and written down by whom.
        $this->get('/games/' . $challenge->slug)->assertNotFound();

        $log = ActivityLog::where('action', 'games.challenges.delete')->latest('id')->firstOrFail();
        $this->assertSame('warn', $log->level);
        $this->assertStringContainsString('7 runs', $log->description);
    }

    public function test_somebody_who_may_not_delete_challenges_cannot_delete_one(): void
    {
        [$challenge] = $this->twoRoundsPlayed();

        $this->actingAs($this->userWithRole('game-marshal'));

        $this->delete(route('admin.games.challenges.destroy', $challenge), ['confirm_delete' => $challenge->slug])
            ->assertForbidden();

        $this->assertNotNull(GameChallenge::find($challenge->id));
    }

    /* ---------------------------------------------------------------------
     | Deleting a player
     * ------------------------------------------------------------------ */

    public function test_a_player_is_deleted_with_their_runs_and_the_rounds_are_ranked_again(): void
    {
        [$challenge, $who] = $this->twoRoundsPlayed();
        $this->book()->confirm($this->round($challenge, 1), $this->staff(), now());

        $aina = $who['aina'];
        $id = $aina->id;

        $this->assertSame(1, \App\Models\GameRoundResult::where('game_round_id', $this->round($challenge, 1)->id)->where('game_player_id', $id)->value('rank'));
        $this->assertGreaterThan(0, GameWinner::where('game_player_id', $id)->count());

        $this->actingAs($this->staff());

        $this->get(route('admin.games.players.show', $aina))
            ->assertOk()
            ->assertSee('Delete This Player')
            ->assertSee('2 runs')
            ->assertSee('A prize is recorded for this player.');

        // Not without the word typed.
        $this->delete(route('admin.games.players.destroy', $aina), ['confirm_delete' => 'yes'])
            ->assertSessionHasErrors('confirm_delete');
        $this->assertNotNull(GamePlayer::find($id));

        $this->delete(route('admin.games.players.destroy', $aina), ['confirm_delete' => 'delete'])
            ->assertRedirect(route('admin.games.players.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn (string $status) => str_contains($status, '2 runs')
                && str_contains($status, '2 settled rounds were worked out again'));

        $this->assertNull(GamePlayer::find($id));
        $this->assertSame(0, \App\Models\GameAttempt::where('game_player_id', $id)->count());
        $this->assertSame(0, \App\Models\GameRoundResult::where('game_player_id', $id)->count());
        $this->assertSame(0, GameWinner::where('game_player_id', $id)->count());
        $this->assertSame(0, \App\Models\GameEnrolment::where('game_player_id', $id)->count());

        // Whoever was behind them moves up, in both rounds; nobody else is lost.
        foreach ([1, 2] as $sequence) {
            $round = $this->round($challenge, $sequence);

            $this->assertSame(1, \App\Models\GameRoundResult::where('game_round_id', $round->id)->where('game_player_id', $who['badrul']->id)->value('rank'));
            $this->assertSame(2, \App\Models\GameRoundResult::where('game_round_id', $round->id)->where('game_player_id', $who['chong']->id)->value('rank'));
        }

        $this->assertSame(4, \App\Models\GameAttempt::where('game_challenge_id', $challenge->id)->count());

        // Written down, without the address that has just been removed.
        $log = ActivityLog::where('action', 'games.players.delete')->latest('id')->firstOrFail();
        $this->assertSame('warn', $log->level);
        $this->assertStringContainsString('#' . $id, $log->description);
        $this->assertStringNotContainsString('@', $log->description);
    }

    public function test_a_player_who_never_played_is_deleted_and_can_sign_in_afresh(): void
    {
        $player = $this->player(['display_name' => 'Tester', 'email' => 'tester@example.test']);

        $this->actingAs($this->staff());

        $this->delete(route('admin.games.players.destroy', $player), ['confirm_delete' => 'DELETE'])
            ->assertRedirect(route('admin.games.players.index'))
            ->assertSessionHas('status', fn (string $status) => str_contains($status, '0 runs'));

        $this->assertNull(GamePlayer::find($player->id));
        $this->assertSame(0, GamePlayer::where('email', 'tester@example.test')->count());
    }

    public function test_somebody_who_may_not_ban_players_cannot_delete_one(): void
    {
        $player = $this->player(['display_name' => 'Tester']);

        $this->actingAs($this->userWithRole('game-marshal'));

        $this->delete(route('admin.games.players.destroy', $player), ['confirm_delete' => 'DELETE'])->assertForbidden();

        $this->assertNotNull(GamePlayer::find($player->id));
    }
}
