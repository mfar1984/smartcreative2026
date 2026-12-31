<?php

namespace Tests\Feature\Games;

use App\Mail\GameSignInCode;
use App\Models\GameLoginCode;
use App\Models\GamePlayer;
use App\Services\Games\LoginCodeCheck;
use App\Services\Games\PlayerLoginCodes;
use App\Support\Games\GameSettings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * Signing in to play: an address, the code sent to it, a name.
 *
 * No password anywhere. What is proven here is that the code is the only way
 * in, that it cannot be read back or guessed at leisure, and that a visitor who
 * is not signed in is never shown the staff sign-in screen.
 */
class PlayerSignInTest extends GamesTestCase
{
    private const EMAIL = 'aina@example.test';

    protected function setUp(): void
    {
        parent::setUp();

        $this->switchGames(true);

        // The challenges here run on Saturday 12 December 2026. Without a fixed
        // clock they stop opening once the real calendar has passed that day.
        $this->atNineInTheMorning();
        Mail::fake();
    }

    private function askFor(string $email = self::EMAIL)
    {
        return $this->from(route('games.join'))->post(route('games.join.send'), ['email' => $email]);
    }

    private function enter(string $code, ?string $email = null)
    {
        return $this->from(route('games.verify'))
            ->post(route('games.verify.check'), array_filter(['code' => $code, 'email' => $email]));
    }

    /** A code that is certainly not the one sent. */
    private function wrong(): string
    {
        return $this->lastCode() === '000000' ? '111111' : '000000';
    }

    /* ---------------------------------------------------------------------
     | The switch
     * ------------------------------------------------------------------ */

    public function test_with_games_switched_off_none_of_it_exists(): void
    {
        $this->switchGames(false);
        $player = $this->asPlayer();

        $this->get(route('games.join'))->assertNotFound();
        $this->post(route('games.join.send'), ['email' => self::EMAIL])->assertNotFound();
        $this->get(route('games.verify'))->assertNotFound();
        $this->post(route('games.verify.check'), ['code' => '123456'])->assertNotFound();
        $this->get(route('games.me'))->assertNotFound();
        $this->put(route('games.me.update'), ['display_name' => 'Somebody'])->assertNotFound();
        $this->post(route('games.logout'))->assertNotFound();

        Mail::assertNothingSent();
        $this->assertSame(0, GameLoginCode::count());
        $this->assertNotSame('Somebody', $player->refresh()->display_name);
    }

    /* ---------------------------------------------------------------------
     | Asking for a code
     * ------------------------------------------------------------------ */

    public function test_the_join_page_asks_for_an_address_and_nothing_else(): void
    {
        $this->get(route('games.join'))
            ->assertOk()
            ->assertSee('Join In')
            ->assertSee('name="email"', false)
            ->assertSee('Send Me A Code')
            ->assertSee('Privacy Policy')
            ->assertDontSee('type="password"', false);
    }

    public function test_an_address_is_sent_a_six_digit_code_at_once(): void
    {
        $this->askFor()
            ->assertRedirect(route('games.verify'))
            ->assertSessionHas('status', 'A six-digit code is on its way to aina@example.test.');

        Mail::assertSent(GameSignInCode::class, function (GameSignInCode $mail) {
            return $mail->hasTo(self::EMAIL)
                && preg_match('/^\d{6}$/', $mail->code) === 1
                && $mail->validMinutes === 10;
        });

        // Sent, not queued: the queue runs once a minute and the visitor is
        // standing at the booth now.
        Mail::assertNothingQueued();
        $this->assertNotInstanceOf(ShouldQueue::class, new GameSignInCode('123456', 10));

        // Nobody is a player until the code comes back.
        $this->assertSame(0, GamePlayer::count());
    }

    public function test_the_message_carries_the_code_and_how_long_it_lasts(): void
    {
        $html = (new GameSignInCode('482913', 10))->render();

        $this->assertStringContainsString('482913', $html);
        $this->assertStringContainsString('10 minutes', $html);
        $this->assertSame('482913 is your code to play', (new GameSignInCode('482913', 10))->envelope()->subject);
    }

    public function test_only_a_hash_of_the_code_is_kept(): void
    {
        $this->askFor();

        $code = $this->lastCode();
        $row = GameLoginCode::firstOrFail();

        $this->assertSame(self::EMAIL, $row->email);
        $this->assertNotSame($code, $row->code_hash);
        $this->assertTrue(Hash::check($code, $row->code_hash));
        $this->assertNotNull($row->sent_at);
        $this->assertSame(5, $row->max_attempts);

        // Nowhere in the row, whatever is added to the table later.
        $this->assertStringNotContainsString($code, json_encode($row->getAttributes()));
    }

    public function test_an_address_is_stored_in_lower_case_whatever_was_typed(): void
    {
        $this->askFor('  Aina@Example.TEST ');

        $this->assertSame(self::EMAIL, GameLoginCode::firstOrFail()->email);
        Mail::assertSent(GameSignInCode::class, fn (GameSignInCode $mail) => $mail->hasTo(self::EMAIL));
    }

    public function test_something_that_is_not_an_address_is_refused_before_anything_is_sent(): void
    {
        foreach (['', 'aina', 'aina@', str_repeat('a', 190) . '@example.test'] as $bad) {
            $this->askFor($bad)->assertRedirect(route('games.join'))->assertSessionHasErrors('email');
        }

        Mail::assertNothingSent();
        $this->assertSame(0, GameLoginCode::count());
    }

    /* ---------------------------------------------------------------------
     | Entering it
     * ------------------------------------------------------------------ */

    public function test_the_right_code_signs_a_new_visitor_in_and_asks_for_a_name(): void
    {
        $this->askFor();

        $this->get(route('games.verify'))
            ->assertOk()
            ->assertSee(self::EMAIL)
            ->assertSee('autocomplete="one-time-code"', false);

        $this->enter($this->lastCode())->assertRedirect(route('games.me'));

        $player = GamePlayer::firstOrFail();

        $this->assertSame(self::EMAIL, $player->email);
        $this->assertNotNull($player->email_verified_at);
        $this->assertNull($player->display_name);
        $this->assertTrue($this->signedInPlayer()->is($player));

        // And they are a player only. Nothing about this touches the staff guard.
        $this->assertGuest('web');

        $this->get(route('games.me'))
            ->assertOk()
            ->assertSee('Choose Your Name')
            ->assertSee('Save My Name');
    }

    public function test_signing_in_remembers_the_device_for_thirty_days(): void
    {
        $this->askFor();

        $response = $this->enter($this->lastCode());

        $guard = $this->app['auth']->guard('player');
        $cookie = collect($response->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === $guard->getRecallerName());

        $this->assertNotNull($cookie, 'No remember cookie was set.');
        $this->assertEqualsWithDelta(now()->addDays(30)->getTimestamp(), $cookie->getExpiresTime(), 120);
        $this->assertNotNull(GamePlayer::firstOrFail()->remember_token);
    }

    public function test_the_code_may_be_typed_with_a_space_in_it(): void
    {
        $this->askFor();
        $code = $this->lastCode();

        $this->enter(substr($code, 0, 3) . ' ' . substr($code, 3))->assertRedirect(route('games.me'));

        $this->assertNotNull($this->signedInPlayer());
    }

    public function test_a_code_works_once(): void
    {
        $this->askFor();
        $code = $this->lastCode();

        $this->enter($code);
        $this->post(route('games.logout'));

        // The address has to be typed again here: the session no longer expects it.
        $this->enter($code, self::EMAIL)
            ->assertRedirect(route('games.join'))
            ->assertSessionHasErrors(['email' => 'No code is waiting for this address. Ask for one, or check the address with the booth staff.']);

        $this->assertNull($this->signedInPlayer());
    }

    public function test_a_wrong_code_says_how_many_tries_are_left(): void
    {
        $this->askFor();

        $this->enter($this->wrong())
            ->assertRedirect(route('games.verify'))
            ->assertSessionHasErrors(['code' => 'That is not the code. 4 tries left before a new one is needed.']);

        $this->assertNull($this->signedInPlayer());
        $this->assertSame(1, GameLoginCode::firstOrFail()->attempts);

        // The right one still works after a slip.
        $this->enter($this->lastCode())->assertRedirect(route('games.me'));
    }

    public function test_the_last_wrong_try_spends_the_code(): void
    {
        $this->askFor();
        $code = $this->lastCode();
        $wrong = $this->wrong();

        foreach ([4, 3, 2] as $left) {
            $this->enter($wrong)->assertSessionHasErrors(['code' => "That is not the code. {$left} tries left before a new one is needed."]);
        }

        $this->enter($wrong)->assertSessionHasErrors(['code' => 'That is not the code. 1 try left before a new one is needed.']);

        $this->enter($wrong)
            ->assertRedirect(route('games.join'))
            ->assertSessionHasErrors(['email' => 'Too many wrong tries, so that code no longer works. Ask for a new one.']);

        $this->assertNotNull(GameLoginCode::firstOrFail()->burned_at);

        // Even the right digits are no use now.
        $this->enter($code, self::EMAIL)->assertRedirect(route('games.join'));
        $this->assertNull($this->signedInPlayer());
        $this->assertSame(0, GamePlayer::count());
    }

    public function test_a_code_runs_out_of_time(): void
    {
        $this->askFor();
        $code = $this->lastCode();

        $this->travel(10)->minutes();
        $this->travel(1)->seconds();

        $this->enter($code)
            ->assertRedirect(route('games.join'))
            ->assertSessionHasErrors(['email' => 'That code has run out of time. Ask for a new one.']);

        $this->assertNull($this->signedInPlayer());
        $this->assertNotNull(GameLoginCode::firstOrFail()->burned_at);
    }

    public function test_how_long_a_code_lasts_and_how_many_tries_it_gets_come_from_the_settings(): void
    {
        GameSettings::put('code_ttl_minutes', '3');
        GameSettings::put('code_max_attempts', '3');
        GameSettings::flush();

        $this->askFor();

        $row = GameLoginCode::firstOrFail();

        $this->assertSame(3, $row->max_attempts);
        $this->assertEqualsWithDelta(now()->addMinutes(3)->getTimestamp(), $row->expires_at->getTimestamp(), 2);
        Mail::assertSent(GameSignInCode::class, fn (GameSignInCode $mail) => $mail->validMinutes === 3);
    }

    public function test_a_code_sent_to_one_address_opens_no_other(): void
    {
        $this->askFor();
        $code = $this->lastCode();

        $this->post(route('games.join.send'), ['email' => 'badrul@example.test']);

        // The session now expects badrul's code. Aina's digits are not it.
        $this->assertNotSame($code, $this->lastCode(), 'Two random codes matched; run the test again.');
        $this->enter($code)->assertSessionHasErrors('code');

        $this->assertNull($this->signedInPlayer());
    }

    public function test_somebody_who_has_played_before_goes_straight_back_in(): void
    {
        $player = $this->player(['email' => self::EMAIL, 'display_name' => 'Aina']);

        $this->askFor();

        $this->enter($this->lastCode())
            ->assertRedirect(route('games'))
            ->assertSessionHas('status', 'You are signed in as Aina.');

        $this->assertTrue($this->signedInPlayer()->is($player));
        $this->assertSame(1, GamePlayer::count());
    }

    public function test_an_address_is_one_player_whatever_its_capitals(): void
    {
        $player = $this->player(['email' => self::EMAIL, 'display_name' => 'Aina']);

        $this->askFor('AINA@example.test');
        $this->enter($this->lastCode());

        $this->assertTrue($this->signedInPlayer()->is($player));
        $this->assertSame(1, GamePlayer::count());
    }

    /* ---------------------------------------------------------------------
     | Limits
     * ------------------------------------------------------------------ */

    public function test_a_second_code_within_the_minute_is_refused_and_says_when(): void
    {
        $this->askFor();

        $this->travel(20)->seconds();

        $this->askFor()
            ->assertRedirect(route('games.verify'))
            ->assertSessionHasErrors(['code' => 'A code was sent to this address a moment ago. Use that one, or ask for another in 40 seconds.']);

        Mail::assertSentCount(1);
        $this->assertSame(1, GameLoginCode::count());

        // The page counts it down from the server's clock.
        $this->get(route('games.verify'))
            ->assertSee('data-resend="' . now()->addSeconds(40)->getTimestamp() . '"', false)
            ->assertSee('Send another code');

        // And the first code is still good.
        $this->enter($this->lastCode())->assertRedirect(route('games.me'));
    }

    public function test_after_the_minute_a_new_code_replaces_the_old_one(): void
    {
        $this->askFor();
        $first = $this->lastCode();

        $this->travel(61)->seconds();

        $this->askFor()->assertSessionHasNoErrors();

        Mail::assertSentCount(2);
        $second = $this->lastCode();

        $this->assertNotNull(GameLoginCode::orderBy('id')->first()->burned_at);

        if ($first !== $second) {
            $this->enter($first)->assertSessionHasErrors('code');
        }

        $this->enter($second)->assertRedirect(route('games.me'));
    }

    public function test_one_network_is_only_sent_so_many_codes_an_hour(): void
    {
        GameSettings::put('codes_per_ip_per_hour', '5');
        GameSettings::flush();

        foreach (range(1, 5) as $n) {
            $this->askFor("visitor{$n}@example.test")->assertSessionHasNoErrors();
        }

        $this->askFor('visitor6@example.test')
            ->assertRedirect(route('games.join'))
            ->assertSessionHasErrors(['email' => 'Too many codes have been requested from this network in the last hour. Ask the staff at the booth for a pass, or try again later.']);

        Mail::assertSentCount(5);

        // Another network is not affected.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->post(route('games.join.send'), ['email' => 'visitor7@example.test'])
            ->assertSessionHasNoErrors();

        // And the hour passes.
        $this->travel(61)->minutes();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->post(route('games.join.send'), ['email' => 'visitor6@example.test'])
            ->assertSessionHasNoErrors();
    }

    public function test_one_phone_hammering_the_forms_is_slowed_and_the_next_phone_is_not(): void
    {
        // A browser is told apart by its session cookie, so the test has to
        // carry one: without it every request here would look like a new phone.
        $cookie = config('session.cookie');
        $this->withCookie($cookie, str_repeat('a', 40));

        // Twenty a minute for one browser, across all the games forms together.
        foreach (range(1, 20) as $n) {
            $this->post(route('games.verify.check'), ['email' => 'aina@example.test', 'code' => '000000'])->assertRedirect();
        }

        $this->post(route('games.verify.check'), ['email' => 'aina@example.test', 'code' => '000000'])->assertTooManyRequests();
        $this->post(route('games.join.send'), ['email' => 'aina@example.test'])->assertTooManyRequests();

        Mail::assertNothingSent();

        // Somebody else in the same queue, behind the same venue address, is a
        // different browser and has their own twenty.
        $this->withCookie($cookie, str_repeat('b', 40));

        $this->post(route('games.join.send'), ['email' => 'badrul@example.test'])->assertRedirect(route('games.verify'));
    }

    public function test_a_code_that_could_not_be_sent_does_not_block_trying_again(): void
    {
        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('Connection to smtp.internal.example:465 refused for user mailer@internal'));

        $response = $this->askFor()
            ->assertRedirect(route('games.join'))
            ->assertSessionHasErrors(['email' => 'The code could not be sent just now. Try again, or ask the staff at the booth for a pass.']);

        // What the mail server said stays in the log.
        $this->assertStringNotContainsString('smtp.internal', session('errors')->first('email'));

        $failed = GameLoginCode::firstOrFail();

        $this->assertNull($failed->sent_at);
        $this->assertNotNull($failed->burned_at);

        // Straight away, no minute to wait: nothing was sent, so nothing is counted.
        // The mail server is back: take the broken stand-in out first.
        $this->app->forgetInstance('mail.manager');
        Mail::clearResolvedInstance('mail.manager');
        Mail::fake();

        $this->askFor()->assertRedirect(route('games.verify'))->assertSessionHasNoErrors();
        $this->enter($this->lastCode())->assertRedirect(route('games.me'));
    }

    public function test_the_code_that_failed_to_send_cannot_be_entered(): void
    {
        $codes = $this->app->make(PlayerLoginCodes::class);

        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('down'));

        try {
            $codes->issue(self::EMAIL);
            $this->fail('A failed send should have been reported.');
        } catch (\App\Services\Games\LoginCodeNotSent) {
            // expected
        }

        $this->assertFalse($codes->hasPending(self::EMAIL));
        $this->assertSame(LoginCodeCheck::NONE, $codes->verify(self::EMAIL, '123456')->outcome);
        $this->assertNull($codes->retryAt(self::EMAIL));
    }

    /* ---------------------------------------------------------------------
     | A display name
     * ------------------------------------------------------------------ */

    public function test_a_new_player_chooses_a_name_and_carries_on(): void
    {
        $player = $this->asPlayer($this->player(['display_name' => null]));

        $this->put(route('games.me.update'), ['display_name' => '  Speedy   Aina '])
            ->assertRedirect(route('games.me'))
            ->assertSessionHas('status', 'You are playing as Speedy Aina.');

        $this->assertSame('Speedy Aina', $player->refresh()->display_name);

        $this->get(route('games.me'))
            ->assertOk()
            ->assertSee('Speedy Aina')
            ->assertSee('Change Name')
            ->assertSee('Challenges You Have Joined')
            ->assertSee($player->email);
    }

    public function test_a_name_is_three_to_twenty_characters(): void
    {
        $player = $this->asPlayer($this->player(['display_name' => null]));

        foreach (['', 'Al', str_repeat('a', 21)] as $bad) {
            $this->from(route('games.me'))->put(route('games.me.update'), ['display_name' => $bad])
                ->assertRedirect(route('games.me'))
                ->assertSessionHasErrors('display_name');
        }

        $this->assertNull($player->refresh()->display_name);

        foreach (['Ali', str_repeat('a', 20), 'Nur Aina', 'aina_92', 'J.Lee', 'Siti-Nor', '李小龙'] as $good) {
            $this->put(route('games.me.update'), ['display_name' => $good])->assertSessionHasNoErrors();
            $this->assertSame($good, $player->refresh()->display_name);
        }
    }

    public function test_a_name_is_letters_and_numbers_with_plain_separators(): void
    {
        $player = $this->asPlayer($this->player(['display_name' => 'Before']));

        foreach (['<b>Aina</b>', 'aina@example.test', '-Aina', 'Aina!', 'Ai  .na', '=SUM(A1)', 'Aina_'] as $bad) {
            $this->put(route('games.me.update'), ['display_name' => $bad])->assertSessionHasErrors('display_name');
        }

        $this->assertSame('Before', $player->refresh()->display_name);
    }

    public function test_a_name_already_taken_is_refused_whatever_its_capitals(): void
    {
        $this->player(['display_name' => 'Speedy Aina']);
        $player = $this->asPlayer($this->player(['display_name' => null]));

        foreach (['Speedy Aina', 'speedy aina', 'SPEEDY  AINA'] as $taken) {
            $this->put(route('games.me.update'), ['display_name' => $taken])
                ->assertSessionHasErrors(['display_name' => 'Somebody is already playing under that name. Choose another.']);
        }

        $this->assertNull($player->refresh()->display_name);
    }

    public function test_a_player_may_keep_or_recapitalise_their_own_name(): void
    {
        $player = $this->asPlayer($this->player(['display_name' => 'speedy aina']));

        $this->put(route('games.me.update'), ['display_name' => 'Speedy Aina'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Your name is changed.');

        $this->assertSame('Speedy Aina', $player->refresh()->display_name);
    }

    public function test_a_player_without_a_name_is_taken_to_choose_one_before_anything_else(): void
    {
        $challenge = $this->opened();
        $this->asPlayer($this->player(['display_name' => null]));

        $this->post(route('games.enrol', $challenge), ['accept' => '1'])->assertRedirect(route('games.me'));

        $this->assertSame(0, \App\Models\GameEnrolment::count());

        // The name page itself, and the way out, stay reachable.
        $this->get(route('games.me'))->assertOk();
        $this->post(route('games.logout'))->assertRedirect(route('games'));
    }

    /* ---------------------------------------------------------------------
     | Not signed in
     * ------------------------------------------------------------------ */

    public function test_a_visitor_is_sent_to_the_games_sign_in_and_never_the_staff_one(): void
    {
        $response = $this->get(route('games.me'));

        $response->assertRedirect(route('games.join'));
        $this->assertStringNotContainsString('/admin', $response->headers->get('Location'));

        $this->put(route('games.me.update'), ['display_name' => 'Somebody'])->assertRedirect(route('games.join'));
        $this->post(route('games.logout'))->assertRedirect(route('games.join'));
    }

    public function test_a_staff_session_is_not_a_player(): void
    {
        $this->actingAs($this->superAdmin());

        $this->get(route('games.me'))->assertRedirect(route('games.join'));
    }

    public function test_a_player_session_is_not_a_staff_session(): void
    {
        $this->asPlayer();

        $this->get(route('admin.games.challenges.index'))->assertRedirect(route('admin.login'));
    }

    public function test_after_signing_in_a_visitor_arrives_where_they_were_going(): void
    {
        $challenge = $this->opened();
        auth()->logout();

        $this->player(['email' => self::EMAIL, 'display_name' => 'Aina']);

        // The Join button on a challenge page.
        $this->get(route('games.join', ['challenge' => $challenge->slug]))->assertOk();

        $this->askFor();
        $this->enter($this->lastCode())->assertRedirect(route('games.challenge', $challenge));
    }

    public function test_a_new_visitor_arrives_there_too_once_they_have_a_name(): void
    {
        $challenge = $this->opened();
        auth()->logout();

        $this->get(route('games.join', ['challenge' => $challenge->slug]));
        $this->askFor();
        $this->enter($this->lastCode())->assertRedirect(route('games.me'));

        $this->get(route('games.me'))->assertSee('Save And Continue');

        $this->put(route('games.me.update'), ['display_name' => 'Aina'])
            ->assertRedirect(route('games.challenge', $challenge));
    }

    public function test_where_to_go_next_cannot_be_pointed_off_the_site(): void
    {
        $this->player(['email' => self::EMAIL, 'display_name' => 'Aina']);

        // Neither a challenge that does not exist, nor one still being prepared,
        // nor an address planted in the session by hand.
        $draft = $this->draft();
        auth()->logout();

        $this->get(route('games.join', ['challenge' => 'https://evil.example/games/x']))->assertOk();
        $this->get(route('games.join', ['challenge' => $draft->slug]))->assertOk();

        $this->withSession(['games' => ['destination' => 'https://evil.example/games/me']]);

        $this->askFor();
        $this->enter($this->lastCode())->assertRedirect(route('games'));
    }

    public function test_somebody_already_signed_in_is_not_asked_again(): void
    {
        $this->asPlayer();

        $this->get(route('games.join'))->assertRedirect(route('games.me'));
        $this->get(route('games.verify'))->assertRedirect(route('games.me'));
    }

    /* ---------------------------------------------------------------------
     | Signing out
     * ------------------------------------------------------------------ */

    public function test_signing_out_ends_the_player_session_only(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin);
        $this->asPlayer();

        $this->post(route('games.logout'))
            ->assertRedirect(route('games'))
            ->assertSessionHas('status', 'You are signed out on this device.');

        $this->assertNull($this->signedInPlayer());

        // A staff member trying the game in the same browser is still staff.
        $this->assertAuthenticatedAs($admin, 'web');
        $this->get(route('games.me'))->assertRedirect(route('games.join'));
    }

    /* ---------------------------------------------------------------------
     | Banned
     * ------------------------------------------------------------------ */

    public function test_a_banned_player_is_told_only_after_proving_the_address(): void
    {
        $this->player(['email' => self::EMAIL, 'banned_at' => now(), 'banned_reason' => 'Automated runs']);

        // The first screen says nothing: anybody can type an address there.
        $this->askFor()->assertRedirect(route('games.verify'))->assertSessionHasNoErrors();

        $this->enter($this->lastCode())
            ->assertRedirect(route('games.join'))
            ->assertSessionHasErrors(['email' => 'This player may no longer take part. If you think that is a mistake, speak to the staff at the booth.']);

        $this->assertNull($this->signedInPlayer());

        // The reason is for staff, not for the page.
        $this->get(route('games.join'))->assertDontSee('Automated runs');
    }

    public function test_a_player_banned_while_signed_in_is_signed_out_at_the_next_page(): void
    {
        $player = $this->asPlayer();

        $this->get(route('games.me'))->assertOk();

        $player->forceFill(['banned_at' => now(), 'banned_reason' => 'x'])->save();

        $this->get(route('games.me'))
            ->assertRedirect(route('games.join'))
            ->assertSessionHasErrors('email');

        $this->assertNull($this->signedInPlayer());
    }

    /* ---------------------------------------------------------------------
     | Seen
     * ------------------------------------------------------------------ */

    public function test_when_a_player_was_last_seen_is_kept_roughly_and_not_on_every_page(): void
    {
        $player = $this->asPlayer($this->player(['last_seen_at' => now()]));

        $this->travel(2)->minutes();
        $this->get(route('games.me'));

        $this->assertEqualsWithDelta(now()->subMinutes(2)->getTimestamp(), $player->refresh()->last_seen_at->getTimestamp(), 2);

        $this->travel(4)->minutes();
        $this->get(route('games.me'));

        $this->assertEqualsWithDelta(now()->getTimestamp(), $player->refresh()->last_seen_at->getTimestamp(), 2);
        $this->assertSame('127.0.0.1', $player->last_ip);
    }
}
