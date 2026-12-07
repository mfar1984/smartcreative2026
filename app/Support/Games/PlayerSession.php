<?php

namespace App\Support\Games;

use App\Models\GameChallenge;
use Illuminate\Http\Request;

/**
 * The few things a visitor's session holds on the way to playing.
 *
 * Three values, each with one writer and one reader, kept here so the key names
 * are written once:
 *
 *   - where they were going when they were asked to sign in;
 *   - the address a sign-in code was just sent to, so the next screen need only
 *     ask for the code;
 *   - the join code a QR link carried, for each challenge it was carried to, so
 *     nobody has to type it.
 */
final class PlayerSession
{
    private const DESTINATION = 'games.destination';
    private const PENDING_EMAIL = 'games.pending_email';
    private const JOIN_CODES = 'games.join_codes';

    /* ---------------------------------------------------------------------
     | Where they were going
     * ------------------------------------------------------------------ */

    /**
     * Note where this request was headed, so sign-in can end there.
     *
     * Only a page can be returned to. A form posted while signed out is sent
     * back to the page it was posted from instead, since replaying the post
     * is not something a redirect can do.
     */
    public static function rememberDestination(Request $request): void
    {
        $url = $request->isMethod('GET') ? $request->fullUrl() : url()->previous();

        if (self::isOurs($url)) {
            $request->session()->put(self::DESTINATION, $url);
        }
    }

    public static function rememberChallenge(Request $request, GameChallenge $challenge): void
    {
        $request->session()->put(self::DESTINATION, route('games.challenge', $challenge));
    }

    /** Where to send them now, forgetting it: asked for once, used once. */
    public static function takeDestination(Request $request, string $fallback): string
    {
        $url = $request->session()->pull(self::DESTINATION);

        return is_string($url) && self::isOurs($url) ? $url : $fallback;
    }

    public static function hasDestination(Request $request): bool
    {
        return $request->session()->has(self::DESTINATION);
    }

    /**
     * A games page on this site and nothing else.
     *
     * The value comes from a request, so it is checked before it is ever used
     * as a redirect: otherwise a crafted link could sign somebody in here and
     * deliver them, signed in and trusting, to a page somewhere else.
     */
    private static function isOurs(mixed $url): bool
    {
        if (! is_string($url)) {
            return false;
        }

        $base = rtrim(url('/games'), '/');

        return $url === $base || str_starts_with($url, $base . '/') || str_starts_with($url, $base . '?');
    }

    /* ---------------------------------------------------------------------
     | The address a code went to
     * ------------------------------------------------------------------ */

    public static function expectCodeFor(Request $request, string $email): void
    {
        $request->session()->put(self::PENDING_EMAIL, $email);
    }

    public static function pendingEmail(Request $request): ?string
    {
        $email = $request->session()->get(self::PENDING_EMAIL);

        return is_string($email) && $email !== '' ? $email : null;
    }

    public static function forgetPendingEmail(Request $request): void
    {
        $request->session()->forget(self::PENDING_EMAIL);
    }

    /* ---------------------------------------------------------------------
     | Join codes
     * ------------------------------------------------------------------ */

    public static function carryJoinCode(Request $request, GameChallenge $challenge, string $code): void
    {
        $request->session()->put(self::JOIN_CODES . '.' . $challenge->getKey(), mb_substr(trim($code), 0, 40));
    }

    public static function joinCodeFor(Request $request, GameChallenge $challenge): ?string
    {
        $code = $request->session()->get(self::JOIN_CODES . '.' . $challenge->getKey());

        return is_string($code) && $code !== '' ? $code : null;
    }
}
