<?php

namespace Tests\Feature\Games;

use App\Models\GameLoginCode;
use App\Services\Games\PlayerLoginCodes;
use Illuminate\Support\Facades\Mail;

/**
 * What the policies promise about the games, held against what the code does.
 *
 * The figures are read from the code, not typed here, so changing how long
 * something is kept without changing the page fails a test.
 */
class PrivacyNoticeTest extends GamesTestCase
{
    public function test_the_privacy_policy_has_a_section_on_the_games(): void
    {
        $this->get(route('legal.privacy'))
            ->assertOk()
            ->assertSee('id="games"', false)
            ->assertSee('Games at our booths')
            ->assertSee('Sign‑in codes are deleted ' . PlayerLoginCodes::KEEP_DAYS . ' days after they were issued.')
            ->assertSee('never shown anywhere public')
            ->assertSee('Asking us to remove you');
    }

    public function test_the_cookie_policy_names_the_cookie_that_keeps_a_player_signed_in(): void
    {
        $days = intdiv((int) config('auth.guards.player.remember'), 60 * 24);

        $this->assertSame(30, $days);

        $this->get(route('legal.cookies'))
            ->assertOk()
            ->assertSee('remember_player_')
            ->assertSee($days . ' days');
    }

    public function test_sign_in_codes_older_than_the_policy_says_are_cleared_when_a_new_one_is_issued(): void
    {
        Mail::fake();

        $codes = $this->app->make(PlayerLoginCodes::class);

        $this->travelTo(now()->subDays(PlayerLoginCodes::KEEP_DAYS + 1));
        $codes->issue('old@example.test');
        $this->travelBack();

        $this->travelTo(now()->subDays(PlayerLoginCodes::KEEP_DAYS - 1));
        $codes->issue('recent@example.test');
        $this->travelBack();

        $this->assertSame(2, GameLoginCode::count());

        $codes->issue('today@example.test');

        $this->assertEqualsCanonicalizing(
            ['recent@example.test', 'today@example.test'],
            GameLoginCode::pluck('email')->all(),
        );
    }
}
