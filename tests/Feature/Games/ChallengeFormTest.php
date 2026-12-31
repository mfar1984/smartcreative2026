<?php

namespace Tests\Feature\Games;

use App\Models\ActivityLog;
use App\Models\AuditLog;
use App\Models\Game;
use App\Models\GameChallenge;
use App\Support\Games\AttemptLedger;
use App\Support\Games\GameSettings;

/**
 * Creating and editing a challenge.
 *
 * The form is where a day at the booth is decided, so most of what is tested
 * here is what it refuses: a window that would leave a short last round, an
 * address that is already a page, a cut-off too short for a run to finish, and
 * any change that would re-rank runs already recorded.
 */
class ChallengeFormTest extends GamesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->atNineInTheMorning();
    }

    /** Stand in for the phase that records runs: say this challenge has some. */
    private function pretendRunsWereRecorded(): void
    {
        $this->app->instance(AttemptLedger::class, new class extends AttemptLedger
        {
            public function existFor(GameChallenge $challenge): bool
            {
                return true;
            }
        });
    }

    /* ---------------------------------------------------------------------
     | Creating
     * ------------------------------------------------------------------ */

    public function test_the_new_challenge_form_opens_with_the_modules_defaults(): void
    {
        GameSettings::put('round_minutes', '30');
        GameSettings::put('attempts_per_round', '5');
        GameSettings::flush();

        $this->actingAs($this->superAdmin())
            ->get(route('admin.games.challenges.create'))
            ->assertOk()
            ->assertSee('New Challenge')
            ->assertSee('name="round_minutes"', false)
            ->assertSee('value="30"', false)
            ->assertSee('value="5"', false)
            // What the rally game asks for, drawn by the form without knowing it.
            ->assertSee('Time Of Day')
            ->assertSee('Weather');
    }

    public function test_a_challenge_is_saved_as_a_draft_with_everything_the_form_held(): void
    {
        $challenge = $this->draft();

        $this->assertSame(GameChallenge::STATUS_DRAFT, $challenge->status);
        $this->assertSame('Rally Challenge', $challenge->name);
        $this->assertSame(60, $challenge->round_minutes);
        $this->assertSame(3, $challenge->attempts_per_round);
        $this->assertSame(180, $challenge->entry_cutoff_seconds);
        $this->assertSame('both', $challenge->prize_mode);
        $this->assertSame([1 => 25, 2 => 18, 3 => 15, 4 => 12, 5 => 10], $challenge->points_table);
        $this->assertSame(['round' => ['RM50 voucher'], 'overall' => ['Headset', 'Mouse', 'Mousepad']], $challenge->prize_labels);
        $this->assertTrue($challenge->one_round_prize_per_player);
        $this->assertSame('BOOTH1', $challenge->join_code);
        $this->assertSame($this->admin->id, $challenge->created_by);
        $this->assertSame(3, $challenge->roundCount());

        $this->assertSame(['rally'], $challenge->games->pluck('slug')->all());
        $this->assertSame(['times' => ['day'], 'weathers' => ['clear']], $challenge->games->first()->pivot->options);

        // Nothing is on the timetable until it is opened.
        $this->assertSame(0, $challenge->rounds()->count());

        $this->assertTrue(ActivityLog::where('action', 'games.challenges.create')->exists());
        $this->assertTrue(AuditLog::where('event', 'challenge.created')->exists());
    }

    public function test_times_are_typed_on_the_office_clock_and_stored_as_utc(): void
    {
        $challenge = $this->draft();

        // 10:00 in Kuala Lumpur is 02:00 UTC.
        $this->assertSame('2026-12-12 02:00:00', $challenge->starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-12 05:00:00', $challenge->ends_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-12 02:00:00', $challenge->getRawOriginal('starts_at'));

        // And read back on the office clock.
        $this->get(route('admin.games.challenges.edit', $challenge))
            ->assertOk()
            ->assertSee('value="2026-12-12T10:00"', false)
            ->assertSee('value="2026-12-12T13:00"', false);
    }

    public function test_the_modules_defaults_are_copied_into_the_challenge_and_not_followed(): void
    {
        GameSettings::put('time_tolerance_ms', '2500');
        GameSettings::flush();

        $challenge = $this->draft();

        $this->assertSame('2500', $challenge->settings['time_tolerance_ms']);

        // Somebody changes the default afterwards.
        GameSettings::put('time_tolerance_ms', '9000');
        GameSettings::flush();

        $this->assertSame('2500', $challenge->refresh()->settings['time_tolerance_ms']);
    }

    public function test_an_address_left_blank_is_made_from_the_name(): void
    {
        $challenge = $this->draft(['name' => 'Borneo Fest — Rally!', 'slug' => '']);

        $this->assertSame('borneo-fest-rally', $challenge->slug);
    }

    /* ---------------------------------------------------------------------
     | What the form refuses
     * ------------------------------------------------------------------ */

    public function test_a_window_that_is_not_whole_rounds_is_refused_and_says_how_long_the_last_would_be(): void
    {
        $this->actingAs($this->superAdmin());

        $response = $this->post(route('admin.games.challenges.store'), $this->challengeForm(['ends_at' => '2026-12-12T13:20']));

        $response->assertSessionHasErrors('ends_at');

        $message = session('errors')->first('ends_at');

        $this->assertStringContainsString('3 rounds of 60 minutes', $message);
        $this->assertStringContainsString('a last round of only 20', $message);
        // And the two ends that would work, on the office clock.
        $this->assertStringContainsString('1:00 pm', $message);
        $this->assertStringContainsString('2:00 pm', $message);

        $this->assertSame(0, GameChallenge::count());
    }

    public function test_a_window_shorter_than_one_round_is_refused(): void
    {
        $this->actingAs($this->superAdmin());

        $this->post(route('admin.games.challenges.store'), $this->challengeForm(['ends_at' => '2026-12-12T10:40']))
            ->assertSessionHasErrors('ends_at');

        $this->assertStringContainsString('shorter than one round', session('errors')->first('ends_at'));
    }

    public function test_an_end_before_the_start_is_refused(): void
    {
        $this->actingAs($this->superAdmin());

        $this->post(route('admin.games.challenges.store'), $this->challengeForm(['ends_at' => '2026-12-12T09:00']))
            ->assertSessionHasErrors('ends_at');
    }

    public function test_round_length_and_attempts_are_held_to_their_limits(): void
    {
        $this->actingAs($this->superAdmin());

        foreach ([['round_minutes' => '10'], ['round_minutes' => '300'], ['attempts_per_round' => '0'], ['attempts_per_round' => '21']] as $bad) {
            $this->post(route('admin.games.challenges.store'), $this->challengeForm($bad))
                ->assertSessionHasErrors(array_key_first($bad));
        }

        // The edges themselves are allowed: fifteen minutes, twenty attempts.
        $this->post(route('admin.games.challenges.store'), $this->challengeForm([
            'round_minutes' => '15',
            'attempts_per_round' => '20',
        ]))->assertSessionHasNoErrors();

        $this->assertSame(12, GameChallenge::firstOrFail()->roundCount());
    }

    public function test_an_entry_cut_off_under_a_minute_is_refused(): void
    {
        $this->actingAs($this->superAdmin());

        $this->post(route('admin.games.challenges.store'), $this->challengeForm(['entry_cutoff_seconds' => '45']))
            ->assertSessionHasErrors('entry_cutoff_seconds');
    }

    public function test_a_cut_off_as_long_as_the_round_itself_is_refused(): void
    {
        $this->actingAs($this->superAdmin());

        $this->post(route('admin.games.challenges.store'), $this->challengeForm([
            'round_minutes' => '15',
            'entry_cutoff_seconds' => '900',
        ]))->assertSessionHasErrors('entry_cutoff_seconds');
    }

    public function test_the_form_says_what_the_cut_off_costs_a_short_round(): void
    {
        $challenge = $this->draft(['round_minutes' => '15']);

        // 180 seconds of a 900 second round.
        $this->get(route('admin.games.challenges.edit', $challenge))
            ->assertOk()
            ->assertSee('20% of every round');
    }

    public function test_an_address_that_is_already_a_games_page_is_refused(): void
    {
        $this->actingAs($this->superAdmin());

        foreach (GameChallenge::RESERVED_SLUGS as $slug) {
            $this->post(route('admin.games.challenges.store'), $this->challengeForm(['slug' => $slug]))
                ->assertSessionHasErrors('slug');
        }

        $this->assertSame(['hall-of-fame', 'join', 'verify', 'me', 'logout', 'attempts', 'open', 'chess', 'quiz', 'words'], GameChallenge::RESERVED_SLUGS);
        $this->assertSame(0, GameChallenge::count());
    }

    public function test_an_address_with_anything_but_small_letters_digits_and_hyphens_is_refused(): void
    {
        $this->actingAs($this->superAdmin());

        foreach (['Rally Fest', 'rally_fest', 'rally/fest', '-rally', 'rally--fest'] as $slug) {
            $this->post(route('admin.games.challenges.store'), $this->challengeForm(['slug' => $slug]))
                ->assertSessionHasErrors('slug');
        }
    }

    public function test_two_challenges_cannot_share_an_address(): void
    {
        $this->draft();

        $this->post(route('admin.games.challenges.store'), $this->challengeForm(['name' => 'Another']))
            ->assertSessionHasErrors('slug');
    }

    public function test_a_points_table_that_rises_is_refused(): void
    {
        $this->actingAs($this->superAdmin());

        $this->post(route('admin.games.challenges.store'), $this->challengeForm(['points_table' => '10, 15, 5']))
            ->assertSessionHasErrors('points_table');
    }

    public function test_a_game_switched_off_in_the_catalogue_cannot_be_added(): void
    {
        $this->rally()->update(['is_active' => false]);
        $this->actingAs($this->superAdmin());

        $this->post(route('admin.games.challenges.store'), $this->challengeForm())
            ->assertSessionHasErrors('games');
    }

    public function test_a_games_own_options_are_checked_against_what_that_game_offers(): void
    {
        $rally = $this->rally();
        $this->actingAs($this->superAdmin());

        // Nothing ticked under Weather.
        $this->post(route('admin.games.challenges.store'), $this->challengeForm([
            'options' => [$rally->id => ['times' => ['day', 'night']]],
        ]))->assertSessionHasErrors("options.{$rally->id}.weathers");

        // Something the game has never heard of is dropped, not stored.
        $this->post(route('admin.games.challenges.store'), $this->challengeForm([
            'options' => [$rally->id => ['times' => ['night', 'noon'], 'weathers' => ['snow'], 'cheat' => ['on']]],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(
            ['times' => ['night'], 'weathers' => ['snow']],
            GameChallenge::firstOrFail()->games->first()->pivot->options,
        );
    }

    public function test_a_challenge_plays_one_game(): void
    {
        $this->actingAs($this->superAdmin());
        $rally = $this->rally();
        $puzzle = Game::where('slug', 'puzzle')->firstOrFail();

        $this->post(route('admin.games.challenges.store'), $this->challengeForm([
            'games' => [$rally->id, $puzzle->id],
        ]))->assertSessionHasErrors(['games' => 'Choose one game. A challenge plays a single game.']);

        $this->assertSame(0, GameChallenge::count());
    }

    public function test_the_game_is_chosen_first_and_only_its_settings_are_shown(): void
    {
        $rally = $this->rally();

        $page = $this->actingAs($this->superAdmin())
            ->get(route('admin.games.challenges.create'))
            ->assertOk()
            ->assertSeeInOrder(['Choose A Game', 'Game Settings', 'What It Is'])
            ->assertSee('type="radio" id="game-' . $rally->id . '" name="games[]"', false)
            ->assertSee('Choose a game above to see its settings.');

        // Nothing is chosen yet, so no game's settings are shown or posted.
        $this->assertMatchesRegularExpression(
            '/<fieldset id="game-options-' . $rally->id . '"[^>]*hidden disabled/',
            $page->getContent(),
        );

        // Editing, the game already on the challenge is chosen and its settings are open.
        $challenge = $this->draft();

        $edit = $this->get(route('admin.games.challenges.edit', $challenge))->assertOk();

        $this->assertMatchesRegularExpression('/id="game-' . $rally->id . '" name="games\[\]" value="' . $rally->id . '"\s+checked/', $edit->getContent());
        $this->assertDoesNotMatchRegularExpression('/<fieldset id="game-options-' . $rally->id . '"[^>]*hidden/', $edit->getContent());
    }

    public function test_a_draft_may_be_saved_with_no_game_and_no_rules_yet(): void
    {
        $challenge = $this->draft(['games' => [], 'options' => [], 'rules' => '']);

        $this->assertSame(0, $challenge->games()->count());
        $this->assertNull($challenge->rules);
    }

    /* ---------------------------------------------------------------------
     | Editing
     * ------------------------------------------------------------------ */

    public function test_a_draft_can_be_changed_freely(): void
    {
        $challenge = $this->draft();

        $this->put(route('admin.games.challenges.update', $challenge), $this->challengeForm([
            'name' => 'Renamed',
            'slug' => 'renamed',
            'starts_at' => '2026-12-12T14:00',
            'ends_at' => '2026-12-12T16:00',
            'round_minutes' => '30',
            'attempts_per_round' => '5',
        ]))->assertRedirect(route('admin.games.challenges.show', $challenge));

        $challenge->refresh();

        $this->assertSame('Renamed', $challenge->name);
        $this->assertSame('renamed', $challenge->slug);
        $this->assertSame(4, $challenge->roundCount());
        $this->assertSame(5, $challenge->attempts_per_round);
        $this->assertTrue(AuditLog::where('event', 'challenge.updated')->exists());
    }

    public function test_once_runs_are_recorded_the_fields_that_decide_a_ranking_are_refused_each_with_its_reason(): void
    {
        $challenge = $this->opened();

        $this->pretendRunsWereRecorded();

        $changes = [
            'starts_at' => '2026-12-12T11:00',
            'round_minutes' => '30',
            'attempts_per_round' => '9',
            'entry_cutoff_seconds' => '120',
            'points_table' => '100, 50',
        ];

        foreach ($changes as $field => $value) {
            $this->put(route('admin.games.challenges.update', $challenge), $this->challengeForm([$field => $value]))
                ->assertSessionHasErrors($field);

            $this->assertStringContainsString('Runs have been recorded', session('errors')->first($field));
        }

        $challenge->refresh();

        $this->assertSame('2026-12-12 02:00:00', $challenge->starts_at->format('Y-m-d H:i:s'));
        $this->assertSame(60, $challenge->round_minutes);
        $this->assertSame(3, $challenge->attempts_per_round);
        $this->assertSame(180, $challenge->entry_cutoff_seconds);
        $this->assertSame(25, $challenge->pointsFor(1));
    }

    public function test_once_runs_are_recorded_the_games_and_their_options_are_refused(): void
    {
        $challenge = $this->opened();
        $rally = $this->rally();

        $this->pretendRunsWereRecorded();

        $this->put(route('admin.games.challenges.update', $challenge), $this->challengeForm([
            'options' => [$rally->id => ['times' => ['night'], 'weathers' => ['snow']]],
        ]))->assertSessionHasErrors('games');

        $this->put(route('admin.games.challenges.update', $challenge), $this->challengeForm(['games' => []]))
            ->assertSessionHasErrors('games');

        $this->assertSame(['times' => ['day'], 'weathers' => ['clear']], $challenge->refresh()->games->first()->pivot->options);
    }

    public function test_once_runs_are_recorded_the_end_is_pointed_at_extend(): void
    {
        $challenge = $this->opened();

        $this->pretendRunsWereRecorded();

        $this->put(route('admin.games.challenges.update', $challenge), $this->challengeForm(['ends_at' => '2026-12-12T15:00']))
            ->assertSessionHasErrors('ends_at');

        $this->assertStringContainsString('Extend', session('errors')->first('ends_at'));
    }

    public function test_what_is_not_locked_can_still_be_changed_after_runs_are_recorded(): void
    {
        $challenge = $this->opened();

        $this->pretendRunsWereRecorded();

        // The form as it is drawn once locked: the fixed fields are not on it.
        $form = collect($this->challengeForm(['name' => 'Rally Challenge (Day Two)', 'rules' => 'New wording.', 'round_prize_places' => '2']))
            ->except(['starts_at', 'ends_at', 'round_minutes', 'attempts_per_round', 'entry_cutoff_seconds', 'points_table', 'games', 'options'])
            ->all();

        $this->put(route('admin.games.challenges.update', $challenge), $form)->assertSessionHasNoErrors();

        $challenge->refresh();

        $this->assertSame('Rally Challenge (Day Two)', $challenge->name);
        $this->assertSame('New wording.', $challenge->rules);
        $this->assertSame(2, $challenge->round_prize_places);

        // And nothing that was locked moved, nor did the timetable.
        $this->assertSame(60, $challenge->round_minutes);
        $this->assertSame(['rally'], $challenge->games->pluck('slug')->all());
        $this->assertSame(3, $challenge->rounds()->count());
    }

    public function test_the_locked_form_shows_the_fixed_fields_as_text_and_says_why(): void
    {
        $challenge = $this->opened();

        $this->pretendRunsWereRecorded();

        $this->get(route('admin.games.challenges.edit', $challenge))
            ->assertOk()
            ->assertSee('Runs have been recorded')
            ->assertDontSee('name="round_minutes"', false)
            ->assertDontSee('name="starts_at"', false)
            ->assertDontSee('name="games[]"', false)
            ->assertSee('name="rules"', false);
    }

    public function test_the_address_is_fixed_from_the_moment_the_challenge_is_opened(): void
    {
        $challenge = $this->opened();

        $this->put(route('admin.games.challenges.update', $challenge), $this->challengeForm(['slug' => 'somewhere-else']))
            ->assertSessionHasErrors('slug');

        $this->assertSame('rally-challenge', $challenge->refresh()->slug);
    }

    /* ---------------------------------------------------------------------
     | Who may
     * ------------------------------------------------------------------ */

    public function test_viewing_challenges_does_not_allow_creating_or_editing_them(): void
    {
        $challenge = $this->draft();

        // A game marshal views challenges and runs nothing.
        $this->actingAs($this->userWithRole('game-marshal'));

        $this->get(route('admin.games.challenges.show', $challenge))->assertOk()->assertDontSee('Open Challenge');
        $this->get(route('admin.games.challenges.create'))->assertForbidden();
        $this->post(route('admin.games.challenges.store'), $this->challengeForm(['slug' => 'second']))->assertForbidden();
        $this->get(route('admin.games.challenges.edit', $challenge))->assertForbidden();
        $this->put(route('admin.games.challenges.update', $challenge), $this->challengeForm())->assertForbidden();
        $this->delete(route('admin.games.challenges.destroy', $challenge))->assertForbidden();

        foreach (['open', 'pause', 'resume', 'extend', 'close'] as $action) {
            $this->post(route('admin.games.challenges.' . $action, $challenge))->assertForbidden();
        }

        $this->assertSame(1, GameChallenge::count());
    }

    public function test_a_draft_is_deleted_at_a_click_and_an_opened_challenge_only_by_typing_its_address(): void
    {
        $draft = $this->draft(['slug' => 'throwaway']);

        $this->delete(route('admin.games.challenges.destroy', $draft))
            ->assertRedirect(route('admin.games.challenges.index', ['tab' => 'draft']));

        $this->assertNull(GameChallenge::find($draft->id));
        $this->assertTrue(Game::where('slug', 'rally')->exists());
        $this->assertSame('warn', ActivityLog::where('action', 'games.challenges.delete')->firstOrFail()->level);

        $open = $this->opened();

        // Opened, so it may have been played: not at a click.
        $this->delete(route('admin.games.challenges.destroy', $open))->assertSessionHasErrors('confirm_delete');
        $this->delete(route('admin.games.challenges.destroy', $open), ['confirm_delete' => 'something-else'])
            ->assertSessionHasErrors('confirm_delete');

        $this->assertNotNull(GameChallenge::find($open->id));

        $this->delete(route('admin.games.challenges.destroy', $open), ['confirm_delete' => $open->slug])
            ->assertRedirect(route('admin.games.challenges.index'))
            ->assertSessionHasNoErrors();

        $this->assertNull(GameChallenge::find($open->id));
    }

    public function test_the_list_files_each_challenge_under_its_tab(): void
    {
        $this->draft(['name' => 'Still Being Set Up', 'slug' => 'draft-one']);
        $this->opened(['name' => 'On The Day', 'slug' => 'open-one']);

        $this->get(route('admin.games.challenges.index'))
            ->assertOk()
            ->assertSee('On The Day')
            ->assertDontSee('Still Being Set Up');

        $this->get(route('admin.games.challenges.index', ['tab' => 'draft']))
            ->assertOk()
            ->assertSee('Still Being Set Up')
            ->assertDontSee('On The Day');

        $this->get(route('admin.games.challenges.index', ['tab' => 'closed']))
            ->assertOk()
            ->assertSee('No closed challenges');
    }
}
