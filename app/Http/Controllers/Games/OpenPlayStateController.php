<?php

namespace App\Http\Controllers\Games;

use App\Http\Controllers\Controller;
use App\Models\ChessMatch;
use App\Support\Games\GameSettings;
use Illuminate\Http\JsonResponse;

/**
 * How one Open Play game stands, for the pages that ask every second.
 *
 * NO SESSION, like the leaderboard feed: both players' pages ask this all
 * through a game, and a session here is a row in the database written for
 * nothing. A game of chess has nothing to hide, so the answer is the same for
 * everybody who has the code.
 *
 * It is also where a clock that has run out is noticed: nobody has to make a
 * move for a game to be lost on time.
 */
class OpenPlayStateController extends Controller
{
    public function __invoke(string $code): JsonResponse
    {
        $match = ChessMatch::query()->with(['host', 'guest'])->where('code', $code)->firstOrFail();

        // A tournament's game is there whenever the games are; an Open Play
        // game only while Open Play is switched on.
        abort_unless($match->chess_pairing_id !== null || GameSettings::openPlay(), 404);
        $now = (int) now()->getTimestampMs();

        $match->flagIfOut($now);

        return response()->json($match->state($now))->header('Cache-Control', 'no-store');
    }
}
