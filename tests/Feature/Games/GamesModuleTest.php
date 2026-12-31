<?php

namespace Tests\Feature\Games;

use App\Games\GameRegistry;
use App\Games\Rally\RallyGame;
use App\Models\ActivityLog;
use App\Models\AuditLog;
use App\Models\Game;
use App\Support\Games\GameSettings;
use Database\Seeders\GameCatalogueSeeder;
use RuntimeException;

/**
 * The frame of the Games module: the catalogue, the registry, the master switch,
 * the six admin screens and the one public page.
 *
 * Nothing can be played through the platform yet. What is proven here is that
 * the frame is the right shape to build on: staff reach exactly the screens
 * their role allows, the public reaches nothing until the switch is on, and a
 * site with the module installed and unused behaves as it did before.
 */
class GamesModuleTest extends GamesTestCase
{
    private const SCREENS = [
        'admin.games.challenges.index',
        'admin.games.leaderboard.index',
        'admin.games.winners.index',
        'admin.games.players.index',
        'admin.games.catalogue.index',
        'admin.games.pictures.index',
        'admin.games.settings.index',
    ];

    /* ---------------------------------------------------------------------
     | Catalogue and registry
     * ------------------------------------------------------------------ */

    public function test_the_catalogue_is_seeded_with_the_rally_game(): void
    {
        $rally = Game::where('slug', 'rally')->first();

        $this->assertNotNull($rally);
        $this->assertSame('Smart Rally', $rally->name);
        $this->assertSame(Game::TIME_ASC, $rally->result_kind);
        $this->assertTrue($rally->is_active);

        // The puzzle ships too, offered on the challenge form like the rally.
        $puzzle = Game::where('slug', 'puzzle')->first();

        $this->assertNotNull($puzzle);
        $this->assertSame('Smart Puzzle', $puzzle->name);
        $this->assertTrue($puzzle->is_active);

        // And chess against the computer.
        $chess = Game::where('slug', 'chess')->first();

        $this->assertNotNull($chess);
        $this->assertSame('Smart Chess', $chess->name);
        $this->assertSame(Game::TIME_ASC, $chess->result_kind);
        $this->assertSame(4, Game::count());
    }

    public function test_seeding_again_keeps_what_staff_changed(): void
    {
        Game::where('slug', 'rally')->update(['name' => 'Borneo Rally', 'is_active' => false]);

        $this->seed(GameCatalogueSeeder::class);

        $rally = Game::where('slug', 'rally')->firstOrFail();

        $this->assertSame('Borneo Rally', $rally->name);
        $this->assertFalse($rally->is_active);
        $this->assertSame(4, Game::count());
    }

    public function test_the_registry_finds_the_class_that_runs_a_game(): void
    {
        $definition = GameRegistry::for(Game::where('slug', 'rally')->firstOrFail());

        $this->assertInstanceOf(RallyGame::class, $definition);
        $this->assertSame('1:39.243', $definition->formatResult(99243));
    }

    public function test_a_game_with_no_class_fails_with_a_message_that_says_what_to_do(): void
    {
        $orphan = Game::create(['slug' => 'darts', 'name' => 'Darts', 'result_kind' => Game::SCORE_DESC]);

        $this->assertFalse(GameRegistry::has('darts'));

        try {
            GameRegistry::for($orphan);
            $this->fail('A game with no class must not resolve.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('"darts"', $exception->getMessage());
            $this->assertStringContainsString('config/games.php', $exception->getMessage());
        }
    }

    public function test_a_slug_mapped_to_something_that_is_not_a_game_is_refused(): void
    {
        config(['games.definitions.darts' => Game::class]);

        $this->assertFalse(GameRegistry::has('darts'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('does not implement');

        GameRegistry::forSlug('darts');
    }

    public function test_a_class_filed_under_another_games_slug_is_refused(): void
    {
        config(['games.definitions.darts' => RallyGame::class]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('says its slug is "rally"');

        GameRegistry::forSlug('darts');
    }

    /* ---------------------------------------------------------------------
     | The master switch
     * ------------------------------------------------------------------ */

    public function test_the_module_is_switched_off_until_somebody_switches_it_on(): void
    {
        $this->assertFalse(GameSettings::enabled());
        $this->assertSame('0', GameSettings::DEFAULTS['enabled']);
    }

    public function test_the_public_games_page_is_a_404_while_the_switch_is_off(): void
    {
        $this->get('/games')->assertNotFound();
    }

    public function test_the_404_is_the_same_for_a_signed_in_administrator(): void
    {
        $this->actingAs($this->superAdmin())->get('/games')->assertNotFound();
    }

    public function test_the_public_games_page_opens_once_the_switch_is_on(): void
    {
        $this->switchGames(true);

        $this->get('/games')
            ->assertOk()
            ->assertSee('No challenge is running right now');
    }

    public function test_every_admin_screen_still_opens_while_the_switch_is_off(): void
    {
        $this->actingAs($this->superAdmin());

        foreach (self::SCREENS as $screen) {
            $this->get(route($screen))
                ->assertOk()
                // And says so, because off is easy to forget.
                ->assertSee($screen === 'admin.games.settings.index' ? 'Master Switch' : 'Games are switched off.');
        }
    }

    public function test_the_switched_off_notice_goes_once_the_switch_is_on(): void
    {
        $this->switchGames(true);

        $this->actingAs($this->superAdmin())
            ->get(route('admin.games.challenges.index'))
            ->assertOk()
            ->assertDontSee('Games are switched off.');
    }

    /* ---------------------------------------------------------------------
     | Who reaches which screen
     * ------------------------------------------------------------------ */

    public function test_a_guest_is_sent_to_sign_in(): void
    {
        foreach (self::SCREENS as $screen) {
            $this->get(route($screen))->assertRedirect(route('admin.login'));
        }
    }

    public function test_every_screen_is_refused_without_its_permission(): void
    {
        // A referee is a real admin account with no Games permission at all.
        $this->actingAs($this->userWithRole('referee'));

        foreach (self::SCREENS as $screen) {
            $this->get(route($screen))->assertForbidden();
        }
    }

    public function test_a_game_marshal_reaches_four_screens_and_is_refused_the_two_that_configure(): void
    {
        $this->actingAs($this->userWithRole('game-marshal'));

        foreach (array_slice(self::SCREENS, 0, 4) as $screen) {
            $this->get(route($screen))->assertOk();
        }

        $this->get(route('admin.games.catalogue.index'))->assertForbidden();
        $this->get(route('admin.games.settings.index'))->assertForbidden();
        $this->get(route('admin.games.catalogue.test', 'rally'))->assertForbidden();
    }

    /* ---------------------------------------------------------------------
     | Settings
     * ------------------------------------------------------------------ */

    public function test_each_settings_tab_opens(): void
    {
        $this->actingAs($this->superAdmin());

        foreach (['general' => 'Master Switch', 'signin' => 'Sign-in Code', 'defaults' => 'Points table', 'fairplay' => 'Clock tolerance'] as $tab => $text) {
            $this->get(route('admin.games.settings.index', ['tab' => $tab]))->assertOk()->assertSee($text);
        }
    }

    public function test_switching_the_module_on_from_settings_opens_the_public_page_and_is_logged(): void
    {
        $this->actingAs($this->superAdmin());

        $this->put(route('admin.games.settings.update', 'general'), [
            'enabled' => '1',
            'board_poll_seconds' => '15',
            'closed_listing_days' => '7',
        ])->assertRedirect(route('admin.games.settings.index', ['tab' => 'general']));

        GameSettings::flush();

        $this->assertTrue(GameSettings::enabled());
        $this->assertSame(15, GameSettings::boardPollSeconds());
        $this->assertSame(7, GameSettings::closedListingDays());

        $this->assertTrue(ActivityLog::where('action', 'games.settings.update')->exists());
        $this->assertTrue(AuditLog::where('event', 'settings.updated')->exists());

        $this->get('/games')->assertOk();
    }

    public function test_switching_it_off_again_closes_the_public_page(): void
    {
        $this->switchGames(true);
        $this->actingAs($this->superAdmin());

        // What the form sends when the box is unticked: only the hidden field.
        $this->put(route('admin.games.settings.update', 'general'), [
            'enabled' => '0',
            'board_poll_seconds' => '10',
            'closed_listing_days' => '30',
        ])->assertSessionHasNoErrors();

        GameSettings::flush();

        $this->assertFalse(GameSettings::enabled());
        $this->get('/games')->assertNotFound();
    }

    public function test_a_tab_saves_only_its_own_keys(): void
    {
        $this->actingAs($this->superAdmin());

        // Posted to Sign-in, with the master switch smuggled in alongside.
        $this->put(route('admin.games.settings.update', 'signin'), [
            'code_ttl_minutes' => '5',
            'code_max_attempts' => '4',
            'code_resend_seconds' => '90',
            'codes_per_ip_per_hour' => '100',
            'enabled' => '1',
        ])->assertSessionHasNoErrors();

        GameSettings::flush();

        $this->assertSame(5, GameSettings::codeTtlMinutes());
        $this->assertFalse(GameSettings::enabled());
    }

    public function test_the_defaults_tab_saves_what_a_new_challenge_will_start_with(): void
    {
        $this->actingAs($this->superAdmin());

        $this->put(route('admin.games.settings.update', 'defaults'), [
            'round_minutes' => '30',
            'attempts_per_round' => '5',
            'entry_cutoff_seconds' => '120',
            'points_table' => '10,6 , 3,1',
            'participation_points' => '0',
            'round_prize_places' => '2',
            'overall_prize_places' => '5',
            'one_round_prize_per_player' => '0',
        ])->assertSessionHasNoErrors();

        GameSettings::flush();

        $this->assertSame([
            'round_minutes' => 30,
            'attempts_per_round' => 5,
            'entry_cutoff_seconds' => 120,
            'points_table' => [1 => 10, 2 => 6, 3 => 3, 4 => 1],
            'participation_points' => 0,
            'round_prize_places' => 2,
            'overall_prize_places' => 5,
            'one_round_prize_per_player' => false,
        ], GameSettings::challengeDefaults());

        // Written back tidied.
        $this->assertSame('10, 6, 3, 1', GameSettings::get('points_table'));
    }

    public function test_a_points_table_that_rises_is_refused_and_nothing_is_saved(): void
    {
        $this->actingAs($this->superAdmin());

        $this->from(route('admin.games.settings.index', ['tab' => 'defaults']))
            ->put(route('admin.games.settings.update', 'defaults'), [
                'round_minutes' => '30',
                'attempts_per_round' => '5',
                'entry_cutoff_seconds' => '120',
                'points_table' => '10, 12, 3',
                'participation_points' => '1',
                'round_prize_places' => '1',
                'overall_prize_places' => '3',
                'one_round_prize_per_player' => '1',
            ])
            ->assertSessionHasErrors('points_table');

        GameSettings::flush();

        $this->assertSame(60, GameSettings::challengeDefaults()['round_minutes']);
    }

    public function test_an_entry_cut_off_under_a_minute_is_refused(): void
    {
        $this->actingAs($this->superAdmin());

        $this->put(route('admin.games.settings.update', 'defaults'), [
            'round_minutes' => '60',
            'attempts_per_round' => '3',
            'entry_cutoff_seconds' => '30',
            'points_table' => '25, 18',
            'participation_points' => '1',
            'round_prize_places' => '1',
            'overall_prize_places' => '3',
            'one_round_prize_per_player' => '1',
        ])->assertSessionHasErrors('entry_cutoff_seconds');
    }

    public function test_viewing_settings_does_not_allow_saving_them(): void
    {
        // A viewer holds games.settings.view and not games.settings.update.
        $this->actingAs($this->userWithRole('viewer'));

        $this->get(route('admin.games.settings.index'))
            ->assertOk()
            ->assertSee('can view these settings but not change them');

        $this->put(route('admin.games.settings.update', 'general'), [
            'enabled' => '1',
            'board_poll_seconds' => '10',
            'closed_listing_days' => '30',
        ])->assertForbidden();

        GameSettings::flush();

        $this->assertFalse(GameSettings::enabled());
    }

    public function test_an_unknown_settings_tab_is_a_404(): void
    {
        $this->actingAs($this->superAdmin())
            ->put(route('admin.games.settings.update', 'nonsense'), ['enabled' => '1'])
            ->assertNotFound();
    }

    /* ---------------------------------------------------------------------
     | Catalogue and Test Drive
     * ------------------------------------------------------------------ */

    public function test_the_catalogue_lists_the_game_with_a_test_drive(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('admin.games.catalogue.index'))
            ->assertOk()
            ->assertSee('Smart Rally')
            ->assertSee('Fastest time wins')
            ->assertSee(route('admin.games.catalogue.test', 'rally'));
    }

    public function test_a_game_can_be_switched_off_and_on_and_both_are_logged(): void
    {
        $this->actingAs($this->superAdmin());

        $this->put(route('admin.games.catalogue.update', 'rally'), ['is_active' => '0'])
            ->assertRedirect(route('admin.games.catalogue.index'));

        $this->assertFalse(Game::where('slug', 'rally')->firstOrFail()->is_active);
        $this->assertSame(1, ActivityLog::where('action', 'games.catalogue.update')->count());
        $this->assertSame(1, AuditLog::where('event', 'game.updated')->count());

        $this->put(route('admin.games.catalogue.update', 'rally'), ['is_active' => '1']);

        $this->assertTrue(Game::where('slug', 'rally')->firstOrFail()->is_active);
        $this->assertSame(2, ActivityLog::where('action', 'games.catalogue.update')->count());
    }

    public function test_viewing_the_catalogue_does_not_allow_changing_it(): void
    {
        $this->actingAs($this->userWithRole('viewer'));

        $this->get(route('admin.games.catalogue.index'))->assertOk()->assertDontSee('Switch Off');

        $this->put(route('admin.games.catalogue.update', 'rally'), ['is_active' => '0'])->assertForbidden();

        $this->assertTrue(Game::where('slug', 'rally')->firstOrFail()->is_active);
    }

    public function test_test_drive_loads_the_games_own_client_on_a_page_of_its_own(): void
    {
        $response = $this->actingAs($this->superAdmin())->get(route('admin.games.catalogue.test', 'rally'));

        $response->assertOk();
        $response->assertSee('id="rally-root"', false);
        $response->assertSee('Test Drive');

        // Not the admin layout: no sidebar around the game.
        $response->assertDontSee('Roles Management');
    }

    public function test_test_drive_works_with_the_switch_off_and_the_game_switched_off(): void
    {
        Game::where('slug', 'rally')->update(['is_active' => false]);

        $this->assertFalse(GameSettings::enabled());

        $this->actingAs($this->superAdmin())
            ->get(route('admin.games.catalogue.test', 'rally'))
            ->assertOk();
    }

    public function test_test_drive_for_a_game_with_no_class_is_a_404_and_the_catalogue_says_why(): void
    {
        Game::create(['slug' => 'darts', 'name' => 'Darts', 'result_kind' => Game::SCORE_DESC]);

        $this->actingAs($this->superAdmin());

        $this->get(route('admin.games.catalogue.test', 'darts'))->assertNotFound();
        $this->get(route('admin.games.catalogue.index'))->assertOk()->assertSee('Not installed');
    }

    public function test_an_empty_catalogue_says_which_command_fills_it(): void
    {
        Game::query()->delete();

        $this->actingAs($this->superAdmin())
            ->get(route('admin.games.catalogue.index'))
            ->assertOk()
            ->assertSee('GameCatalogueSeeder');
    }

    /* ---------------------------------------------------------------------
     | Installed and unused
     * ------------------------------------------------------------------ */

    public function test_with_the_module_unused_the_rest_of_the_site_answers_as_it_did(): void
    {
        Game::query()->delete();

        $this->get('/')->assertOk()->assertDontSee('href="' . url('/games') . '"', false);

        $this->actingAs($this->superAdmin())->get(route('admin.dashboard'))->assertOk();
    }

    public function test_the_temporary_prototype_address_is_gone(): void
    {
        $this->actingAs($this->superAdmin())->get('/admin/games/prototype')->assertNotFound();
    }
}
