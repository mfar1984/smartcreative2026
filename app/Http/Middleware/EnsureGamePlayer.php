<?php

namespace App\Http\Middleware;

use App\Models\GamePlayer;
use App\Support\Games\PlayerSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only somebody signed in as a player goes past this.
 *
 * Its own middleware, and deliberately not `auth:player`. This application
 * sends every guest that `auth` turns away to the staff sign-in screen, and a
 * visitor at a booth who taps Play must never land there. They are sent to the
 * games sign-in instead, and where they were going is remembered so that is
 * where they arrive once the code is entered.
 *
 * Three people are turned back:
 *
 *   - somebody not signed in, to the sign-in form;
 *   - somebody banned, signed out first so the ban holds on every device that
 *     still has their remember cookie;
 *   - somebody who has not chosen a display name, to the page that asks for
 *     one, because everything past this point puts a name on a board.
 */
class EnsureGamePlayer
{
    /** Routes a player may use before they have a display name. */
    private const WITHOUT_A_NAME = ['games.me', 'games.me.update', 'games.logout'];

    /** How stale `last_seen_at` may get before it is written again. */
    private const SEEN_EVERY_SECONDS = 300;

    public function handle(Request $request, Closure $next): Response
    {
        /** @var GamePlayer|null $player */
        $player = Auth::guard('player')->user();

        /*
         | A call made by a game's own page (starting a run) is answered in kind.
         | A redirect would be followed by the browser and hand the game a page
         | of HTML where it expected an answer.
         */
        if ($player === null && $request->expectsJson()) {
            return response()->json([
                'started' => false,
                'refusal' => ['reason' => 'signed_out', 'message' => 'You have been signed out. Reload the page and sign in again.', 'retry_at' => null],
            ], 401);
        }

        if ($player === null) {
            PlayerSession::rememberDestination($request);

            return redirect()->route('games.join');
        }

        if (($player->isBanned() || $player->isAnonymised()) && $request->expectsJson()) {
            Auth::guard('player')->logout();

            return response()->json([
                'started' => false,
                'refusal' => ['reason' => 'banned', 'message' => 'This player may no longer take part. If you think that is a mistake, speak to the staff at the booth.', 'retry_at' => null],
            ], 403);
        }

        if ($player->isBanned() || $player->isAnonymised()) {
            Auth::guard('player')->logout();

            return redirect()->route('games.join')->withErrors([
                'email' => 'This player may no longer take part. If you think that is a mistake, speak to the staff at the booth.',
            ]);
        }

        if ($player->needsName() && ! $request->routeIs(...self::WITHOUT_A_NAME)) {
            PlayerSession::rememberDestination($request);

            return redirect()->route('games.me');
        }

        // Coarse on purpose. This runs on every page a player opens, and a write
        // on each of them to move a timestamp by a few seconds is a write for
        // nothing.
        if ($player->last_seen_at === null || $player->last_seen_at->diffInSeconds(now()) >= self::SEEN_EVERY_SECONDS) {
            $player->forceFill(['last_seen_at' => now(), 'last_ip' => $request->ip()])->saveQuietly();
        }

        return $next($request);
    }
}
