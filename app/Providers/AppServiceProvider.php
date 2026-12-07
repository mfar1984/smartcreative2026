<?php

namespace App\Providers;

use App\Contracts\MatchAwardReader;
use App\Contracts\PlayerSheetReader;
use App\Contracts\ScoreSheetReader;
use App\Services\Backup\DatabaseDumper;
use App\Services\Backup\MysqlDumper;
use App\Services\Vision\GeminiMatchAwardReader;
use App\Services\Vision\GeminiPlayerSheetReader;
use App\Services\Vision\GeminiScoreSheetReader;
use App\Support\MailSettings;
use App\Support\SecuritySettings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Mail\MailManager;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /*
     | The public participant forms, sized for the stadium on event day. Hundreds of
     | phones on the venue Wi-Fi share one public IP, so the old per-IP throttle:10,1
     | let ten through a minute for the whole venue. Each phone, and each signed link,
     | now gets the ten one person always had; the IP keeps only a ceiling. Do not
     | tighten these back to a per-IP 10.
     */
    private const PUBLIC_PER_DEVICE_PER_MINUTE = 10;

    private const PUBLIC_PER_REFERENCE_PER_MINUTE = 10;

    private const PUBLIC_PER_NETWORK_PER_MINUTE = 120;

    // The basket on the same Wi-Fi: the 60 a phone one person had under the old
    // per-IP throttle:60,1, under a ceiling above the forms' because add, change and
    // remove are chattier than one form post. Do not tighten back to a per-IP 60.
    private const PUBLIC_CART_PER_DEVICE_PER_MINUTE = 60;

    private const PUBLIC_CART_PER_NETWORK_PER_MINUTE = 300;

    // The games sign-in and joining forms. One person goes through four of them in
    // a minute when it all works (address, code, name, join) and more when a code
    // is mistyped, so a phone gets twenty. The ceiling for the network is high
    // because the network IS the booth queue: a hundred people joining in the
    // minute a round opens are all behind the venue's one address. What actually
    // protects the codes is in PlayerLoginCodes: five tries per code, one code a
    // minute per address. These only stop a script hammering the forms.
    private const GAMES_PER_DEVICE_PER_MINUTE = 20;

    private const GAMES_PER_NETWORK_PER_MINUTE = 600;

    // The end of a run. Twelve a minute for one run is a result and its retries
    // with room to spare. The network's ceiling is the whole venue finishing
    // and giving up runs at once, several times over.
    private const GAMES_RESULT_PER_RUN_PER_MINUTE = 12;

    private const GAMES_RESULT_PER_NETWORK_PER_MINUTE = 1200;

    /**
     * Register any application services.
     */
    public function register(): void
    {
        /*
         | The database dump, behind an interface with one implementation.
         |
         | Not an abstraction for its own sake: the test database is sqlite in
         | memory, which mysqldump cannot read, so the tests bind a fake here and
         | assert on the archive instead. Resolved lazily, so a request that takes
         | no backup never builds it.
         */
        $this->app->bind(DatabaseDumper::class, fn () => MysqlDumper::forDefaultConnection());

        /*
         | The screenshot readers on the score screen, behind interfaces for the
         | same reason: the supplier is bought by the call and will be changed one
         | day. These two lines are the only place Gemini is named outside its own
         | classes, so changing supplier is a new class and a binding.
         |
         | One reads the results table, one the game's Star of the Match screen, one
         | the game's per-player result screen. They share GeminiClient, which is
         | where the key, the endpoint and the timeouts live.
         */
        $this->app->bind(ScoreSheetReader::class, GeminiScoreSheetReader::class);
        $this->app->bind(MatchAwardReader::class, GeminiMatchAwardReader::class);
        $this->app->bind(PlayerSheetReader::class, GeminiPlayerSheetReader::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->applySavedMailProfile();

        /*
         | One pager for all 21 admin tables, registered here rather than passed to
         | every ->links() call.
         |
         | Laravel's built in Tailwind view carries `dark:` variants, and under
         | Tailwind v4 those follow the operating system colour preference. On a
         | machine set to dark mode the pager rendered as a dark block while the rest
         | of the admin stayed light, because nothing else here has a dark theme.
         */
        Paginator::defaultView('vendor.pagination.admin');
        Paginator::defaultSimpleView('vendor.pagination.admin');

        $this->configureRateLimiting();
    }

    /**
     * The two admin rate limits set on General Config, Security, and the fixed
     * public ones for the participant forms and the basket.
     *
     * Read from the settings on every request rather than at boot, so a change
     * applies on the next request without a deploy. The callbacks only run for
     * the routes that name them, so defining them here costs a public request
     * nothing.
     *
     * ADMIN ROUTES ONLY. Neither admin limiter may be attached to the public site,
     * registration, checkout or the payment callbacks: on event day hundreds of
     * participants on the stadium Wi-Fi share one public IP, and a limit keyed on
     * that IP would refuse a whole venue at once.
     */
    private function configureRateLimiting(): void
    {
        // POST admin/login, per IP. The default of 10 is exactly the old
        // throttle:10,1, with its own counter instead of one shared with every
        // other unnamed throttle on the site.
        RateLimiter::for('admin-login', function (Request $request) {
            return Limit::perMinute(SecuritySettings::loginAttemptsPerMinute())
                ->by((string) $request->ip());
        });

        // The authenticated admin group, per user, so one busy account cannot
        // slow down the next. Off (0) by default, which is today's behaviour.
        RateLimiter::for('admin-requests', function (Request $request) {
            $perMinute = SecuritySettings::adminRequestsPerMinute();

            if ($perMinute === 0) {
                return Limit::none();
            }

            return Limit::perMinute($perMinute)
                ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()));
        });

        // Public forms with no reference of their own: registration and checkout.
        // Per browser session, which StartSession has opened before any throttle
        // runs, under a ceiling for the whole IP. Every limit must pass.
        RateLimiter::for('public-form', function (Request $request) {
            return [
                Limit::perMinute(self::PUBLIC_PER_DEVICE_PER_MINUTE)
                    ->by('device:' . $request->session()->getId()),
                Limit::perMinute(self::PUBLIC_PER_NETWORK_PER_MINUTE)
                    ->by('network:' . $request->ip()),
            ];
        });

        // Public forms bound to one registration or order by its {reference}:
        // paying, confirming sizes, paying a shop order. Only a request carrying
        // the link's valid signature spends the link's budget. References run in
        // sequence and are easy to guess, so anything unsigned, tampered or
        // expired is counted against its own session instead and can never use
        // up a participant's link. Asked here because the throttle runs before
        // the signed middleware and before the size controller's own check; it
        // is the same check on the same request, so all three agree.
        RateLimiter::for('public-reference', function (Request $request) {
            $own = $request->hasValidSignature()
                ? Limit::perMinute(self::PUBLIC_PER_REFERENCE_PER_MINUTE)
                    ->by('reference:' . $request->route('reference'))
                : Limit::perMinute(self::PUBLIC_PER_DEVICE_PER_MINUTE)
                    ->by('device:' . $request->session()->getId());

            return [
                $own,
                Limit::perMinute(self::PUBLIC_PER_NETWORK_PER_MINUTE)
                    ->by('network:' . $request->ip()),
            ];
        });

        // The basket: add, change and empty. Per browser session under a ceiling
        // for the whole IP, on counters of its own, so a busy shop at the venue
        // can never use up the ceiling registration and checkout depend on.
        RateLimiter::for('public-cart', function (Request $request) {
            return [
                Limit::perMinute(self::PUBLIC_CART_PER_DEVICE_PER_MINUTE)
                    ->by('device:' . $request->session()->getId()),
                Limit::perMinute(self::PUBLIC_CART_PER_NETWORK_PER_MINUTE)
                    ->by('network:' . $request->ip()),
            ];
        });

        // Signing in to play, choosing a name, joining a challenge. Counters of
        // its own for the same reason the basket has them: a busy booth must not
        // use up the ceiling registration and checkout depend on, nor they its.
        RateLimiter::for('games-form', function (Request $request) {
            return [
                Limit::perMinute(self::GAMES_PER_DEVICE_PER_MINUTE)
                    ->by('device:' . $request->session()->getId()),
                Limit::perMinute(self::GAMES_PER_NETWORK_PER_MINUTE)
                    ->by('network:' . $request->ip()),
            ];
        });

        /*
         | The end of a game run: its result, or the word that it was given up.
         | These arrive without a session, so there is no device to count by.
         | The run's own token is counted instead: a run reports once, perhaps
         | twice if the first answer was lost on the way back, never a dozen
         | times. Hashed, so the token itself is not left sitting in the cache.
         */
        RateLimiter::for('games-result', function (Request $request) {
            return [
                Limit::perMinute(self::GAMES_RESULT_PER_RUN_PER_MINUTE)
                    ->by('run:' . hash('sha256', (string) $request->route('token'))),
                Limit::perMinute(self::GAMES_RESULT_PER_NETWORK_PER_MINUTE)
                    ->by('network:' . $request->ip()),
            ];
        });
    }

    /**
     * Let the SMTP profile saved on the Integration screen decide how mail is
     * sent, instead of it being recorded and then ignored.
     *
     * Hooked to the mail manager rather than run on every boot for two reasons:
     * a request that sends no mail should not query the settings table, and this
     * runs late enough that the database connection is certainly ready.
     */
    private function applySavedMailProfile(): void
    {
        $this->app->afterResolving(MailManager::class, function () {
            try {
                MailSettings::apply();
            } catch (Throwable $exception) {
                // A missing settings table means a fresh install part way
                // through migrating. Mail then falls back to .env, which is the
                // right outcome, so this is noted and not raised.
                Log::warning('Saved mail profile could not be applied.', [
                    'reason' => $exception->getMessage(),
                ]);
            }
        });
    }
}
