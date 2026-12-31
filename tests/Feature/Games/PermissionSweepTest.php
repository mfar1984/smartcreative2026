<?php

namespace Tests\Feature\Games;

use App\Http\Middleware\EnsurePermission;
use App\Models\GameChallenge;
use App\Models\GameWinner;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Finder\Finder;

/**
 * Every admin Games route, refused to anybody without its permission, twice:
 * once by the route's middleware and once by the action itself with that
 * middleware taken away.
 *
 * Walks the routes the application really registers rather than a list kept
 * here, so a route added later without a permission fails this test instead of
 * going unnoticed.
 */
class PermissionSweepTest extends GamesTestCase
{
    /** What the Game Marshal may change. Everything else they can do is reading. */
    private const MARSHAL_CHANGES = ['admin.games.players.pass', 'admin.games.winners.claim'];

    /** @var array<string, User> one user per permission withheld */
    private array $without = [];

    private array $parameters = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->clockTo('09:00:00');

        $challenge = $this->opened();
        $player = $this->player();
        $round = $challenge->rounds()->where('sequence', 1)->firstOrFail();
        $attempt = $this->recordRun($challenge, $player, 1, 80000, '10:20:00');

        $winner = GameWinner::forceCreate([
            'game_challenge_id' => $challenge->id,
            'round_sequence' => 1,
            'game_player_id' => $player->id,
            'place' => 1,
            'prize_label' => 'RM50 voucher',
            'display_name' => $player->display_name,
            'figures' => ['rank' => 1, 'points' => 25],
            'is_shown' => true,
            'confirmed_at' => now(),
        ]);

        // A chess tournament taking players, with one game laid out.
        $chess = \App\Models\ChessTournament::create([
            'name' => 'Sweep Cup', 'slug' => 'sweep-cup', 'status' => 'registration',
            'light_pieces' => ['silver'], 'dark_pieces' => ['gold'],
        ]);
        $pairing = \App\Models\ChessPairing::create([
            'chess_tournament_id' => $chess->id, 'stage' => 'league', 'round' => 1, 'slot' => 1,
            'key' => 'R1.1', 'label' => 'Round 1 · Board 1', 'a_id' => $player->id, 'status' => 'pending',
        ]);

        // A quiz in its lobby, with a question in its set and one player.
        $set = \App\Models\QuizSet::create(['name' => 'Sweep Set']);
        $question = $set->questions()->create([
            'position' => 1, 'text' => 'Sweep?', 'answers' => ['A', 'B', 'C', 'D'], 'correct' => 0, 'seconds' => 20, 'points' => 'standard',
        ]);
        $quiz = \App\Models\QuizSession::create([
            'quiz_set_id' => $set->id, 'name' => 'Sweep Quiz', 'code' => '135790', 'status' => 'lobby',
            'questions' => [$question->forSession()],
        ]);
        $quizPlayer = $quiz->players()->create([
            'name' => 'Sweeper', 'name_key' => 'sweeper', 'token_hash' => hash('sha256', 'sweep'),
        ]);

        // A Smart Words tournament taking players, with one game laid out, and one change to its word list.
        $words = \App\Models\WordTournament::create(['name' => 'Sweep Words', 'slug' => 'sweep-words', 'status' => 'registration']);
        $wordPairing = \App\Models\WordPairing::create([
            'word_tournament_id' => $words->id, 'stage' => 'league', 'round' => 1, 'slot' => 1,
            'key' => 'R1.1', 'label' => 'Round 1 · Board 1', 'a_id' => $player->id, 'status' => 'pending',
        ]);
        $change = \App\Models\WordChange::create(['language' => 'ms', 'word' => 'SAPU', 'change' => 'added']);

        $this->parameters = [
            'picture' => \App\Models\GamePuzzlePicture::create([
                'name' => 'Expo Poster',
                'path' => 'games/puzzle/' . sha1('sweep') . '.webp',
                'thumb_path' => 'games/puzzle/thumbs/' . sha1('sweep') . '.jpg',
                'width' => 800,
                'height' => 1000,
                'bytes' => 7,
            ]),
            'game' => $this->rally(),
            'challenge' => $challenge,
            'round' => $round,
            'attempt' => $attempt,
            'player' => $player,
            'winner' => $winner,
            'tab' => 'general',
            'chess' => $chess,
            'pairing' => $pairing,
            'index' => 0,
            'quiz' => $quiz,
            'set' => $set,
            'question' => $question,
            'quizPlayer' => $quizPlayer,
            'words' => $words,
            'wordPairing' => $wordPairing,
            'change' => $change,
        ];
    }

    public function test_every_admin_games_route_names_one_games_permission(): void
    {
        $routes = $this->gamesRoutes();

        $this->assertGreaterThanOrEqual(36, count($routes));

        foreach ($routes as $route) {
            $this->assertMatchesRegularExpression(
                '/^games\.[a-z]+\.[a-z]+$/',
                (string) $this->permissionOf($route),
                sprintf('%s has no single games permission on its route.', $route->getName()),
            );
        }
    }

    public function test_the_route_refuses_anybody_without_its_permission(): void
    {
        foreach ($this->gamesRoutes() as $route) {
            $this->actingAs($this->userWithout($this->permissionOf($route)));

            $this->hit($route)->assertForbidden();
        }
    }

    public function test_the_action_refuses_them_too_when_the_route_check_is_missing(): void
    {
        $this->withoutMiddleware(EnsurePermission::class);

        foreach ($this->gamesRoutes() as $route) {
            $this->actingAs($this->userWithout($this->permissionOf($route)));

            $response = $this->hit($route);

            $this->assertSame(
                403,
                $response->getStatusCode(),
                sprintf('%s answered %d with its route permission taken away.', $route->getName(), $response->getStatusCode()),
            );
        }
    }

    public function test_the_game_marshal_can_hand_over_prizes_and_issue_booth_passes_and_change_nothing_else(): void
    {
        $marshal = $this->userWithRole('game-marshal');
        $allowedChanges = [];

        foreach ($this->gamesRoutes() as $route) {
            $this->actingAs($marshal);

            $status = $this->hit($route)->getStatusCode();
            $mayChange = ! in_array('GET', $route->methods(), true);

            if ($marshal->hasPermission($this->permissionOf($route))) {
                $this->assertNotSame(403, $status, sprintf('The marshal was refused %s.', $route->getName()));

                if ($mayChange) {
                    $allowedChanges[] = $route->getName();
                }
            } else {
                $this->assertSame(403, $status, sprintf('The marshal was let into %s (%d).', $route->getName(), $status));
            }
        }

        sort($allowedChanges);

        $this->assertSame(self::MARSHAL_CHANGES, $allowedChanges);
    }

    public function test_nothing_in_the_games_module_reaches_for_the_tournament_models(): void
    {
        $folders = array_filter([
            app_path('Games'),
            app_path('Support/Games'),
            app_path('Services/Games'),
            app_path('Http/Controllers/Games'),
            app_path('Http/Controllers/Admin/Game'),
        ], 'is_dir');

        $files = (new Finder())->files()->name('*.php')->in($folders);

        foreach (glob(app_path('Models/Game*.php')) as $model) {
            $files->append([new \SplFileInfo($model)]);
        }

        $this->assertGreaterThan(20, iterator_count($files));

        foreach ($files as $file) {
            $this->assertDoesNotMatchRegularExpression(
                '/App\\\\Models\\\\Tournament|\bTournament[A-Z]?\w*::/',
                (string) file_get_contents($file->getRealPath()),
                $file->getRealPath() . ' refers to a Tournament model.',
            );
        }
    }

    /* ---------------------------------------------------------------------
     | Helpers
     * ------------------------------------------------------------------ */

    /** @return array<int, RouteDefinition> */
    private function gamesRoutes(): array
    {
        return array_values(array_filter(
            Route::getRoutes()->getRoutes(),
            fn (RouteDefinition $route) => str_starts_with((string) $route->getName(), 'admin.games.'),
        ));
    }

    private function permissionOf(RouteDefinition $route): ?string
    {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'permission:')) {
                return substr($middleware, strlen('permission:'));
            }
        }

        return null;
    }

    /** Somebody who holds every games permission but the one named. */
    private function userWithout(?string $permission): User
    {
        $key = (string) $permission;

        if (isset($this->without[$key])) {
            return $this->without[$key];
        }

        $role = Role::create([
            'slug' => 'all-games-but-' . str_replace('.', '-', $key),
            'name' => 'All games but ' . $key,
            'is_active' => true,
        ]);

        $role->permissions()->sync(
            Permission::where(fn ($query) => $query->where('group', 'Games')->orWhere('slug', Permission::ADMIN_ACCESS))
                ->where('slug', '!=', $key)
                ->pluck('id'),
        );

        return $this->without[$key] = $this->userWithRole($role->slug);
    }

    private function hit(RouteDefinition $route)
    {
        $method = collect($route->methods())->reject(fn ($verb) => $verb === 'HEAD')->first();

        $parameters = [];

        foreach ($route->parameterNames() as $name) {
            $this->assertArrayHasKey($name, $this->parameters, sprintf('No test value for {%s} in %s.', $name, $route->getName()));
            $parameters[$name] = $this->parameters[$name];
        }

        return $this->call($method, route($route->getName(), $parameters));
    }
}
