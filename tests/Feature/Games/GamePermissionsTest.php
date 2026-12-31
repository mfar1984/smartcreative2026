<?php

namespace Tests\Feature\Games;

use App\Models\Permission;
use App\Models\Role;

/**
 * The Games permissions, the Game Marshal role, and the sidebar that follows
 * from them.
 *
 * The sidebar is tested here rather than on its own because it has no logic of
 * its own to test: it shows a role exactly what that role may reach. What can go
 * wrong is a permission missing from a role, and that is found by asking the
 * sidebar.
 */
class GamePermissionsTest extends GamesTestCase
{
    private const ALL = [
        'games.challenges.view',
        'games.challenges.create',
        'games.challenges.update',
        'games.challenges.delete',
        'games.challenges.run',
        'games.leaderboard.view',
        'games.leaderboard.export',
        'games.results.void',
        'games.winners.view',
        'games.winners.confirm',
        'games.winners.claim',
        'games.players.view',
        'games.players.update',
        'games.players.ban',
        'games.players.export',
        'games.players.pass',
        'games.catalogue.view',
        'games.catalogue.update',
        'games.pictures.view',
        'games.pictures.manage',
        'games.settings.view',
        'games.settings.update',
    ];

    private const MARSHAL = [
        'admin.access',
        'games.challenges.view',
        'games.leaderboard.view',
        'games.winners.view',
        'games.winners.claim',
        'games.players.view',
        'games.players.pass',
    ];

    public function test_the_twenty_two_permissions_are_in_the_catalogue_under_games(): void
    {
        $seeded = Permission::where('group', 'Games')->orderBy('sort_order')->pluck('slug')->all();

        $this->assertCount(22, $seeded);
        $this->assertEqualsCanonicalizing(self::ALL, $seeded);
    }

    public function test_exporting_players_is_not_the_same_permission_as_viewing_them(): void
    {
        $view = Permission::where('slug', 'games.players.view')->firstOrFail();
        $export = Permission::where('slug', 'games.players.export')->firstOrFail();

        $this->assertSame('Players', $view->module);
        $this->assertSame('Players', $export->module);
        $this->assertNotSame($view->id, $export->id);
    }

    public function test_the_game_marshal_role_holds_its_seven_permissions_and_nothing_else(): void
    {
        $marshal = Role::where('slug', 'game-marshal')->firstOrFail();

        $this->assertSame('Game Marshal', $marshal->name);
        $this->assertEqualsCanonicalizing(self::MARSHAL, $marshal->permissions()->pluck('slug')->all());
    }

    public function test_a_fresh_install_gives_the_administrator_every_games_permission(): void
    {
        $administrator = Role::where('slug', 'administrator')->firstOrFail();
        $held = $administrator->permissions()->pluck('slug')->all();

        foreach (self::ALL as $slug) {
            $this->assertContains($slug, $held, $slug . ' must reach the administrator role.');
        }
    }

    public function test_an_administrator_role_that_predates_the_module_is_given_them_on_the_next_deployment(): void
    {
        $administrator = Role::where('slug', 'administrator')->firstOrFail();

        // The role as a site running last month's release has it.
        $administrator->permissions()->detach(Permission::where('group', 'Games')->pluck('id'));
        $this->assertFalse($administrator->permissions()->where('slug', 'games.challenges.view')->exists());

        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);

        $held = $administrator->permissions()->pluck('slug')->all();

        foreach (self::ALL as $slug) {
            $this->assertContains($slug, $held, $slug . ' must be backfilled, or the Games group is invisible in production.');
        }
    }

    public function test_a_viewer_role_that_predates_the_module_is_left_alone(): void
    {
        $viewer = Role::where('slug', 'viewer')->firstOrFail();

        $viewer->permissions()->detach(Permission::where('group', 'Games')->pluck('id'));

        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);

        $this->assertFalse(
            $viewer->permissions()->where('slug', 'like', 'games.%')->exists(),
            'What a read-only role may see on a running site is somebody\'s decision, not a deployment\'s.',
        );
    }

    public function test_the_roles_matrix_draws_the_games_section_with_its_modules(): void
    {
        $marshal = Role::where('slug', 'game-marshal')->firstOrFail();

        $response = $this->actingAs($this->superAdmin())
            ->get(route('admin.settings.roles.edit', $marshal));

        $response->assertOk();

        // The module rows, and the actions that have no column of their own.
        foreach (['Challenges', 'Leaderboard', 'Winners', 'Players', 'Catalogue', 'Game Settings'] as $module) {
            $response->assertSee($module);
        }

        foreach (Permission::where('group', 'Games')->pluck('id') as $id) {
            $response->assertSee('value="' . $id . '"', false);
        }
    }

    public function test_someone_with_no_games_permission_does_not_see_the_group(): void
    {
        $this->assertNull($this->gamesMenuFor($this->userWithRole('referee')));
    }

    public function test_the_group_holds_nine_items_in_order_for_somebody_who_may_see_them_all(): void
    {
        $this->assertSame(
            ['Challenges', 'Chess', 'Quiz', 'Words', 'Leaderboard', 'Winners', 'Players', 'Catalogue', 'Settings'],
            $this->gamesMenuFor($this->userWithRole('administrator')),
        );
    }

    public function test_a_game_marshal_sees_seven_items_and_no_configuration(): void
    {
        $this->assertSame(
            ['Challenges', 'Chess', 'Quiz', 'Words', 'Leaderboard', 'Winners', 'Players'],
            $this->gamesMenuFor($this->userWithRole('game-marshal')),
        );
    }

    public function test_the_games_group_sits_directly_after_tournament(): void
    {
        $keys = collect(\App\Support\AdminNavigation::for($this->superAdmin()))
            ->where('kind', 'section')
            ->flatMap(fn (array $section) => collect($section['items'])->pluck('key'))
            ->values()
            ->all();

        $this->assertSame(array_search('tournament', $keys, true) + 1, array_search('games', $keys, true));
    }

    public function test_a_game_marshal_lands_on_challenges_after_signing_in_and_not_on_a_403(): void
    {
        $marshal = $this->userWithRole('game-marshal');

        $response = $this->post(route('admin.login.attempt'), [
            'username' => $marshal->username,
            'password' => 'secret-password-1!',
        ]);

        $response->assertRedirect(route('admin.games.challenges.index'));

        $this->get(route('admin.games.challenges.index'))->assertOk();
    }

    public function test_an_administrator_still_lands_on_the_dashboard(): void
    {
        $admin = $this->userWithRole('administrator');

        $this->post(route('admin.login.attempt'), [
            'username' => $admin->username,
            'password' => 'secret-password-1!',
        ])->assertRedirect(route('admin.dashboard'));
    }
}
