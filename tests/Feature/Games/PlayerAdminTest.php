<?php

namespace Tests\Feature\Games;

use App\Mail\GameSignInCode;
use App\Models\ActivityLog;
use App\Models\AuditLog;
use App\Models\GameAttempt;
use App\Models\GameEnrolment;
use App\Models\GameLoginCode;
use App\Models\GamePlayer;
use App\Models\User;
use App\Support\Games\VerdictReasons;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

/**
 * The Players screen: looking somebody up, and the five things staff may do.
 *
 * Four permissions divide it, and most of what is tested is that each action
 * answers to the right one. The people behind a booth are not all trusted with
 * the same things, and the list of everybody's e-mail address is the thing here
 * most worth guarding.
 */
class PlayerAdminTest extends GamesTestCase
{
    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->switchGames(true);

        // The challenges here run on Saturday 12 December 2026. Without a fixed
        // clock they stop opening once the real calendar has passed that day.
        $this->atNineInTheMorning();
        Mail::fake();

        $this->staff = $this->superAdmin();
        $this->actingAs($this->staff);
    }

    /** The digits on the booth pass screen, as the staff member reads them. */
    private function digitsOn($response): string
    {
        $this->assertSame(1, preg_match('/aria-label="((?:\d ){5}\d)"/', $response->getContent(), $found), 'No code is shown on the page.');

        return str_replace(' ', '', $found[1]);
    }

    /* ---------------------------------------------------------------------
     | The list
     * ------------------------------------------------------------------ */

    public function test_with_nobody_signed_in_yet_the_list_says_so(): void
    {
        $this->get(route('admin.games.players.index'))
            ->assertOk()
            ->assertSee('No players yet')
            ->assertSee('Booth Pass')
            ->assertSee('Export CSV');
    }

    public function test_the_list_shows_each_player_and_their_state(): void
    {
        $this->player(['email' => 'aina@example.test', 'display_name' => 'Aina', 'marketing_consent' => true]);
        $this->player(['email' => 'badrul@example.test', 'display_name' => 'Badrul', 'is_hidden' => true]);
        $this->player(['email' => 'chong@example.test', 'display_name' => 'Chong', 'banned_at' => now(), 'banned_reason' => 'x']);
        $this->player(['email' => 'devi@example.test', 'display_name' => null]);

        $this->get(route('admin.games.players.index'))
            ->assertOk()
            ->assertSeeInOrder(['Player 4', 'No name chosen yet', 'devi@example.test'])
            ->assertSeeInOrder(['Chong', 'chong@example.test', 'Banned'])
            ->assertSeeInOrder(['Badrul', 'badrul@example.test', 'Hidden'])
            ->assertSeeInOrder(['Aina', 'aina@example.test', 'Playing', 'Agreed to marketing'])
            ->assertSee('4 players');

        $this->get(route('admin.games.players.index', ['tab' => 'banned']))
            ->assertSee('chong@example.test')
            ->assertDontSee('aina@example.test')
            ->assertSee('1 player');

        $this->get(route('admin.games.players.index', ['tab' => 'hidden']))
            ->assertSee('badrul@example.test')
            ->assertDontSee('chong@example.test');
    }

    public function test_a_player_is_found_by_part_of_the_address_or_of_the_name(): void
    {
        $this->player(['email' => 'aina@example.test', 'display_name' => 'Speedy One']);
        $this->player(['email' => 'badrul@example.test', 'display_name' => 'Road Runner']);
        $this->player(['email' => 'a_b@example.test', 'display_name' => 'Third']);
        $this->player(['email' => 'axb@example.test', 'display_name' => 'Fourth']);

        $list = fn (string $q) => $this->get(route('admin.games.players.index', ['q' => $q]));

        $list('AINA@')->assertSee('aina@example.test')->assertDontSee('badrul@example.test');
        $list('runner')->assertSee('badrul@example.test')->assertDontSee('aina@example.test');
        $list('nobody-at-all')->assertSee('Nobody matches that search');

        // An underscore is an underscore, not "any one character".
        $list('a_b')->assertSee('a_b@example.test')->assertDontSee('axb@example.test');
    }

    /* ---------------------------------------------------------------------
     | One player
     * ------------------------------------------------------------------ */

    public function test_a_players_page_shows_what_they_joined_and_how_they_signed_in(): void
    {
        $challenge = $this->opened(['join_code' => '']);
        $player = $this->player(['email' => 'aina@example.test', 'display_name' => 'Aina']);

        GameEnrolment::create([
            'game_challenge_id' => $challenge->id,
            'game_player_id' => $player->id,
            'rules_accepted_at' => now(),
            'joined_ip' => '198.51.100.7',
        ]);

        // One e-mailed code they used, then one read out at the booth.
        $this->post(route('games.join.send'), ['email' => 'aina@example.test']);
        $this->post(route('games.verify.check'), ['code' => $this->lastCode()]);
        $this->post(route('admin.games.players.pass'), ['email' => 'aina@example.test']);

        $page = $this->get(route('admin.games.players.show', $player))->assertOk();

        $page->assertSee('aina@example.test')
            ->assertSee('Has not agreed')
            ->assertSeeInOrder(['Challenges Joined', 'Rally Challenge', '198.51.100.7'])
            ->assertSeeInOrder(['Recent Sign-in Codes', 'Booth pass from ' . $this->staff->name, 'Waiting to be entered', 'E-mail', 'Used to sign in'])
            ->assertSee('The codes themselves are never kept, only that one was issued.');

        // Not the hash either.
        $this->assertStringNotContainsString(GameLoginCode::latest('id')->first()->code_hash, $page->getContent());
    }

    /** A run of this player's, written straight into the table. */
    private function runOf(GamePlayer $player, $challenge, int $sequence, array $attributes = []): GameAttempt
    {
        $startedAt = now()->subMinutes(10 - $sequence);

        return GameAttempt::forceCreate($attributes + [
            'game_challenge_id' => $challenge->id,
            'game_round_id' => $challenge->rounds()->orderBy('sequence')->firstOrFail()->id,
            'game_id' => $this->rally()->id,
            'game_player_id' => $player->id,
            'sequence' => $sequence,
            'token_hash' => GameAttempt::hashToken('run-' . $player->id . '-' . $sequence),
            'status' => GameAttempt::STATUS_FINISHED,
            'started_at' => $startedAt,
            'deadline_at' => $startedAt->copy()->addSeconds(180),
            'ip_address' => '198.51.100.7',
            'user_agent' => 'A phone',
        ]);
    }

    public function test_a_players_page_lists_their_runs_and_why_one_was_not_believed(): void
    {
        $challenge = $this->opened(['join_code' => '']);
        $player = $this->player(['email' => 'aina@example.test', 'display_name' => 'Aina']);

        $this->get(route('admin.games.players.show', $player))
            ->assertOk()
            ->assertSeeInOrder(['Runs', 'None yet.']);

        $this->runOf($player, $challenge, 1, ['result_value' => 78165, 'verdict' => GameAttempt::VERDICT_ACCEPTED, 'verdict_reasons' => []]);
        $this->runOf($player, $challenge, 2, ['result_value' => 61000, 'verdict' => GameAttempt::VERDICT_REJECTED, 'verdict_reasons' => ['trace_speed']]);
        $this->runOf($player, $challenge, 3, ['result_value' => 80250, 'verdict' => GameAttempt::VERDICT_FLAGGED, 'verdict_reasons' => ['clock_gap', 'something-newer-than-this-screen']]);

        // Newest first. The reasons are spelt out here and nowhere a player can see.
        $this->get(route('admin.games.players.show', $player))
            ->assertOk()
            ->assertDontSee('None yet.')
            ->assertSeeInOrder([
                'Runs',
                '1:20.250', VerdictReasons::label('clock_gap'), VerdictReasons::label('something-newer-than-this-screen'),
                '1:01.000', VerdictReasons::label('trace_speed'),
                '1:18.165',
                'Every run started counts',
            ]);
    }

    public function test_a_run_never_heard_from_again_is_shown_as_out_of_time(): void
    {
        $challenge = $this->opened(['join_code' => '']);
        $player = $this->player(['email' => 'aina@example.test', 'display_name' => 'Aina']);

        $run = $this->runOf($player, $challenge, 1, ['status' => GameAttempt::STATUS_RUNNING]);

        $this->get(route('admin.games.players.show', $player))
            ->assertOk()
            ->assertSeeInOrder(['Runs', 'Expired', 'Every run started counts']);

        // Only on the screen: nothing was written for having looked.
        $this->assertSame(GameAttempt::STATUS_RUNNING, $run->refresh()->status);
    }

    public function test_staff_can_change_a_name_that_should_not_be_on_a_screen(): void
    {
        $player = $this->player(['display_name' => 'Rude Word']);

        $this->put(route('admin.games.players.update', $player), ['display_name' => 'Player Seven', 'is_hidden' => '0'])
            ->assertRedirect(route('admin.games.players.show', $player))
            ->assertSessionHas('status', 'The player is saved.');

        $this->assertSame('Player Seven', $player->refresh()->display_name);
        $this->assertSame(1, ActivityLog::where('action', 'games.players.update')->count());

        $audit = AuditLog::where('event', 'player.update')->firstOrFail();

        $this->assertSame('Rude Word', $audit->old_values['display_name']);
        $this->assertSame('Player Seven', $audit->new_values['display_name']);
    }

    public function test_a_name_given_by_staff_follows_the_same_rules(): void
    {
        $this->player(['display_name' => 'Taken']);
        $player = $this->player(['display_name' => 'Before']);

        foreach (['', 'ab', str_repeat('a', 21), '<i>x</i>', 'taken'] as $bad) {
            $this->put(route('admin.games.players.update', $player), ['display_name' => $bad, 'is_hidden' => '0'])
                ->assertSessionHasErrors('display_name');
        }

        $this->assertSame('Before', $player->refresh()->display_name);
        $this->assertSame(0, ActivityLog::where('action', 'games.players.update')->count());
    }

    public function test_a_player_can_be_hidden_and_shown_again(): void
    {
        $player = $this->player(['display_name' => 'Aina']);

        $this->put(route('admin.games.players.update', $player), ['display_name' => 'Aina', 'is_hidden' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertTrue($player->refresh()->is_hidden);
        $this->assertSame(0, GamePlayer::shown()->count());

        $this->put(route('admin.games.players.update', $player), ['display_name' => 'Aina', 'is_hidden' => '0']);

        $this->assertFalse($player->refresh()->is_hidden);
        $this->assertSame(1, GamePlayer::shown()->count());
    }

    public function test_saving_without_changing_anything_is_not_logged(): void
    {
        $player = $this->player(['display_name' => 'Aina']);

        $this->put(route('admin.games.players.update', $player), ['display_name' => 'Aina', 'is_hidden' => '0'])
            ->assertSessionHasNoErrors();

        $this->assertSame(0, ActivityLog::where('action', 'games.players.update')->count());
        $this->assertSame(0, AuditLog::where('event', 'player.update')->count());
    }

    /* ---------------------------------------------------------------------
     | Banning
     * ------------------------------------------------------------------ */

    public function test_a_ban_needs_a_reason(): void
    {
        $player = $this->player();

        $this->post(route('admin.games.players.ban', $player), ['reason' => ''])
            ->assertSessionHasErrors(['reason' => 'Say why. Whoever looks at this player next month will need to know.']);

        $this->assertFalse($player->refresh()->isBanned());
    }

    public function test_banning_records_who_and_why_and_ends_every_session_they_have(): void
    {
        $player = $this->player(['display_name' => 'Aina']);
        $player->forceFill(['remember_token' => 'on-their-phone'])->save();

        $this->post(route('admin.games.players.ban', $player), ['reason' => 'Posted times from a script'])
            ->assertRedirect(route('admin.games.players.show', $player))
            ->assertSessionHasNoErrors();

        $player->refresh();

        $this->assertTrue($player->isBanned());
        $this->assertSame('Posted times from a script', $player->banned_reason);
        $this->assertSame($this->staff->id, $player->banned_by);
        $this->assertNull($player->remember_token);
        $this->assertSame(0, GamePlayer::shown()->count());

        $line = ActivityLog::where('action', 'games.players.ban')->firstOrFail();

        $this->assertSame('warn', $line->level);
        $this->assertStringContainsString('Posted times from a script', $line->description);
        $this->assertSame(1, AuditLog::where('event', 'player.ban')->count());

        $this->get(route('admin.games.players.show', $player))
            ->assertSee('Banned on')
            ->assertSee('by ' . $this->staff->name)
            ->assertSee('Posted times from a script')
            ->assertSee('Lift The Ban')
            ->assertDontSee('Ban This Player');

        // And on their own phone, the next page they open.
        $this->asPlayer($player);
        $this->get(route('games.me'))->assertRedirect(route('games.join'));
    }

    public function test_a_ban_can_be_lifted(): void
    {
        $player = $this->player();

        $this->post(route('admin.games.players.ban', $player), ['reason' => 'A mistake']);
        $this->post(route('admin.games.players.unban', $player))->assertSessionHasNoErrors();

        $player->refresh();

        $this->assertFalse($player->isBanned());
        $this->assertNull($player->banned_reason);
        $this->assertNull($player->banned_by);
        $this->assertSame(1, ActivityLog::where('action', 'games.players.unban')->count());

        $this->asPlayer($player);
        $this->get(route('games.me'))->assertOk();
    }

    public function test_banning_twice_and_lifting_a_ban_that_is_not_there_are_refused(): void
    {
        $player = $this->player();

        $this->post(route('admin.games.players.unban', $player))->assertSessionHasErrors(['player' => 'This player is not banned.']);

        $this->post(route('admin.games.players.ban', $player), ['reason' => 'First reason']);
        $this->post(route('admin.games.players.ban', $player), ['reason' => 'Second reason'])
            ->assertSessionHasErrors(['player' => 'This player is already banned.']);

        $this->assertSame('First reason', $player->refresh()->banned_reason);
    }

    /* ---------------------------------------------------------------------
     | Anonymising
     * ------------------------------------------------------------------ */

    public function test_anonymising_wants_the_word_typed(): void
    {
        $player = $this->player(['email' => 'aina@example.test']);

        foreach (['', 'yes', 'anonymize'] as $typed) {
            $this->post(route('admin.games.players.anonymise', $player), ['confirm' => $typed])
                ->assertSessionHasErrors(['confirm' => 'To go ahead, type ANONYMISE in the box. This cannot be undone.']);
        }

        $this->assertSame('aina@example.test', $player->refresh()->email);
    }

    public function test_anonymising_removes_the_person_and_keeps_the_player(): void
    {
        $challenge = $this->opened(['join_code' => '']);

        $player = $this->player([
            'email' => 'aina@example.test',
            'display_name' => 'Aina',
            'marketing_consent' => true,
            'consent_recorded_at' => now(),
            'consent_ip' => '198.51.100.7',
            'last_ip' => '198.51.100.7',
        ]);
        $player->forceFill(['remember_token' => 'on-their-phone'])->save();

        $enrolment = GameEnrolment::create([
            'game_challenge_id' => $challenge->id,
            'game_player_id' => $player->id,
            'rules_accepted_at' => now(),
            'joined_ip' => '198.51.100.7',
        ]);

        $this->post(route('games.join.send'), ['email' => 'aina@example.test']);
        $this->assertSame(1, GameLoginCode::where('email', 'aina@example.test')->count());

        $run = $this->runOf($player, $challenge, 1, ['result_value' => 78165, 'verdict' => GameAttempt::VERDICT_ACCEPTED]);

        $this->post(route('admin.games.players.anonymise', $player), ['confirm' => ' anonymise '])
            ->assertRedirect(route('admin.games.players.show', $player))
            ->assertSessionHasNoErrors();

        $player->refresh();

        $this->assertTrue($player->isAnonymised());
        $this->assertNull($player->email);
        $this->assertNull($player->display_name);
        $this->assertNull($player->consent_ip);
        $this->assertNull($player->last_ip);
        $this->assertNull($player->remember_token);
        $this->assertFalse($player->marketing_consent);
        $this->assertSame('Player ' . $player->id, $player->label());

        // Nothing in the module still holds the address, anywhere.
        $this->assertSame(0, GameLoginCode::where('email', 'aina@example.test')->count());
        $this->assertNull($enrolment->refresh()->joined_ip);

        // What they did stays, so nobody else's place changes. Where they did it from does not.
        $this->assertTrue($player->hasJoined($challenge));
        $this->assertSame(78165, $run->refresh()->result_value);
        $this->assertNull($run->ip_address);
        $this->assertNull($run->user_agent);

        // The log records that it happened, and does not keep what was removed.
        $line = ActivityLog::where('action', 'games.players.anonymise')->firstOrFail();

        $this->assertSame('warn', $line->level);
        $this->assertStringNotContainsString('aina', strtolower($line->description));
        $this->assertStringNotContainsString('aina', strtolower(json_encode(AuditLog::where('event', 'player.anonymise')->firstOrFail()->getAttributes())));

        $this->get(route('admin.games.players.show', $player))
            ->assertOk()
            ->assertSee('Player ' . $player->id)
            ->assertSee('The e-mail address and name were removed on request.')
            ->assertDontSee('aina@example.test')
            ->assertDontSee('Name And Visibility')
            ->assertDontSee('Ban This Player');
    }

    public function test_an_anonymised_player_cannot_be_edited_or_anonymised_again_and_is_signed_out(): void
    {
        $player = $this->player(['email' => 'aina@example.test', 'display_name' => 'Aina']);

        $this->post(route('admin.games.players.anonymise', $player), ['confirm' => 'ANONYMISE']);

        $this->put(route('admin.games.players.update', $player), ['display_name' => 'Back Again', 'is_hidden' => '0'])
            ->assertSessionHasErrors('player');
        $this->post(route('admin.games.players.anonymise', $player), ['confirm' => 'ANONYMISE'])
            ->assertSessionHasErrors(['player' => 'This player has already been anonymised.']);

        $this->assertNull($player->refresh()->display_name);

        // A phone still signed in as them is not, from its next page.
        $this->asPlayer($player);
        $this->get(route('games.me'))->assertRedirect(route('games.join'));
    }

    public function test_the_same_address_can_start_again_as_a_new_player_afterwards(): void
    {
        $old = $this->player(['email' => 'aina@example.test', 'display_name' => 'Aina']);

        $this->post(route('admin.games.players.anonymise', $old), ['confirm' => 'ANONYMISE']);

        $this->post(route('games.join.send'), ['email' => 'aina@example.test']);
        $this->post(route('games.verify.check'), ['code' => $this->lastCode()])->assertRedirect(route('games.me'));

        $this->assertSame(2, GamePlayer::count());
        $this->assertFalse($this->signedInPlayer()->is($old));

        // And may have the name back, since nobody holds it now.
        $this->put(route('games.me.update'), ['display_name' => 'Aina'])->assertSessionHasNoErrors();
    }

    /* ---------------------------------------------------------------------
     | Booth pass
     * ------------------------------------------------------------------ */

    public function test_a_booth_pass_shows_a_code_once_and_e_mails_nobody(): void
    {
        $response = $this->post(route('admin.games.players.pass'), ['email' => ' Aina@Example.test '])->assertOk();

        $digits = $this->digitsOn($response);

        $response->assertSee('aina@example.test')
            ->assertSee('Works once, for 10 minutes')
            ->assertSee('Nobody has played under this address before.')
            ->assertHeader('Cache-Control', 'no-store, private');

        Mail::assertNothingSent();

        $row = GameLoginCode::firstOrFail();

        $this->assertSame('aina@example.test', $row->email);
        $this->assertSame($this->staff->id, $row->issued_by);
        $this->assertTrue($row->isBoothPass());
        $this->assertTrue(Hash::check($digits, $row->code_hash));
        $this->assertNotNull($row->sent_at);

        // Shown in that one response and kept nowhere: not the session, not the logs.
        $this->assertStringNotContainsString($digits, json_encode(session()->all()));
        $this->assertStringNotContainsString($digits, ActivityLog::where('action', 'games.players.pass')->firstOrFail()->description);
        $this->assertStringNotContainsString($digits, json_encode(AuditLog::where('event', 'player.pass')->firstOrFail()->getAttributes()));
    }

    public function test_the_player_signs_in_with_the_address_and_the_code_read_out(): void
    {
        $digits = $this->digitsOn($this->post(route('admin.games.players.pass'), ['email' => 'aina@example.test']));

        // On the player's own phone: no staff session there.
        auth()->logout();

        $this->get(route('games.join'))->assertSee('Given a code by the staff at the booth?');

        $this->get(route('games.verify', ['pass' => 1]))
            ->assertOk()
            ->assertSee('name="email"', false)
            ->assertSee('the six digits they read out');

        $this->post(route('games.verify.check'), ['code' => $digits])->assertSessionHasErrors('email');

        $this->post(route('games.verify.check'), ['email' => 'AINA@example.test', 'code' => $digits])
            ->assertRedirect(route('games.me'));

        $this->assertSame('aina@example.test', $this->signedInPlayer()->email);
        Mail::assertNothingSent();
    }

    public function test_a_booth_pass_is_not_held_up_by_the_limits_on_e_mailed_codes(): void
    {
        // The player asked a moment ago and the e-mail has not come: that is
        // exactly when a pass is wanted.
        $this->post(route('games.join.send'), ['email' => 'aina@example.test']);
        $emailed = $this->lastCode();

        $digits = $this->digitsOn($this->post(route('admin.games.players.pass'), ['email' => 'aina@example.test'])->assertOk());

        Mail::assertSentCount(1);

        // The pass replaces the code in the e-mail, so only one of them works.
        if ($emailed !== $digits) {
            $this->post(route('games.verify.check'), ['code' => $emailed])->assertSessionHasErrors('code');
        }

        $this->post(route('games.verify.check'), ['code' => $digits])->assertRedirect(route('games.me'));
    }

    public function test_a_pass_does_not_stop_the_players_own_e_mail_being_sent(): void
    {
        $this->post(route('admin.games.players.pass'), ['email' => 'aina@example.test']);

        $this->post(route('games.join.send'), ['email' => 'aina@example.test'])
            ->assertRedirect(route('games.verify'))
            ->assertSessionHasNoErrors();

        Mail::assertSent(GameSignInCode::class, 1);
    }

    public function test_a_pass_is_not_issued_for_a_banned_player_or_for_something_that_is_not_an_address(): void
    {
        $this->player(['email' => 'chong@example.test', 'banned_at' => now(), 'banned_reason' => 'x']);

        $this->from(route('admin.games.players.index'))->post(route('admin.games.players.pass'), ['email' => 'chong@example.test'])
            ->assertRedirect(route('admin.games.players.index'))
            ->assertSessionHasErrors(['email' => 'That address belongs to a banned player. A pass would not let them in.']);

        $this->post(route('admin.games.players.pass'), ['email' => 'not an address'])->assertSessionHasErrors('email');

        $this->assertSame(0, GameLoginCode::count());
    }

    /* ---------------------------------------------------------------------
     | Export
     * ------------------------------------------------------------------ */

    public function test_the_export_lists_every_player_and_whether_each_agreed_to_marketing(): void
    {
        $this->player(['email' => 'aina@example.test', 'display_name' => 'Aina', 'marketing_consent' => true, 'consent_recorded_at' => now()]);
        $this->player(['email' => 'badrul@example.test', 'display_name' => 'Badrul']);

        $response = $this->get(route('admin.games.players.export'))->assertOk();

        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('game-players-', $response->headers->get('Content-Disposition'));

        $csv = $response->streamedContent();
        $rows = array_map('str_getcsv', array_filter(explode("\n", trim(substr($csv, 3)))));

        $this->assertSame("\xEF\xBB\xBF", substr($csv, 0, 3));
        $this->assertSame(['Player', 'Display Name', 'Email', 'Agreed To Marketing'], array_slice($rows[0], 0, 4));
        $this->assertSame(['Aina', 'aina@example.test', 'yes'], array_slice($rows[1], 1, 3));
        $this->assertSame(['Badrul', 'badrul@example.test', 'no'], array_slice($rows[2], 1, 3));
        $this->assertCount(3, $rows);

        $line = ActivityLog::where('action', 'games.players.export')->firstOrFail();

        $this->assertSame('warn', $line->level);
        $this->assertStringContainsString('2 players', $line->description);
    }

    public function test_a_value_that_a_spreadsheet_would_run_is_exported_as_text(): void
    {
        // The name rules already refuse this; the column is protected anyway,
        // because the rules may be loosened one day and the export forgotten.
        $player = $this->player(['display_name' => 'Aina']);
        $player->forceFill(['banned_at' => now(), 'banned_reason' => '=HYPERLINK("http://evil.example","x")'])->save();

        $csv = $this->get(route('admin.games.players.export'))->streamedContent();

        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(',"=HYPERLINK', $csv);
    }

    /* ---------------------------------------------------------------------
     | Who may
     * ------------------------------------------------------------------ */

    public function test_a_marshal_looks_players_up_and_issues_passes_and_nothing_more(): void
    {
        $player = $this->player(['display_name' => 'Aina', 'email' => 'aina@example.test']);

        $this->actingAs($this->userWithRole('game-marshal'));

        $this->get(route('admin.games.players.index'))
            ->assertOk()
            ->assertSee('Booth Pass')
            ->assertDontSee('Export CSV');

        $this->get(route('admin.games.players.show', $player))
            ->assertOk()
            ->assertSee('aina@example.test')
            ->assertDontSee('Name And Visibility')
            ->assertDontSee('Ban This Player')
            ->assertDontSee('Anonymise');

        $this->post(route('admin.games.players.pass'), ['email' => 'new@example.test'])->assertOk();

        $this->get(route('admin.games.players.export'))->assertForbidden();
        $this->put(route('admin.games.players.update', $player), ['display_name' => 'Changed', 'is_hidden' => '1'])->assertForbidden();
        $this->post(route('admin.games.players.ban', $player), ['reason' => 'No reason'])->assertForbidden();
        $this->post(route('admin.games.players.unban', $player))->assertForbidden();
        $this->post(route('admin.games.players.anonymise', $player), ['confirm' => 'ANONYMISE'])->assertForbidden();

        $player->refresh();

        $this->assertSame('Aina', $player->display_name);
        $this->assertFalse($player->is_hidden);
        $this->assertFalse($player->isBanned());
        $this->assertFalse($player->isAnonymised());
    }

    public function test_somebody_with_no_games_permission_sees_none_of_it(): void
    {
        $player = $this->player();

        $this->actingAs($this->userWithRole('referee'));

        $this->get(route('admin.games.players.index'))->assertForbidden();
        $this->get(route('admin.games.players.show', $player))->assertForbidden();
        $this->get(route('admin.games.players.export'))->assertForbidden();
        $this->post(route('admin.games.players.pass'), ['email' => 'aina@example.test'])->assertForbidden();

        $this->assertSame(0, GameLoginCode::count());
    }

    public function test_nobody_signed_out_reaches_the_players_screen_and_a_player_is_not_staff(): void
    {
        $player = $this->player();

        auth()->logout();
        $this->asPlayer($player);

        $this->get(route('admin.games.players.index'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.games.players.export'))->assertRedirect(route('admin.login'));
        $this->post(route('admin.games.players.pass'), ['email' => 'aina@example.test'])->assertRedirect(route('admin.login'));
    }

    public function test_the_players_screen_works_while_games_are_switched_off(): void
    {
        $this->switchGames(false);

        // Staff prepare before the public is let in, and look people up after.
        $this->get(route('admin.games.players.index'))->assertOk();
        $this->post(route('admin.games.players.pass'), ['email' => 'aina@example.test'])->assertOk();
    }
}
