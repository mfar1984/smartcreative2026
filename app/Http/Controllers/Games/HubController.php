<?php

namespace App\Http\Controllers\Games;

use App\Http\Controllers\Controller;
use App\Models\GameChallenge;
use App\Support\Games\PublicBoard;
use App\Support\Games\PublicGames;
use App\Support\Games\RoundClock;
use App\Support\Games\RoundSettler;

/**
 * /games: what is being played, what is about to be, and what has just finished.
 *
 * Reached only while the module is switched on; games.enabled answers 404
 * before this is called otherwise.
 *
 * Reads the same two lists the header's menu reads (PublicGames), so the menu
 * item is offered exactly when this page has something on it.
 */
class HubController extends Controller
{
    public function __invoke(RoundSettler $settler, PublicBoard $board)
    {
        $now = now();
        $settled = 0;

        // A challenge whose last round ended while nobody was looking would
        // otherwise sit here as "being checked" until somebody opened it.
        foreach (PublicGames::running() as $challenge) {
            $settled += $settler->settleDueQuietly($challenge, $now);
        }

        if ($settled > 0) {
            // One of them may have closed itself just now.
            PublicGames::flush();
        }

        $running = PublicGames::running()->load(['event:id,title', 'games']);
        $finished = PublicGames::finished()->load(['event:id,title', 'games']);

        return view('pages.games.hub', [
            'running' => $running->map(fn (GameChallenge $challenge) => [
                'challenge' => $challenge,
                'headline' => $board->headline($challenge, RoundClock::at($challenge, $now)),
            ]),
            'finished' => $finished,
            'hallOfFame' => PublicGames::hasHallOfFame(),
        ]);
    }
}
