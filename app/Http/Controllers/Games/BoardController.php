<?php

namespace App\Http\Controllers\Games;

use App\Http\Controllers\Controller;
use App\Support\Games\PublicBoard;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The feed the challenge page and the big screen ask again every few seconds.
 *
 * NO SESSION, on purpose. This is registered outside the `web` group (see
 * routes/games.php). Sessions on this hosting are rows in the database, and a
 * hundred phones asking every ten seconds would otherwise write a hundred of
 * them every ten seconds for nothing. It also means the answer cannot depend on
 * who is asking, which is what lets it be the same for everybody.
 *
 * The boards are built at most once every few seconds for each challenge, and
 * handed to everybody who asks in between. The time is NOT part of what is
 * kept: server_now is read fresh for every answer, because the countdown on
 * every screen is set by it.
 *
 * The challenge is found by its slug inside PublicBoard, not by route binding.
 * Binding would look the challenge up on every request, before the cache had a
 * chance to answer.
 */
class BoardController extends Controller
{
    public function __invoke(string $slug, PublicBoard $board): JsonResponse
    {
        $now = now();
        $answer = $board->cached($slug, $now);

        // A draft, or no such challenge. Not told apart, for the same reason
        // the page is not: a guessed address learns nothing.
        if ($answer === null) {
            throw new NotFoundHttpException();
        }

        return response()
            ->json($answer + ['server_now' => PublicBoard::milliseconds($now)])
            ->setPublic()
            ->setMaxAge(PublicBoard::CACHE_SECONDS);
    }
}
