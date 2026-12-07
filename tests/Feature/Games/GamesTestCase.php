<?php

namespace Tests\Feature\Games;

use App\Games\GameRegistry;
use App\Games\Rally\StageCatalogue;
use App\Models\Game;
use App\Models\GameChallenge;
use App\Models\Role;
use App\Models\Setting;
use App\Support\MailSettings;
use Carbon\CarbonImmutable;
use App\Models\User;
use App\Support\Games\GameSettings;
use App\Support\Games\PublicGames;
use Database\Seeders\GameCatalogueSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * What every Games test starts from: the roles and the catalogue as a deployment
 * leaves them, and nothing remembered from the test before.
 */
abstract class GamesTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Both are memoised in statics, and a static outlives a test. Without
        // this, a test that switches the module on leaves it on for the next.
        GameSettings::flush();
        GameRegistry::flush();
        MailSettings::flush();
        PublicGames::flush();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(GameCatalogueSeeder::class);

        $this->app->instance(StageCatalogue::class, new StageCatalogue(self::oneStageCatalogue()));
    }

    /**
     * A catalogue holding only s01, the stage the recorded runs under
     * tests/Fixtures/rally were driven on.
     *
     * The real catalogue shuffles twelve stages by challenge id, so which one a
     * test's round lands on would depend on an auto-increment. Built from the
     * committed files rather than kept as a copy, so it is always the stage the
     * game actually ships.
     */
    private static function oneStageCatalogue(): string
    {
        static $folder = null;

        if ($folder !== null) {
            return $folder;
        }

        $real = base_path('resources/games/rally');
        $manifest = json_decode((string) file_get_contents($real . '/stages.json'), true);
        $manifest['stages'] = array_values(array_filter($manifest['stages'], fn (array $stage) => $stage['id'] === 's01'));

        $folder = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sc-rally-one-stage-' . getmypid();

        if (! is_dir($folder . '/stages')) {
            mkdir($folder . '/stages', 0777, true);
        }

        file_put_contents($folder . '/stages.json', json_encode($manifest));
        copy($real . '/stages/s01.json', $folder . '/stages/s01.json');

        return $folder;
    }

    protected function tearDown(): void
    {
        GameSettings::flush();
        GameRegistry::flush();
        MailSettings::flush();
        PublicGames::flush();

        parent::tearDown();
    }

    protected function userWithRole(string $slug): User
    {
        $role = Role::where('slug', $slug)->firstOrFail();

        return User::create([
            'name' => 'Test ' . $slug,
            'username' => $slug . '-' . uniqid(),
            'email' => uniqid() . '@example.test',
            'password' => 'secret-password-1!',
            'role_id' => $role->id,
            'is_active' => true,
        ]);
    }

    protected function superAdmin(): User
    {
        return $this->userWithRole(Role::SUPER_ADMIN);
    }

    protected function switchGames(bool $on): void
    {
        GameSettings::put('enabled', $on ? '1' : '0');
        GameSettings::flush();
    }

    /**
     * The Games group as one user's sidebar shows it, or null when it is absent.
     *
     * @return array<int, string>|null  the child labels, in order
     */
    protected function gamesMenuFor(User $user): ?array
    {
        $group = collect(\App\Support\AdminNavigation::for($user))
            ->where('kind', 'section')
            ->flatMap(fn (array $section) => $section['items'])
            ->firstWhere('key', 'games');

        return $group === null ? null : collect($group['children'])->pluck('label')->all();
    }

    /* ---------------------------------------------------------------------
     | Challenges
     * ------------------------------------------------------------------ */

    /** The display clock the forms are filled in on. Fixed, so a test reads the same anywhere. */
    protected const ZONE = 'Asia/Kuala_Lumpur';

    /**
     * Saturday 12 December 2026, 09:00 in Kuala Lumpur: an hour before the
     * window every challenge here uses (10:00 to 13:00, three rounds of an hour).
     */
    protected function atNineInTheMorning(): void
    {
        config(['app.display_timezone' => self::ZONE]);
        \App\Support\GeneralSettings::flush();

        // Handed over in UTC. A test clock on another zone makes Carbon read
        // every date out of the database on that zone too, which no real request
        // does, and the window would then appear to be eight hours away.
        $this->travelTo($this->localTime('09:00:00'));
    }

    protected function localTime(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse('2026-12-12 ' . $time, self::ZONE)->utc();
    }

    protected function rally(): Game
    {
        return Game::where('slug', 'rally')->firstOrFail();
    }

    /** Everything a challenge needs in order to be opened, outside the challenge itself. */
    protected function makeEverythingReady(): void
    {
        $this->switchGames(true);

        Setting::write('integration.email.mailer', 'log', 'integration.email');
        MailSettings::flush();
    }

    /**
     * What the challenge form posts, valid as it stands.
     *
     * @return array<string, mixed>
     */
    protected function challengeForm(array $overrides = []): array
    {
        $rally = $this->rally();

        return $overrides + [
            'name' => 'Rally Challenge',
            'slug' => 'rally-challenge',
            'event_id' => '',
            'starts_at' => '2026-12-12T10:00',
            'ends_at' => '2026-12-12T13:00',
            'round_minutes' => '60',
            'attempts_per_round' => '3',
            'entry_cutoff_seconds' => '180',
            'prize_mode' => 'both',
            'points_table' => '25, 18, 15, 12, 10',
            'participation_points' => '1',
            'round_prize_places' => '1',
            'overall_prize_places' => '3',
            'one_round_prize_per_player' => '1',
            'round_prizes' => "RM50 voucher",
            'overall_prizes' => "Headset\nMouse\nMousepad",
            'join_code' => 'BOOTH1',
            'rules' => 'One run at a time. The quickest time in each round wins it.',
            'games' => [$rally->id],
            'options' => [$rally->id => ['times' => ['day'], 'weathers' => ['clear']]],
        ];
    }

    /** A draft challenge, saved the way the form saves one. */
    protected function draft(array $overrides = []): GameChallenge
    {
        $this->actingAs($this->admin ??= $this->superAdmin());

        $this->post(route('admin.games.challenges.store'), $this->challengeForm($overrides))
            ->assertSessionHasNoErrors();

        return GameChallenge::query()->latest('id')->firstOrFail();
    }

    /** A challenge that has been opened. */
    protected function opened(array $overrides = []): GameChallenge
    {
        $this->makeEverythingReady();

        $challenge = $this->draft($overrides);

        $this->post(route('admin.games.challenges.open', $challenge))->assertSessionHasNoErrors();

        return $challenge->refresh();
    }

    protected ?User $admin = null;

    /* ---------------------------------------------------------------------
     | Players
     * ------------------------------------------------------------------ */

    /** A player who has signed in before and chosen a name. */
    protected function player(array $attributes = []): \App\Models\GamePlayer
    {
        $n = \App\Models\GamePlayer::count() + 1;

        return \App\Models\GamePlayer::create($attributes + [
            'email' => "player{$n}@example.test",
            'display_name' => "Player Number {$n}",
            'email_verified_at' => now(),
        ]);
    }

    /**
     * Signed in on the `player` guard, which is the only one a player ever uses.
     *
     * Not actingAs(). That also makes the guard it is given the DEFAULT for the
     * rest of the test, and a later actingAs($admin) would then sign the staff
     * member in as a player. Real requests never have that confusion, so a test
     * must not invent it.
     */
    protected function asPlayer(?\App\Models\GamePlayer $player = null): \App\Models\GamePlayer
    {
        $player ??= $this->player();

        $this->app['auth']->guard('player')->setUser($player);

        return $player;
    }

    /* ---------------------------------------------------------------------
     | Runs
     * ------------------------------------------------------------------ */

    /** A player who has joined the challenge, signed in and ready to play. */
    protected function joined(GameChallenge $challenge, ?\App\Models\GamePlayer $player = null): \App\Models\GamePlayer
    {
        $player ??= $this->player();

        \App\Models\GameEnrolment::firstOrCreate(
            ['game_challenge_id' => $challenge->getKey(), 'game_player_id' => $player->getKey()],
            ['rules_accepted_at' => now()],
        );

        return $this->asPlayer($player);
    }

    /** Move the clock to a time of day on the office clock, keeping the staff session alive. */
    protected function clockTo(string $time): void
    {
        $this->travelTo($this->localTime($time));
        $this->withSession(['last_activity_at' => now()->timestamp]);
    }

    /** Let this much time pass, to the millisecond. */
    protected function wait(int $milliseconds): void
    {
        $this->travelTo(CarbonImmutable::instance(now())->addMilliseconds($milliseconds));
        $this->withSession(['last_activity_at' => now()->timestamp]);
    }

    /** Ask for a run, as the game's page does. */
    protected function startRun(GameChallenge $challenge, array $body = [])
    {
        return $this->postJson(route('games.attempts.start', [$challenge, $this->rally()]), $body);
    }

    /** Ask for a run and expect to get one; returns its token. */
    protected function startedRun(GameChallenge $challenge): string
    {
        return $this->startRun($challenge)->assertCreated()->json('token');
    }

    protected function finishRun(string $token, array $body)
    {
        return $this->postJson(route('games.attempts.finish', ['token' => $token]), $body);
    }

    protected function abandonRun(string $token)
    {
        return $this->postJson(route('games.attempts.abandon', ['token' => $token]));
    }

    /**
     * A run the game's own driving model really drove, as the browser sends it.
     *
     * `clean` never leaves the road (78.165 s); `reset` leaves it once and is
     * put back (83.215 s). See tests/Fixtures/rally.
     *
     * @return array{result: int, splits: array<int, int>, trace: array<string, mixed>}
     */
    protected function recordedRun(string $name = 'clean'): array
    {
        $run = json_decode((string) file_get_contents(base_path("tests/Fixtures/rally/trace-s01-{$name}.json")), true);

        return ['result' => $run['result'], 'splits' => $run['splits'], 'trace' => $run['trace']];
    }

    /**
     * Start a run, drive it for as long as it claims to have taken (plus four
     * seconds of loading and countdown), and send it.
     */
    protected function driveRun(GameChallenge $challenge, string $name = 'clean')
    {
        $token = $this->startedRun($challenge);
        $run = $this->recordedRun($name);

        $this->wait($run['result'] + 4000);

        return $this->finishRun($token, $run);
    }

    /**
     * A finished run written straight into the table, for tests about what is
     * made of results rather than about how one arrives.
     *
     * @param  string  $finishedAt  a time of day on the office clock, milliseconds allowed: '10:20:00.250'
     */
    protected function recordRun(
        GameChallenge $challenge,
        \App\Models\GamePlayer $player,
        int $round,
        int $result,
        string $finishedAt,
        array $attributes = [],
    ): \App\Models\GameAttempt {
        $roundRow = $challenge->rounds()->where('sequence', $round)->firstOrFail();
        $game = $this->rally();
        $finished = $this->localTime($finishedAt);

        $sequence = (int) \App\Models\GameAttempt::query()
            ->where('game_round_id', $roundRow->id)
            ->where('game_id', $attributes['game_id'] ?? $game->id)
            ->where('game_player_id', $player->id)
            ->max('sequence') + 1;

        return \App\Models\GameAttempt::forceCreate($attributes + [
            'game_challenge_id' => $challenge->id,
            'game_round_id' => $roundRow->id,
            'game_id' => $game->id,
            'game_player_id' => $player->id,
            'sequence' => $sequence,
            'token_hash' => \App\Models\GameAttempt::hashToken(uniqid('run', true)),
            'status' => \App\Models\GameAttempt::STATUS_FINISHED,
            'started_at' => $finished->subMilliseconds($result + 4000),
            'deadline_at' => $finished->subMilliseconds($result + 4000)->addSeconds(180),
            'finished_at' => $finished,
            'result_value' => $result,
            'server_elapsed_ms' => $result + 4000,
            'splits' => [(int) ($result * 0.2), (int) ($result * 0.4), (int) ($result * 0.6), (int) ($result * 0.8), $result],
            'verdict' => \App\Models\GameAttempt::VERDICT_ACCEPTED,
            'verdict_reasons' => [],
        ]);
    }

    protected function signedInPlayer(): ?\App\Models\GamePlayer
    {
        return $this->app['auth']->guard('player')->user();
    }

    /**
     * The digits in the last sign-in e-mail. Needs Mail::fake().
     *
     * The only way a test learns a code, as it is the only way a player does:
     * nothing in the database can be turned back into one.
     */
    protected function lastCode(): string
    {
        $sent = \Illuminate\Support\Facades\Mail::sent(\App\Mail\GameSignInCode::class);

        $this->assertNotEmpty($sent, 'No sign-in e-mail was sent.');

        return $sent->last()->code;
    }
}
