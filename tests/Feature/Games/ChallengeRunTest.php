<?php

namespace Tests\Feature\Games;

use App\Models\ActivityLog;
use App\Models\AuditLog;
use App\Models\Game;
use App\Models\GameChallenge;
use App\Models\GameRound;
use App\Models\GameRoundSetup;
use App\Models\Setting;
use App\Support\Games\AttemptLedger;
use App\Support\MailSettings;

/**
 * Running a challenge: the checklist, opening, pausing, extending and closing.
 *
 * Every test here starts at nine in the morning in Kuala Lumpur, an hour before
 * a window of three one-hour rounds, 10:00 to 13:00. That is 02:00 to 05:00 in
 * the database, which is what the stored times are compared against.
 */
class ChallengeRunTest extends GamesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->atNineInTheMorning();
    }

    /**
     * Move the clock, as somebody who has been at the screen all along.
     *
     * Without the second line the admin area signs the test out for having been
     * idle through the hours the clock just jumped, which is right of it and not
     * what is being tested.
     */
    private function at(string $time): void
    {
        $this->travelTo($this->localTime($time));
        $this->withSession(['last_activity_at' => now()->timestamp]);
    }

    /** The rounds as plain rows, so a whole timetable can be compared at once. */
    private function timetable(GameChallenge $challenge): array
    {
        return $challenge->rounds()->get()->map(fn (GameRound $round) => [
            $round->sequence,
            $round->starts_at->format('H:i:s'),
            $round->ends_at->format('H:i:s'),
            $round->entries_close_at->format('H:i:s'),
        ])->all();
    }

    private function open(GameChallenge $challenge)
    {
        return $this->from(route('admin.games.challenges.show', $challenge))
            ->post(route('admin.games.challenges.open', $challenge));
    }

    private function close(GameChallenge $challenge, ?string $typed = null)
    {
        return $this->from(route('admin.games.challenges.show', $challenge))
            ->post(route('admin.games.challenges.close', $challenge), ['confirm' => $typed ?? $challenge->slug]);
    }

    /* ---------------------------------------------------------------------
     | The checklist
     * ------------------------------------------------------------------ */

    public function test_a_draft_with_everything_in_place_shows_five_ticks_and_can_be_opened(): void
    {
        $this->makeEverythingReady();
        $challenge = $this->draft();

        $page = $this->get(route('admin.games.challenges.show', $challenge))->assertOk();

        $page->assertSee('Before It Can Be Opened')
            ->assertSee('Games are switched on')
            ->assertSee('Outgoing e-mail is set up')
            ->assertSee('At least one game is chosen')
            ->assertSee('The window is still to come, or running now')
            ->assertSee('The rules are written')
            ->assertSee('3 rounds of 60 minutes.')
            ->assertSee('Everything is in place.')
            ->assertDontSee('(not done)')
            ->assertSee('Open Challenge');

        $this->assertSame(5, substr_count($page->getContent(), '(done)'));
        $this->assertFalse($this->openIsDisabled($page->getContent()));
    }

    public function test_with_the_master_switch_off_the_checklist_says_so_and_opening_is_refused(): void
    {
        $this->makeEverythingReady();
        $this->switchGames(false);
        $challenge = $this->draft();

        $this->refusedFor($challenge, 'Every public games page answers 404 until the master switch is on.');
    }

    public function test_without_outgoing_mail_the_checklist_says_so_and_opening_is_refused(): void
    {
        $this->switchGames(true);
        $challenge = $this->draft();

        $this->refusedFor($challenge, 'Players sign in with a code sent to their e-mail address, and nothing can be sent yet.');
    }

    public function test_with_no_game_chosen_the_checklist_says_so_and_opening_is_refused(): void
    {
        $this->makeEverythingReady();
        $challenge = $this->draft(['games' => [], 'options' => []]);

        $this->refusedFor($challenge, 'No game has been chosen. Edit the challenge and tick one.');
    }

    public function test_a_chosen_game_since_switched_off_stops_the_challenge_opening(): void
    {
        $this->makeEverythingReady();
        $challenge = $this->draft();

        // Nothing stops this: the game is only on a draft, not one being played.
        $this->put(route('admin.games.catalogue.update', $this->rally()), ['is_active' => '0'])
            ->assertSessionHasNoErrors();

        $this->refusedFor($challenge, 'Smart Rally cannot be played at the moment.');
    }

    public function test_a_window_already_over_stops_the_challenge_opening(): void
    {
        $this->makeEverythingReady();
        $challenge = $this->draft();

        $this->at('13:00:00');

        $this->refusedFor($challenge, 'The window ended on 12 Dec 2026, 1:00 pm.');
    }

    public function test_a_window_that_no_longer_divides_into_rounds_stops_the_challenge_opening(): void
    {
        $this->makeEverythingReady();
        $challenge = $this->draft();

        // The form refuses this, so it can only come from the database itself.
        $challenge->update(['round_minutes' => 50]);

        $this->refusedFor($challenge, 'The window does not divide into whole rounds of 50 minutes.');
    }

    public function test_without_rules_the_checklist_says_so_and_opening_is_refused(): void
    {
        $this->makeEverythingReady();
        $challenge = $this->draft(['rules' => '']);

        $this->refusedFor($challenge, 'Players agree to the rules before they play, and a prize is awarded under them.');
    }

    public function test_a_window_already_under_way_can_still_be_opened(): void
    {
        $this->makeEverythingReady();
        $challenge = $this->draft();

        $this->at('11:30:00');

        $this->open($challenge)->assertSessionHasNoErrors();

        $this->assertTrue($challenge->refresh()->isOpen());
        $this->assertCount(3, $challenge->rounds);
    }

    /** The checklist shows the reason, the button is dead, and a post made anyway is refused. */
    private function refusedFor(GameChallenge $challenge, string $reason): void
    {
        $page = $this->get(route('admin.games.challenges.show', $challenge))->assertOk();

        $page->assertSee($reason)
            ->assertSee('(not done)')
            ->assertSee('It can be opened once every line above is ticked.');

        $this->assertSame(4, substr_count($page->getContent(), '(done)'), 'Only the one line should be failing.');
        $this->assertTrue($this->openIsDisabled($page->getContent()));

        $response = $this->open($challenge)->assertSessionHasErrors('challenge');

        $this->assertStringContainsString($reason, session('errors')->first('challenge'));
        $response->assertRedirect(route('admin.games.challenges.show', $challenge));

        $this->assertTrue($challenge->refresh()->isDraft());
        $this->assertNull($challenge->opened_at);
        $this->assertSame(0, GameRound::count());
        $this->assertSame(0, ActivityLog::where('action', 'games.challenges.open')->count());
    }

    /** The attribute itself, not the `disabled:` styles the button always carries. */
    private function openIsDisabled(string $html): bool
    {
        $this->assertSame(1, preg_match('#<form action="[^"]*/open"[^>]*>.*?</form>#s', $html, $form), 'The Open Challenge form was not found.');

        return preg_match('#<button[^>]*\sdisabled[\s>]#', $form[0]) === 1;
    }

    /* ---------------------------------------------------------------------
     | Opening
     * ------------------------------------------------------------------ */

    public function test_opening_writes_every_round_of_the_window(): void
    {
        $challenge = $this->opened();

        $this->assertTrue($challenge->isOpen());
        $this->assertSame('2026-12-12 01:00:00', $challenge->opened_at->toDateTimeString());

        $this->assertSame([
            [1, '02:00:00', '03:00:00', '02:57:00'],
            [2, '03:00:00', '04:00:00', '03:57:00'],
            [3, '04:00:00', '05:00:00', '04:57:00'],
        ], $this->timetable($challenge));
    }

    public function test_opening_decides_what_each_game_plays_in_each_round(): void
    {
        $challenge = $this->opened();

        $this->assertSame(3, GameRoundSetup::count());

        foreach ($challenge->rounds()->with('setups')->get() as $round) {
            $this->assertCount(1, $round->setups);

            $setup = $round->setups->first();

            $this->assertSame($this->rally()->id, $setup->game_id);
            $this->assertSame('s01', $setup->setup['stage']);
            $this->assertSame('day', $setup->setup['time']);
            $this->assertSame('clear', $setup->setup['weather']);
            $this->assertSame('Rabung Angin · Day · Clear', $setup->setup['label']);

            // 2,250 m at 50 m/s: nobody is quicker than this, whatever they send.
            $this->assertSame(45000, $setup->floor_value);

            // Twice par is 165.8 s, but a run begun at the cut-off has 180 s of
            // round left, and must be over 20 s before the round is.
            $this->assertSame(160000, $setup->limit_value);
        }
    }

    public function test_the_time_and_weather_ticked_on_the_form_are_taken_in_turn(): void
    {
        $rally = $this->rally();

        $challenge = $this->opened([
            'ends_at' => '2026-12-12T14:00',
            'options' => [$rally->id => ['times' => ['day', 'night'], 'weathers' => ['clear', 'rain']]],
        ]);

        $played = $challenge->rounds()->with('setups')->get()
            ->map(fn (GameRound $round) => $round->setups->first()->setup['time'] . '/' . $round->setups->first()->setup['weather'])
            ->all();

        $this->assertSame(['day/clear', 'night/rain', 'day/rain', 'night/clear'], $played);
    }

    public function test_opening_is_written_to_both_logs(): void
    {
        $challenge = $this->opened();

        $this->assertSame(1, ActivityLog::where('action', 'games.challenges.open')->count());

        $audit = AuditLog::where('event', 'challenge.open')->latest('id')->firstOrFail();

        $this->assertSame($challenge->id, (int) $audit->auditable_id);
        $this->assertSame('draft', $audit->old_values['status']);
        $this->assertSame('open', $audit->new_values['status']);
    }

    public function test_a_challenge_is_opened_once(): void
    {
        $challenge = $this->opened();

        $this->open($challenge)->assertSessionHasErrors(['challenge' => 'Only a draft can be opened, and this challenge is open.']);

        $this->assertSame(3, GameRound::count());
    }

    /* ---------------------------------------------------------------------
     | Pausing
     * ------------------------------------------------------------------ */

    public function test_a_challenge_can_be_paused_and_resumed_and_the_rounds_do_not_move(): void
    {
        $challenge = $this->opened();
        $before = $this->timetable($challenge);

        $this->post(route('admin.games.challenges.pause', $challenge))
            ->assertRedirect(route('admin.games.challenges.show', $challenge))
            ->assertSessionHasNoErrors();

        $this->assertTrue($challenge->refresh()->isPaused());
        $this->assertTrue($challenge->isRunning());

        $this->at('10:20:00');

        $this->get(route('admin.games.challenges.show', $challenge))
            ->assertSee('Paused')
            ->assertSee('The round clock is still running.')
            ->assertSee('Resume');

        $this->post(route('admin.games.challenges.resume', $challenge))->assertSessionHasNoErrors();

        $this->assertTrue($challenge->refresh()->isOpen());
        $this->assertSame($before, $this->timetable($challenge));
        $this->assertSame(1, ActivityLog::where('action', 'games.challenges.pause')->count());
        $this->assertSame(1, ActivityLog::where('action', 'games.challenges.resume')->count());
    }

    public function test_only_an_open_challenge_is_paused_and_only_a_paused_one_resumed(): void
    {
        $this->makeEverythingReady();
        $challenge = $this->draft();

        $this->post(route('admin.games.challenges.pause', $challenge))
            ->assertSessionHasErrors(['challenge' => 'Only an open challenge can be paused.']);

        $this->open($challenge);

        $this->post(route('admin.games.challenges.resume', $challenge))
            ->assertSessionHasErrors(['challenge' => 'Only a paused challenge can be resumed.']);

        $this->assertTrue($challenge->refresh()->isOpen());
    }

    /* ---------------------------------------------------------------------
     | Extending
     * ------------------------------------------------------------------ */

    public function test_extending_adds_whole_rounds_after_the_last_and_moves_the_end(): void
    {
        $challenge = $this->opened();
        $first = $challenge->rounds()->pluck('id')->all();

        $this->post(route('admin.games.challenges.extend', $challenge), ['rounds' => '2'])
            ->assertRedirect(route('admin.games.challenges.show', $challenge))
            ->assertSessionHas('status', '2 rounds added. The challenge now ends on 12 Dec 2026, 3:00 pm.');

        $challenge->refresh();

        $this->assertSame('2026-12-12 07:00:00', $challenge->ends_at->toDateTimeString());
        $this->assertSame('2026-12-12 02:00:00', $challenge->starts_at->toDateTimeString());

        $this->assertSame([
            [1, '02:00:00', '03:00:00', '02:57:00'],
            [2, '03:00:00', '04:00:00', '03:57:00'],
            [3, '04:00:00', '05:00:00', '04:57:00'],
            [4, '05:00:00', '06:00:00', '05:57:00'],
            [5, '06:00:00', '07:00:00', '06:57:00'],
        ], $this->timetable($challenge));

        // The rounds already there are the same rows: results will belong to them.
        $this->assertSame($first, $challenge->rounds()->where('sequence', '<=', 3)->pluck('id')->all());

        // And the new ones are as complete as the first three.
        $this->assertSame(5, GameRoundSetup::count());
        $this->assertSame(160000, GameRoundSetup::latest('id')->first()->limit_value);
    }

    public function test_added_rounds_carry_on_the_turn_of_time_and_weather(): void
    {
        $rally = $this->rally();

        $challenge = $this->opened([
            'options' => [$rally->id => ['times' => ['day', 'night'], 'weathers' => ['clear', 'rain']]],
        ]);

        $this->post(route('admin.games.challenges.extend', $challenge), ['rounds' => '1']);

        $fourth = $challenge->rounds()->where('sequence', 4)->with('setups')->firstOrFail();

        // The same as the fourth round of a challenge opened with four.
        $this->assertSame('night', $fourth->setups->first()->setup['time']);
        $this->assertSame('clear', $fourth->setups->first()->setup['weather']);
    }

    public function test_a_window_that_has_just_run_out_can_be_extended_back_into_play(): void
    {
        $challenge = $this->opened();

        // Inside the few seconds a late result is given to arrive. After them the
        // last round is settled and the challenge closes itself, for good.
        $this->at('13:00:20');

        $this->get(route('admin.games.challenges.show', $challenge))
            ->assertSee('The window is over.')
            ->assertSee('To add rounds instead, extend it now.');

        $this->post(route('admin.games.challenges.extend', $challenge), ['rounds' => '1'])->assertSessionHasNoErrors();

        $this->get(route('admin.games.challenges.show', $challenge))
            ->assertDontSee('The window is over.')
            ->assertSee('Being played');

        $this->assertSame(4, $challenge->rounds()->count());
    }

    public function test_extending_takes_between_one_and_forty_eight_rounds(): void
    {
        $challenge = $this->opened();

        foreach (['0', '49', '1.5', ''] as $rounds) {
            $this->post(route('admin.games.challenges.extend', $challenge), ['rounds' => $rounds])
                ->assertSessionHasErrors('rounds');
        }

        $this->assertSame(3, GameRound::count());
        $this->assertSame('2026-12-12 05:00:00', $challenge->refresh()->ends_at->toDateTimeString());
    }

    public function test_a_draft_cannot_be_extended(): void
    {
        $challenge = $this->draft();

        $this->post(route('admin.games.challenges.extend', $challenge), ['rounds' => '1'])
            ->assertSessionHasErrors(['challenge' => 'Only a challenge that is open or paused can be extended.']);

        $this->assertSame('2026-12-12 05:00:00', $challenge->refresh()->ends_at->toDateTimeString());
    }

    /* ---------------------------------------------------------------------
     | Closing
     * ------------------------------------------------------------------ */

    public function test_closing_needs_the_address_typed(): void
    {
        $challenge = $this->opened();

        foreach (['', 'yes', 'rally-challeng'] as $typed) {
            $this->close($challenge, $typed)
                ->assertSessionHasErrors(['confirm' => "To close it, type the challenge's address exactly: rally-challenge"]);
        }

        $this->assertTrue($challenge->refresh()->isOpen());
        $this->assertSame(3, GameRound::count());
    }

    public function test_closing_before_the_window_leaves_no_rounds(): void
    {
        $challenge = $this->opened();

        $this->close($challenge)
            ->assertRedirect(route('admin.games.challenges.show', $challenge))
            ->assertSessionHas('status', 'The challenge is closed. It cannot be opened again.');

        $challenge->refresh();

        $this->assertTrue($challenge->isClosed());
        $this->assertSame('2026-12-12 01:00:00', $challenge->closed_at->toDateTimeString());
        $this->assertSame(0, GameRound::count());
        $this->assertSame(0, GameRoundSetup::count());

        $this->get(route('admin.games.challenges.show', $challenge))
            ->assertOk()
            ->assertSee('This challenge was closed before its window started, so no round was played.');
    }

    public function test_closing_during_a_round_ends_it_there_and_removes_the_rounds_not_begun(): void
    {
        $challenge = $this->opened();

        $this->at('11:20:00');

        // Typed in capitals, as somebody in a hurry at a booth will.
        $this->close($challenge, ' RALLY-CHALLENGE ')->assertSessionHasNoErrors();

        $this->assertTrue($challenge->refresh()->isClosed());

        $this->assertSame([
            [1, '02:00:00', '03:00:00', '02:57:00'],
            [2, '03:00:00', '03:20:00', '03:20:00'],
        ], $this->timetable($challenge));

        // The setups of the round that went have gone with it.
        $this->assertSame(2, GameRoundSetup::count());
    }

    public function test_closing_after_entries_have_shut_leaves_the_cut_off_where_it_was(): void
    {
        $challenge = $this->opened();

        $this->at('11:58:30');

        $this->close($challenge)->assertSessionHasNoErrors();

        $this->assertSame([
            [1, '02:00:00', '03:00:00', '02:57:00'],
            [2, '03:00:00', '03:58:30', '03:57:00'],
        ], $this->timetable($challenge));
    }

    public function test_closing_after_the_window_keeps_every_round_as_it_was_played(): void
    {
        $challenge = $this->opened();
        $before = $this->timetable($challenge);

        $this->at('15:00:00');

        $this->close($challenge)->assertSessionHasNoErrors();

        $this->assertTrue($challenge->refresh()->isClosed());
        $this->assertSame($before, $this->timetable($challenge));
    }

    public function test_a_paused_challenge_can_be_closed(): void
    {
        $challenge = $this->opened();

        $this->post(route('admin.games.challenges.pause', $challenge));
        $this->at('10:30:00');
        $this->close($challenge)->assertSessionHasNoErrors();

        $this->assertTrue($challenge->refresh()->isClosed());
        $this->assertSame([[1, '02:00:00', '02:30:00', '02:30:00']], $this->timetable($challenge));
    }

    public function test_closed_is_final(): void
    {
        $challenge = $this->opened();

        $this->at('11:20:00');
        $this->close($challenge);

        $this->open($challenge)->assertSessionHasErrors(['challenge' => 'Only a draft can be opened, and this challenge is closed.']);
        $this->post(route('admin.games.challenges.pause', $challenge))->assertSessionHasErrors('challenge');
        $this->post(route('admin.games.challenges.resume', $challenge))->assertSessionHasErrors('challenge');
        $this->post(route('admin.games.challenges.extend', $challenge), ['rounds' => '1'])->assertSessionHasErrors('challenge');
        $this->close($challenge)->assertSessionHasErrors(['challenge' => 'This challenge is already closed.']);

        $this->get(route('admin.games.challenges.edit', $challenge))
            ->assertRedirect()
            ->assertSessionHasErrors(['challenge' => 'A closed challenge cannot be edited. Its results are what the prizes were given on.']);

        $this->put(route('admin.games.challenges.update', $challenge), $this->challengeForm(['name' => 'Another Name']))
            ->assertSessionHasErrors('challenge');

        // Deleting is still possible, and only on purpose: by typing its address.
        $this->delete(route('admin.games.challenges.destroy', $challenge))->assertSessionHasErrors('confirm_delete');

        $challenge->refresh();

        $this->assertTrue($challenge->isClosed());
        $this->assertSame('Rally Challenge', $challenge->name);
        $this->assertSame(2, $challenge->rounds()->count());

        // Nothing on the page offers what would be refused.
        $this->get(route('admin.games.challenges.show', $challenge))
            ->assertOk()
            ->assertSee('Closed 12 Dec 2026, 11:20 am')
            ->assertDontSee('Close Challenge')
            ->assertDontSee('Move The End Later')
            ->assertDontSee('Open Challenge')
            ->assertDontSee('Right Now');
    }

    public function test_closing_is_logged_as_a_warning(): void
    {
        $challenge = $this->opened();

        $this->close($challenge);

        $line = ActivityLog::where('action', 'games.challenges.close')->firstOrFail();

        $this->assertSame('warn', $line->level);
        $this->assertSame(1, AuditLog::where('event', 'challenge.close')->count());
    }

    /* ---------------------------------------------------------------------
     | Editing a challenge that is already open
     * ------------------------------------------------------------------ */

    public function test_changing_the_round_length_before_anybody_has_played_rewrites_the_timetable(): void
    {
        $challenge = $this->opened();

        $this->put(route('admin.games.challenges.update', $challenge), $this->challengeForm(['round_minutes' => '30']))
            ->assertSessionHasNoErrors();

        $this->assertSame([
            [1, '02:00:00', '02:30:00', '02:27:00'],
            [2, '02:30:00', '03:00:00', '02:57:00'],
            [3, '03:00:00', '03:30:00', '03:27:00'],
            [4, '03:30:00', '04:00:00', '03:57:00'],
            [5, '04:00:00', '04:30:00', '04:27:00'],
            [6, '04:30:00', '05:00:00', '04:57:00'],
        ], $this->timetable($challenge));

        $this->assertSame(6, GameRoundSetup::count());
        $this->assertTrue($challenge->refresh()->isOpen());
    }

    public function test_changing_what_a_game_plays_before_anybody_has_played_rewrites_the_setups(): void
    {
        $challenge = $this->opened();
        $rally = $this->rally();

        $this->put(route('admin.games.challenges.update', $challenge), $this->challengeForm([
            'options' => [$rally->id => ['times' => ['night'], 'weathers' => ['fog']]],
        ]))->assertSessionHasNoErrors();

        $labels = GameRoundSetup::all()->map(fn (GameRoundSetup $setup) => $setup->setup['label'])->unique()->values()->all();

        $this->assertSame(['Rabung Angin · Night · Fog'], $labels);
        $this->assertSame(3, GameRoundSetup::count());
    }

    public function test_a_shorter_cut_off_changes_how_long_a_run_may_take(): void
    {
        $challenge = $this->opened();

        // 120 s of round left at the cut-off, less the 20 s kept clear: 100 s.
        $this->put(route('admin.games.challenges.update', $challenge), $this->challengeForm(['entry_cutoff_seconds' => '120']))
            ->assertSessionHasNoErrors();

        $this->assertSame([100000], GameRoundSetup::pluck('limit_value')->unique()->values()->all());
        $this->assertSame('02:58:00', $challenge->rounds()->first()->entries_close_at->format('H:i:s'));
    }

    public function test_a_change_that_does_not_touch_the_timetable_leaves_the_rounds_alone(): void
    {
        $challenge = $this->opened();
        $before = GameRound::pluck('id')->all();

        $this->put(route('admin.games.challenges.update', $challenge), $this->challengeForm([
            'name' => 'Rally Challenge, Hall B',
            'rules' => 'One run at a time.',
            'join_code' => 'HALLB',
        ]))->assertSessionHasNoErrors();

        $this->assertSame($before, GameRound::pluck('id')->all());
        $this->assertSame('Rally Challenge, Hall B', $challenge->refresh()->name);
    }

    public function test_editing_a_draft_writes_no_rounds(): void
    {
        $challenge = $this->draft();

        $this->put(route('admin.games.challenges.update', $challenge), $this->challengeForm(['round_minutes' => '30']))
            ->assertSessionHasNoErrors();

        $this->assertSame(0, GameRound::count());
    }

    /* ---------------------------------------------------------------------
     | The page
     * ------------------------------------------------------------------ */

    public function test_a_draft_shows_the_timetable_it_will_have(): void
    {
        $challenge = $this->draft();

        $this->get(route('admin.games.challenges.show', $challenge))
            ->assertOk()
            ->assertSee('Timetable Once Opened')
            ->assertSee('10:00 am – 11:00 am')
            ->assertSee('11:00 am – 12:00 pm')
            ->assertSee('12:00 pm – 1:00 pm')
            ->assertSee('10:57 am')
            ->assertSee('Chosen when opened')
            ->assertSee('Not opened')
            ->assertDontSee('Right Now')
            ->assertSee('Delete this draft');
    }

    public function test_before_the_window_the_page_says_when_round_one_begins(): void
    {
        $challenge = $this->opened();

        $this->get(route('admin.games.challenges.show', $challenge))
            ->assertOk()
            ->assertSee('Right Now')
            ->assertSee('The window has not started.')
            ->assertSee('Round 1 begins on 12 Dec 2026, 10:00 am.')
            ->assertSee('Rabung Angin · Day · Clear')
            ->assertSee('To come')
            ->assertDontSee('Being played')
            ->assertDontSee('Timetable Once Opened')
            ->assertDontSee('Delete this draft');
    }

    public function test_during_a_round_the_page_shows_which_one_and_when_it_ends(): void
    {
        $challenge = $this->opened();

        $this->at('11:20:00');

        $page = $this->get(route('admin.games.challenges.show', $challenge))->assertOk();

        $page->assertSeeInOrder(['Round', '2', 'of 3', 'Round Ends', '12:00 pm', 'New Runs', 'Open', 'Until 11:57 am'])
            ->assertSee('Settled')
            ->assertDontSee('Ended, being settled')
            ->assertSee('Being played')
            ->assertSee('To come');

        // The countdown is counted from the server's clock, not the browser's.
        $page->assertSee('data-countdown="' . $this->localTime('12:00:00')->getTimestamp() . '"', false)
            ->assertSee('data-now="' . $this->localTime('11:20:00')->getTimestamp() . '"', false);
    }

    public function test_after_the_cut_off_the_page_says_new_runs_are_closed_until_the_next_round(): void
    {
        $challenge = $this->opened();

        $this->at('11:58:00');

        $this->get(route('admin.games.challenges.show', $challenge))
            ->assertSeeInOrder(['New Runs', 'Closed', 'Open again at 12:00 pm']);

        $this->at('12:58:00');

        $this->get(route('admin.games.challenges.show', $challenge))
            ->assertSeeInOrder(['New Runs', 'Closed', 'This is the last round.']);
    }

    public function test_the_page_counts_the_players_of_each_round(): void
    {
        $challenge = $this->opened();
        $second = $challenge->rounds()->where('sequence', 2)->firstOrFail();

        $this->app->instance(AttemptLedger::class, new class($second->id) extends AttemptLedger
        {
            public function __construct(private readonly int $round) {}

            public function existFor(GameChallenge $challenge): bool
            {
                return true;
            }

            public function playersByRound(GameChallenge $challenge): array
            {
                return [$this->round => 17];
            }
        });

        $this->at('11:20:00');

        $this->get(route('admin.games.challenges.show', $challenge))
            ->assertSeeInOrder(['Players This Round', '17'])
            ->assertSee('Runs have been recorded. The start, round length, attempts, entry cut-off, games and points table are now fixed.');
    }

    public function test_the_list_says_where_each_running_challenge_is_in_its_day(): void
    {
        $challenge = $this->opened();

        $list = route('admin.games.challenges.index');

        $this->get($list)->assertSee('Window not started');

        $this->at('11:20:00');
        $this->get($list)->assertSee('Round 2 of 3');

        $this->at('13:00:20');
        $this->get($list)->assertSee('Window over, last round being settled');

        // Nobody closes it. Looking at the list after the last round can be
        // settled is what settles it, and a challenge with nothing left closes.
        $this->at('13:20:00');
        $this->get($list)->assertDontSee('Rally Challenge');
        $this->assertTrue($challenge->refresh()->isClosed());
        $this->get(route('admin.games.challenges.index', ['tab' => 'closed']))->assertSee('Rally Challenge');
    }

    /* ---------------------------------------------------------------------
     | Who may
     * ------------------------------------------------------------------ */

    public function test_a_marshal_reads_the_page_and_is_offered_nothing_that_changes_it(): void
    {
        $challenge = $this->opened();
        $draft = $this->draft(['name' => 'Second', 'slug' => 'second']);

        $this->actingAs($this->userWithRole('game-marshal'));

        $this->get(route('admin.games.challenges.show', $challenge))
            ->assertOk()
            ->assertSee('Right Now')
            ->assertDontSee('Pause')
            ->assertDontSee('Move The End Later')
            ->assertDontSee('Close Challenge')
            ->assertDontSee('Edit');

        $this->get(route('admin.games.challenges.show', $draft))
            ->assertOk()
            ->assertSee('Before It Can Be Opened')
            ->assertDontSee('Open Challenge')
            ->assertDontSee('Delete this draft');

        $this->post(route('admin.games.challenges.open', $draft))->assertForbidden();
        $this->post(route('admin.games.challenges.pause', $challenge))->assertForbidden();
        $this->post(route('admin.games.challenges.resume', $challenge))->assertForbidden();
        $this->post(route('admin.games.challenges.extend', $challenge), ['rounds' => '1'])->assertForbidden();
        $this->post(route('admin.games.challenges.close', $challenge), ['confirm' => $challenge->slug])->assertForbidden();

        $this->assertTrue($challenge->refresh()->isOpen());
        $this->assertTrue($draft->refresh()->isDraft());
    }

    public function test_nobody_signed_out_runs_a_challenge(): void
    {
        $challenge = $this->opened();

        auth()->logout();

        $this->post(route('admin.games.challenges.close', $challenge), ['confirm' => $challenge->slug])
            ->assertRedirect(route('admin.login'));

        $this->assertTrue($challenge->refresh()->isOpen());
    }

    /* ---------------------------------------------------------------------
     | The catalogue, while a challenge is being played
     * ------------------------------------------------------------------ */

    public function test_a_game_being_played_cannot_be_switched_off_in_the_catalogue(): void
    {
        $this->opened();

        $catalogue = route('admin.games.catalogue.index');
        $switchOff = fn () => $this->from($catalogue)->put(route('admin.games.catalogue.update', $this->rally()), ['is_active' => '0']);

        $switchOff()
            ->assertRedirect($catalogue)
            ->assertSessionHasErrors(['game' => 'Smart Rally is being played in a challenge that is open: Rally Challenge. Close it first, or let it finish.']);

        $this->assertTrue($this->rally()->is_active);

        // The refusal is on the screen, not only in the session.
        $this->get($catalogue)->assertOk();
        $this->from($catalogue)->followingRedirects()
            ->put(route('admin.games.catalogue.update', $this->rally()), ['is_active' => '0'])
            ->assertSee('Smart Rally is being played in a challenge that is open: Rally Challenge.');
    }

    public function test_paused_counts_as_being_played_and_closed_does_not(): void
    {
        $challenge = $this->opened();
        $switchOff = fn () => $this->put(route('admin.games.catalogue.update', $this->rally()), ['is_active' => '0']);

        $this->post(route('admin.games.challenges.pause', $challenge));

        $switchOff()->assertSessionHasErrors('game');
        $this->assertTrue($this->rally()->is_active);

        $this->close($challenge);

        $switchOff()->assertSessionHasNoErrors();
        $this->assertFalse($this->rally()->is_active);
    }

    public function test_the_refusal_names_every_challenge_the_game_is_in(): void
    {
        $this->opened();
        $this->opened(['name' => 'Evening Sprint', 'slug' => 'evening-sprint']);

        $this->put(route('admin.games.catalogue.update', $this->rally()), ['is_active' => '0'])
            ->assertSessionHasErrors(['game' => 'Smart Rally is being played in 2 challenges that are open: Evening Sprint, Rally Challenge. Close them first, or let them finish.']);
    }

    /* ---------------------------------------------------------------------
     | More than one at a time
     * ------------------------------------------------------------------ */

    public function test_two_challenges_run_side_by_side_each_with_its_own_rounds(): void
    {
        $morning = $this->opened();

        $sprint = $this->opened([
            'name' => 'Sprint',
            'slug' => 'sprint',
            'starts_at' => '2026-12-12T10:30',
            'ends_at' => '2026-12-12T12:00',
            'round_minutes' => '30',
            'attempts_per_round' => '5',
            'entry_cutoff_seconds' => '90',
        ]);

        $this->assertCount(3, $morning->rounds);
        $this->assertCount(3, $sprint->rounds);
        $this->assertSame(6, GameRound::count());
        $this->assertSame(6, GameRoundSetup::count());

        $this->assertSame([
            [1, '02:30:00', '03:00:00', '02:58:30'],
            [2, '03:00:00', '03:30:00', '03:28:30'],
            [3, '03:30:00', '04:00:00', '03:58:30'],
        ], $this->timetable($sprint));

        // Each challenge's own cut-off sets how long its runs may take.
        $limits = fn (GameChallenge $challenge) => GameRoundSetup::whereIn('game_round_id', $challenge->rounds()->pluck('id'))
            ->pluck('limit_value')->unique()->values()->all();

        $this->assertSame([160000], $limits($morning));
        $this->assertSame([70000], $limits($sprint));

        // 11:10: the second round of one, and the second of the other, on
        // different clocks.
        $this->at('11:10:00');

        $this->get(route('admin.games.challenges.index'))
            ->assertSeeInOrder(['Running Now', '2'])
            ->assertSee('Round 2 of 3');

        $this->get(route('admin.games.challenges.show', $morning))->assertSee('Until 11:57 am');
        $this->get(route('admin.games.challenges.show', $sprint))->assertSee('Until 11:28 am');
    }

    public function test_what_is_done_to_one_challenge_leaves_the_other_untouched(): void
    {
        $morning = $this->opened();
        $sprint = $this->opened(['name' => 'Sprint', 'slug' => 'sprint']);

        $before = $this->timetable($morning);
        $ids = $morning->rounds()->pluck('id')->all();

        $this->post(route('admin.games.challenges.extend', $sprint), ['rounds' => '2']);
        $this->post(route('admin.games.challenges.pause', $sprint));

        $this->at('11:20:00');
        $this->close($sprint)->assertSessionHasNoErrors();

        $morning->refresh();

        $this->assertTrue($morning->isOpen());
        $this->assertSame('2026-12-12 05:00:00', $morning->ends_at->toDateTimeString());
        $this->assertSame($before, $this->timetable($morning));
        $this->assertSame($ids, $morning->rounds()->pluck('id')->all());

        $this->assertTrue($sprint->refresh()->isClosed());
        $this->assertSame(2, $sprint->rounds()->count());
    }

    public function test_outgoing_mail_switched_off_later_does_not_reach_back_into_an_open_challenge(): void
    {
        $challenge = $this->opened();

        Setting::where('key', 'integration.email.mailer')->delete();
        MailSettings::flush();
        $this->switchGames(false);

        // The checklist is for opening. Once open, the state is what staff set.
        $this->get(route('admin.games.challenges.show', $challenge))
            ->assertOk()
            ->assertDontSee('Before It Can Be Opened');

        $this->assertTrue($challenge->refresh()->isOpen());
    }
}
