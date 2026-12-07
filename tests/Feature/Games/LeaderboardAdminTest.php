<?php

namespace Tests\Feature\Games;

use App\Models\ActivityLog;
use App\Models\AuditLog;
use App\Models\GameAttempt;
use App\Models\GameChallenge;
use App\Models\GamePlayer;
use App\Models\GameRoundResult;
use App\Models\Role;
use App\Support\Games\VerdictReasons;
use Carbon\CarbonImmutable;

/**
 * The staff Leaderboard screen: choosing a challenge, reading a round and the
 * totals, exporting them, and striking a result out or putting it back.
 *
 * Three permissions divide it. Reading a board is one, taking it away as a file
 * is another, and deciding that a result does not count is a third: the marshal
 * at the booth reads results, and does not rule on them.
 *
 * Every challenge here runs 10:00 to 13:00 in three rounds of an hour, pays
 * 25, 18, 15, 12, 10 and gives one point for taking part.
 */
class LeaderboardAdminTest extends GamesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->atNineInTheMorning();
    }

    private function board(GameChallenge $challenge, array $query = [])
    {
        return $this->get(route('admin.games.leaderboard.index', ['challenge' => $challenge->id] + $query));
    }

    /** @return array<int, GamePlayer> */
    private function players(string ...$names): array
    {
        return array_map(fn (string $name) => $this->player(['display_name' => $name]), $names);
    }

    /** Round 1 with three results in it, and the clock at twenty past ten. */
    private function playedRound(): array
    {
        $challenge = $this->opened();
        [$aina, $badrul, $chong] = $this->players('Aina', 'Badrul', 'Chong');

        $runs = [
            'aina' => $this->recordRun($challenge, $aina, 1, 78165, '10:10:00'),
            'aina2' => $this->recordRun($challenge, $aina, 1, 88000, '10:15:00'),
            'badrul' => $this->recordRun($challenge, $badrul, 1, 80250, '10:11:00', ['verdict' => 'flagged', 'verdict_reasons' => ['clock_gap']]),
            'chong' => $this->recordRun($challenge, $chong, 1, 83000, '10:12:00'),
        ];

        $this->clockTo('10:20:00');

        return [$challenge, $runs, compact('aina', 'badrul', 'chong')];
    }

    /** The stored board of round 1 as [place, name, result, points]. */
    private function stored(GameChallenge $challenge, int $round = 1): array
    {
        return GameRoundResult::query()
            ->where('game_round_id', $challenge->rounds()->where('sequence', $round)->value('id'))
            ->with('player')
            ->orderBy('rank')
            ->get()
            ->map(fn (GameRoundResult $row) => [$row->rank, $row->player->display_name, $row->best_value, $row->points])
            ->all();
    }

    /* ---------------------------------------------------------------------
     | Which challenge
     * ------------------------------------------------------------------ */

    public function test_with_no_challenge_opened_the_screen_says_there_is_nothing_yet(): void
    {
        $this->makeEverythingReady();
        $this->draft();

        // A draft has no board, and is not offered.
        $this->get(route('admin.games.leaderboard.index'))
            ->assertOk()
            ->assertSee('None chosen')
            ->assertSee('No results yet')
            ->assertDontSee('Choose A Challenge')
            ->assertDontSee('Rally Challenge');
    }

    public function test_with_one_challenge_running_it_is_the_one_shown_and_named(): void
    {
        $challenge = $this->opened();

        $this->get(route('admin.games.leaderboard.index'))
            ->assertRedirect(route('admin.games.leaderboard.index', ['challenge' => $challenge->id]));

        $this->board($challenge)
            ->assertOk()
            ->assertSeeInOrder(['Challenge On Screen', 'Rally Challenge', 'Open', 'Change To'])
            ->assertSee('Open the challenge');
    }

    public function test_with_two_running_none_is_shown_until_one_is_chosen(): void
    {
        $this->opened();
        $this->opened(['name' => 'Second Rally', 'slug' => 'second-rally']);

        $this->get(route('admin.games.leaderboard.index'))
            ->assertOk()
            ->assertSee('None chosen')
            ->assertSee('Choose a challenge')
            ->assertSeeInOrder(['Choose A Challenge', 'Open now', 'Rally Challenge'])
            ->assertSee('Second Rally')

            // No board of either.
            ->assertDontSee('Round 1 ·');
    }

    public function test_a_challenge_that_does_not_exist_or_is_a_draft_has_no_board(): void
    {
        $this->makeEverythingReady();
        $draft = $this->draft();

        foreach ([$draft->id, 9999, 'abc'] as $asked) {
            $this->get(route('admin.games.leaderboard.index', ['challenge' => $asked]))
                ->assertOk()
                ->assertSee('That challenge has no board')
                ->assertDontSee('Round 1 ·');
        }
    }

    public function test_a_closed_challenge_keeps_its_boards(): void
    {
        [$challenge] = $this->playedRound();

        $this->post(route('admin.games.challenges.close', $challenge), ['confirm' => $challenge->slug]);

        // No longer the only one running, so it has to be chosen.
        $this->get(route('admin.games.leaderboard.index'))
            ->assertOk()
            ->assertSee('Choose a challenge')
            ->assertSeeInOrder(['Closed', 'Rally Challenge']);

        $this->board($challenge)
            ->assertOk()
            ->assertSeeInOrder(['Rally Challenge', 'Closed'])
            ->assertSee('Round 1 is settled.')
            ->assertSeeInOrder(['Aina', '1:18.165', 'Badrul', '1:20.250', 'Chong', '1:23.000']);
    }

    /* ---------------------------------------------------------------------
     | One round
     * ------------------------------------------------------------------ */

    public function test_the_round_being_played_is_shown_live_in_finishing_order(): void
    {
        [$challenge] = $this->playedRound();

        $page = $this->board($challenge)->assertOk();

        $page->assertSee('Round 1 is being played.')
            ->assertSee('It ends at 11:00 am; new runs can start until 10:57 am.')
            ->assertSee('points are awarded only when the round is settled')
            ->assertSeeInOrder(['Round 1 · Smart Rally', '3 players', '1 flagged'])
            ->assertSeeInOrder([
                'Aina', '1:18.165', 'at 10:10:00 am', '2', 'of 3', 'Accepted',
                'Badrul', '1:20.250', '1', 'of 3', 'Flagged', VerdictReasons::label('clock_gap'),
                'Chong', '1:23.000', 'Accepted',
            ])
            ->assertSee('Awarded when the round is settled')

            // Sector times, as the game writes a time.
            ->assertSee('0:15.633')

            // Her slower run is not a line of its own.
            ->assertDontSee('1:28.000');

        // No address is ever on a board.
        $page->assertDontSee('@example.test');
    }

    public function test_a_settled_round_shows_its_points_and_says_it_no_longer_moves(): void
    {
        [$challenge] = $this->playedRound();

        $this->clockTo('11:05:00');

        // Round 2 is being played, so that is what opens; round 1 is asked for.
        $this->board($challenge)->assertSee('Round 2 is being played.');

        $this->board($challenge, ['round' => 1])
            ->assertOk()
            ->assertSee('Round 1 is settled.')
            ->assertSee('It ran from 10:00 am to 11:00 am and was settled at 11:05:00 am.')
            ->assertSeeInOrder(['Aina', '1:18.165', '26', 'Badrul', '1:20.250', '19', 'Chong', '1:23.000', '16'])
            ->assertDontSee('Awarded when the round is settled');
    }

    public function test_each_round_is_offered_with_where_it_stands(): void
    {
        [$challenge] = $this->playedRound();

        $this->clockTo('11:05:00');

        $this->board($challenge)
            ->assertSeeInOrder(['Round 1', 'Settled', 'Round 2', 'Now', 'Round 3', 'To come']);

        // A round that has not started has a board with nobody on it.
        $this->board($challenge, ['round' => 3])
            ->assertSee('Round 3 has not started.')
            ->assertSee('It begins at 12:00 pm.')
            ->assertSee('Nobody has a result in this round yet');

        // A round that is not on the timetable falls back to the one being played.
        $this->board($challenge, ['round' => 99])->assertSee('Round 2 is being played.');
    }

    public function test_a_round_that_has_just_ended_says_it_is_about_to_be_settled(): void
    {
        [$challenge] = $this->playedRound();

        $this->clockTo('11:00:10');

        $this->board($challenge, ['round' => 1])
            ->assertSee('Round 1 has ended and is about to be settled.')
            ->assertSee('Awarded when the round is settled');

        $this->assertSame(0, GameRoundResult::count());
    }

    public function test_the_flagged_results_can_be_looked_at_on_their_own(): void
    {
        [$challenge] = $this->playedRound();

        $this->board($challenge)->assertSee('Flagged Only')->assertDontSee('Show Everyone');

        // Their places are the places they hold on the whole board.
        $this->board($challenge, ['only' => 'flagged'])
            ->assertOk()
            ->assertSee('Show Everyone')
            ->assertSee('Badrul')
            ->assertDontSee('1:18.165')
            ->assertDontSee('1:23.000');
    }

    public function test_a_board_with_nothing_flagged_offers_no_filter_and_says_so_if_asked(): void
    {
        $challenge = $this->opened();
        [$aina] = $this->players('Aina');

        $this->recordRun($challenge, $aina, 1, 80000, '10:10:00');
        $this->clockTo('10:20:00');

        $this->board($challenge)->assertDontSee('Flagged Only');
        $this->board($challenge, ['only' => 'flagged'])->assertSee('No flagged result on this board');
    }

    public function test_a_hidden_player_is_ranked_and_marked_and_a_banned_one_is_not_ranked(): void
    {
        [$challenge, , $players] = $this->playedRound();

        $players['badrul']->forceFill(['is_hidden' => true])->save();
        $players['chong']->forceFill(['banned_at' => now(), 'banned_reason' => 'x'])->save();

        $this->board($challenge)
            ->assertSeeInOrder(['Aina', 'Badrul', 'Hidden from public screens'])
            ->assertSeeInOrder(['Round 1 · Smart Rally', '2 players'])
            ->assertDontSee('1:23.000');
    }

    /* ---------------------------------------------------------------------
     | The totals
     * ------------------------------------------------------------------ */

    public function test_the_cumulative_tab_adds_up_settled_rounds_and_says_which_is_left_out(): void
    {
        [$challenge, , $players] = $this->playedRound();

        $this->recordRun($challenge, $players['chong'], 2, 70000, '11:02:00');
        $this->clockTo('11:05:00');

        $this->board($challenge, ['tab' => 'cumulative'])
            ->assertOk()
            ->assertSeeInOrder(['Challenge On Screen', 'Rally Challenge'])
            ->assertSee('1 of 3 rounds settled and included.')
            ->assertSee('Round 2 is being played and is not included yet')
            ->assertSeeInOrder(['Aina', '26', 'Badrul', '19', 'Chong', '16'])
            ->assertSee('3 players.');
    }

    public function test_before_any_round_is_settled_the_cumulative_tab_says_why_it_is_empty(): void
    {
        [$challenge] = $this->playedRound();

        $this->board($challenge, ['tab' => 'cumulative'])
            ->assertSee('0 of 3 rounds settled and included.')
            ->assertSee('Round 1 is being played and is not included yet')
            ->assertSee('No points yet')
            ->assertDontSee('Export CSV');
    }

    /* ---------------------------------------------------------------------
     | Export
     * ------------------------------------------------------------------ */

    public function test_a_round_is_exported_as_it_stands_without_any_address(): void
    {
        [$challenge] = $this->playedRound();

        $this->clockTo('11:05:00');

        $response = $this->get(route('admin.games.leaderboard.export', ['challenge' => $challenge->id, 'round' => 1]))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertDownload('rally-challenge-round-1-2026-12-12.csv');

        $lines = array_map('str_getcsv', explode("\n", trim(substr($response->streamedContent(), 3))));

        $this->assertSame(['Place', 'Player', 'Player ID', 'Result', 'Result (Raw)', 'Points', 'Verdict', 'Runs Started', 'Achieved At', 'Board'], $lines[0]);
        $this->assertSame(['1', 'Aina', '1', '1:18.165', '78165', '26', 'accepted', '2', '2026-12-12 10:10:00', 'settled'], $lines[1]);
        $this->assertSame(['2', 'Badrul', '2', '1:20.250', '80250', '19', 'flagged', '1', '2026-12-12 10:11:00', 'settled'], $lines[2]);
        $this->assertCount(4, $lines);

        $this->assertStringNotContainsString('@', $response->streamedContent());

        $line = ActivityLog::where('action', 'games.leaderboard.export')->firstOrFail();

        $this->assertSame('Exported the board of round 1 of "Rally Challenge" (3 players).', $line->description);
    }

    public function test_the_totals_are_exported_too(): void
    {
        [$challenge] = $this->playedRound();

        $this->clockTo('11:05:00');

        $response = $this->get(route('admin.games.leaderboard.export', ['challenge' => $challenge->id, 'tab' => 'cumulative']))
            ->assertOk()
            ->assertDownload('rally-challenge-cumulative-2026-12-12.csv');

        $lines = array_map('str_getcsv', explode("\n", trim(substr($response->streamedContent(), 3))));

        $this->assertSame(['Place', 'Player', 'Player ID', 'Points', 'Rounds Won', 'Rounds Played', 'Best Place', 'Reached At'], $lines[0]);
        $this->assertSame(['1', 'Aina', '1', '26', '1', '1', '1', '2026-12-12 10:10:00'], $lines[1]);
        $this->assertCount(4, $lines);
    }

    public function test_the_file_is_dated_by_the_office_clock(): void
    {
        [$challenge] = $this->playedRound();

        // Eight in the evening in UTC is already the next morning in the office.
        $this->travelTo(CarbonImmutable::parse('2026-12-12 20:00:00', 'UTC'));
        $this->withSession(['last_activity_at' => now()->timestamp]);

        $this->get(route('admin.games.leaderboard.export', ['challenge' => $challenge->id, 'tab' => 'cumulative']))
            ->assertOk()
            ->assertDownload('rally-challenge-cumulative-2026-12-13.csv');
    }

    public function test_a_name_a_spreadsheet_would_run_is_exported_as_text(): void
    {
        $challenge = $this->opened();
        $player = $this->player(['display_name' => 'ok']);
        $player->forceFill(['display_name' => '=HYPERLINK("x")'])->save();

        $this->recordRun($challenge, $player, 1, 80000, '10:10:00');
        $this->clockTo('10:20:00');

        $content = $this->get(route('admin.games.leaderboard.export', ['challenge' => $challenge->id]))->streamedContent();

        $this->assertStringContainsString("'=HYPERLINK", $content);
        $this->assertStringContainsString(',live', $content);
    }

    public function test_an_export_needs_a_challenge(): void
    {
        $this->opened();

        $this->get(route('admin.games.leaderboard.export'))
            ->assertRedirect(route('admin.games.leaderboard.index'))
            ->assertSessionHasErrors(['challenge' => 'Choose a challenge before exporting its board.']);
    }

    /* ---------------------------------------------------------------------
     | Striking a result out
     * ------------------------------------------------------------------ */

    public function test_voiding_needs_a_reason(): void
    {
        [$challenge, $runs] = $this->playedRound();

        $this->post(route('admin.games.results.void', $runs['aina']), ['reason' => ''])
            ->assertSessionHasErrors(['reason' => 'Say why. Whoever asks about this result next week will need to know.']);

        $this->post(route('admin.games.results.void', $runs['aina']), ['reason' => 'x'])
            ->assertSessionHasErrors('reason');

        $this->assertNull($runs['aina']->refresh()->voided_at);
    }

    public function test_in_a_round_being_played_a_voided_result_gives_way_to_the_players_next_best(): void
    {
        [$challenge, $runs, $players] = $this->playedRound();

        $this->post(route('admin.games.results.void', $runs['aina']), ['reason' => '  Two people on one phone  '])
            ->assertRedirect(route('admin.games.leaderboard.index', ['challenge' => $challenge->id, 'round' => 1, 'game' => $this->rally()->id]))
            ->assertSessionHas('status', 'The result is voided. It is off the board, and the run still counts as used.');

        $run = $runs['aina']->refresh();

        $this->assertSame('2026-12-12 02:20:00', $run->voided_at->toDateTimeString());
        $this->assertSame($this->admin->id, $run->voided_by);
        $this->assertSame('Two people on one phone', $run->void_reason);

        // Still a finished, accepted run; only struck out.
        $this->assertSame(GameAttempt::STATUS_FINISHED, $run->status);
        $this->assertSame(GameAttempt::VERDICT_ACCEPTED, $run->verdict);

        $this->board($challenge)
            ->assertSeeInOrder(['Badrul', '1:20.250', 'Chong', '1:23.000', 'Aina', '1:28.000', '2', 'of 3'])
            ->assertSeeInOrder(['Voided Results', 'Aina', 'Run 1', '1:18.165', 'by ' . $this->admin->name, 'Two people on one phone', 'Restore']);

        // Nothing was settled, so nothing was written.
        $this->assertSame(0, GameRoundResult::count());
    }

    public function test_in_a_settled_round_voiding_works_the_round_out_again_and_no_other(): void
    {
        [$challenge, $runs, $players] = $this->playedRound();

        $this->recordRun($challenge, $players['aina'], 2, 79000, '11:10:00');
        $this->recordRun($challenge, $players['badrul'], 2, 81000, '11:11:00');

        $this->clockTo('12:05:00');
        $this->board($challenge)->assertOk();

        $this->assertSame([[1, 'Aina', 78165, 26], [2, 'Badrul', 80250, 19], [3, 'Chong', 83000, 16]], $this->stored($challenge));

        $roundTwo = GameRoundResult::where('game_round_id', $challenge->rounds()->where('sequence', 2)->value('id'))->orderBy('id')->get()->toArray();

        $this->post(route('admin.games.results.void', $runs['aina']), ['reason' => 'Two people on one phone'])
            ->assertSessionHas('status', 'The result is voided, and the round has been worked out again without it.');

        $this->assertSame([[1, 'Badrul', 80250, 26], [2, 'Chong', 83000, 19], [3, 'Aina', 88000, 16]], $this->stored($challenge));
        $this->assertSame($roundTwo, GameRoundResult::where('game_round_id', $challenge->rounds()->where('sequence', 2)->value('id'))->orderBy('id')->get()->toArray());

        // The totals follow, because they are only ever the rows added up.
        $this->board($challenge, ['tab' => 'cumulative'])
            ->assertSeeInOrder(['Badrul', '45', 'Aina', '42', 'Chong', '19']);
    }

    public function test_a_voided_result_can_be_restored_with_a_reason(): void
    {
        [$challenge, $runs] = $this->playedRound();

        $this->clockTo('11:05:00');
        $this->board($challenge)->assertOk();

        $this->post(route('admin.games.results.void', $runs['aina']), ['reason' => 'Two people on one phone']);
        $this->assertSame('Badrul', $this->stored($challenge)[0][1]);

        $this->post(route('admin.games.results.restore', $runs['aina']), ['reason' => ''])
            ->assertSessionHasErrors(['reason' => 'Say why it is being put back.']);

        $this->post(route('admin.games.results.restore', $runs['aina']), ['reason' => 'It was her brother watching'])
            ->assertRedirect(route('admin.games.leaderboard.index', ['challenge' => $challenge->id, 'round' => 1, 'game' => $this->rally()->id]))
            ->assertSessionHas('status', 'The result is restored, and the round has been worked out again with it.');

        $run = $runs['aina']->refresh();

        $this->assertNull($run->voided_at);
        $this->assertNull($run->voided_by);
        $this->assertNull($run->void_reason);

        $this->assertSame([[1, 'Aina', 78165, 26], [2, 'Badrul', 80250, 19], [3, 'Chong', 83000, 16]], $this->stored($challenge));

        $this->board($challenge, ['round' => 1])->assertDontSee('Voided Results');
    }

    public function test_what_cannot_be_voided_or_restored_is_refused_with_the_reason(): void
    {
        [$challenge, $runs, $players] = $this->playedRound();

        $rejected = $this->recordRun($challenge, $players['chong'], 1, 50000, '10:14:00', ['verdict' => 'rejected', 'verdict_reasons' => ['trace_speed']]);

        $this->post(route('admin.games.results.void', $rejected), ['reason' => 'Looks wrong'])
            ->assertSessionHasErrors(['result' => 'Only a result that is on the board can be voided. That run did not count to begin with.']);

        $this->post(route('admin.games.results.restore', $runs['aina']), ['reason' => 'Looks fine'])
            ->assertSessionHasErrors(['result' => 'That result is not voided.']);

        $this->post(route('admin.games.results.void', $runs['aina']), ['reason' => 'Looks wrong']);
        $this->post(route('admin.games.results.void', $runs['aina']), ['reason' => 'Looks wrong'])
            ->assertSessionHasErrors(['result' => 'That result has already been voided.']);

        $this->post(route('admin.games.results.void', ['attempt' => 99999]), ['reason' => 'Looks wrong'])->assertNotFound();
    }

    public function test_a_voided_run_is_still_a_run_used(): void
    {
        $challenge = $this->opened(['attempts_per_round' => '1']);
        [$aina] = $this->players('Aina');

        $run = $this->recordRun($challenge, $aina, 1, 80000, '10:10:00');
        $this->clockTo('10:20:00');

        $this->post(route('admin.games.results.void', $run), ['reason' => 'Looks wrong']);

        $this->joined($challenge, $aina);
        $this->startRun($challenge)->assertStatus(409)->assertJsonPath('refusal.reason', 'none_left');
    }

    public function test_voiding_and_restoring_are_logged_with_who_and_why(): void
    {
        [$challenge, $runs] = $this->playedRound();

        $this->post(route('admin.games.results.void', $runs['aina']), ['reason' => 'Two people on one phone']);
        $this->post(route('admin.games.results.restore', $runs['aina']), ['reason' => 'It was her brother watching']);

        $void = ActivityLog::where('action', 'games.results.void')->firstOrFail();

        $this->assertSame('warn', $void->level);
        $this->assertSame($this->admin->id, $void->user_id);
        $this->assertSame('Voided the result 1:18.165 of Aina (player 1) in round 1 of "Rally Challenge": Two people on one phone', $void->description);

        $restore = ActivityLog::where('action', 'games.results.restore')->firstOrFail();

        $this->assertSame('Restored the voided result 1:18.165 of Aina (player 1) in round 1 of "Rally Challenge": It was her brother watching', $restore->description);

        $audit = AuditLog::where('event', 'result.void')->firstOrFail();

        $this->assertNull($audit->old_values['voided_at']);
        $this->assertSame('Two people on one phone', $audit->new_values['void_reason']);
        $this->assertSame('It was her brother watching', AuditLog::where('event', 'result.restore')->firstOrFail()->new_values['restore_reason']);

        // No address in either.
        $this->assertStringNotContainsString('@', $void->description . $restore->description);
    }

    /* ---------------------------------------------------------------------
     | Who may
     * ------------------------------------------------------------------ */

    public function test_a_marshal_reads_the_boards_and_rules_on_nothing(): void
    {
        [$challenge, $runs] = $this->playedRound();

        $this->actingAs($this->userWithRole('game-marshal'));

        $this->board($challenge)
            ->assertOk()
            ->assertSee('1:18.165')
            ->assertDontSee('Void This Result')
            ->assertDontSee('Export CSV');

        $this->board($challenge, ['tab' => 'cumulative'])->assertOk();

        $this->get(route('admin.games.leaderboard.export', ['challenge' => $challenge->id]))->assertForbidden();
        $this->post(route('admin.games.results.void', $runs['aina']), ['reason' => 'Looks wrong'])->assertForbidden();
        $this->post(route('admin.games.results.restore', $runs['aina']), ['reason' => 'Looks fine'])->assertForbidden();

        $this->assertNull($runs['aina']->refresh()->voided_at);
    }

    public function test_whoever_may_void_sees_the_form_on_every_line(): void
    {
        [$challenge, $runs] = $this->playedRound();

        $this->board($challenge)
            ->assertSee('Void This Result')
            ->assertSee(route('admin.games.results.void', $runs['aina']), false)
            ->assertSee(route('admin.games.results.void', $runs['badrul']), false)

            // The line is her best run; the other is not offered.
            ->assertDontSee(route('admin.games.results.void', $runs['aina2']), false);
    }

    public function test_somebody_with_no_games_permission_sees_none_of_it(): void
    {
        [$challenge, $runs] = $this->playedRound();

        $role = Role::create(['name' => 'Shop Only', 'slug' => 'shop-only-' . uniqid()]);
        $role->permissions()->sync(\App\Models\Permission::whereIn('slug', ['admin.access'])->pluck('id'));

        $this->actingAs($this->userWithRole($role->slug));

        $this->board($challenge)->assertForbidden();
        $this->get(route('admin.games.leaderboard.export', ['challenge' => $challenge->id]))->assertForbidden();
        $this->post(route('admin.games.results.void', $runs['aina']), ['reason' => 'Looks wrong'])->assertForbidden();
    }

    public function test_the_boards_are_read_while_games_are_switched_off(): void
    {
        [$challenge] = $this->playedRound();

        $this->switchGames(false);

        $this->board($challenge)
            ->assertOk()
            ->assertSee('Games are switched off.')
            ->assertSee('1:18.165');
    }

    public function test_the_challenge_page_links_to_its_board(): void
    {
        [$challenge] = $this->playedRound();

        $this->get(route('admin.games.challenges.show', $challenge))
            ->assertOk()
            ->assertSee(route('admin.games.leaderboard.index', ['challenge' => $challenge->id]), false)

            // Escaped, as an address with two parts is when it is written into a page.
            ->assertSee(route('admin.games.leaderboard.index', ['challenge' => $challenge->id, 'round' => 1]));
    }
}
