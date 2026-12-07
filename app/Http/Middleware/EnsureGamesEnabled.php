<?php

namespace App\Http\Middleware;

use App\Support\Games\GameSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The Games module's master switch, as far as the public is concerned.
 *
 * Every public games address sits behind this. While the switch is off each of
 * them answers 404: not a "closed" page, not a redirect, nothing that says a
 * games module exists. A module being prepared for next month's event should be
 * invisible until somebody decides it is ready.
 *
 * It is NOT on the admin routes, and must not be put there. Staff have to be
 * able to set a challenge up, and try the game, before the public is let in.
 *
 * Nobody is exempt, a signed-in administrator included. An exemption would make
 * the pages look live to exactly the person checking whether they are.
 */
class EnsureGamesEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! GameSettings::enabled()) {
            throw new NotFoundHttpException();
        }

        return $next($request);
    }
}
