<?php

use App\Http\Controllers\Games\AttemptController;
use App\Http\Controllers\Games\BoardController;
use App\Http\Controllers\Games\ChallengeController;
use App\Http\Controllers\Games\HallOfFameController;
use App\Http\Controllers\Games\HubController;
use App\Http\Controllers\Games\ProfileController;
use App\Http\Controllers\Games\SignInController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Games: the public side
|--------------------------------------------------------------------------
|
| Everything a player or a passer-by can reach. The staff side is in
| routes/admin.php under admin/games.
|
| EVERY ROUTE IN THIS FILE IS BEHIND games.enabled. That middleware is the
| module's master switch: while it is off, each of these answers 404 and
| nothing about games is visible anywhere on the website. A route added here
| outside that middleware would be a public page that ignores the switch.
|
| This file is loaded bare (see bootstrap/app.php), so each group names its own
| middleware. That is deliberate. The pages a person looks at need a session.
| The leaderboard feed a hundred phones ask for every ten seconds, and the
| endpoints a finished run is posted to, must not have one: sessions here are
| rows in the database, and those requests would write one each for nothing.
|
| `player` is this module's own sign-in check, NOT auth:player. A guest turned
| away by `auth` is sent to the staff sign-in screen; `player` sends them to
| /games/join and remembers where they were going.
|
| The forms are throttled with games-form (see AppServiceProvider): per browser
| session first, with a generous ceiling per network behind it. Never per IP
| address alone. Everybody on the venue Wi-Fi shares one address, and a per-IP
| limit of five a minute would let five people sign in and turn the sixth away.
|
*/

Route::middleware(['web', 'games.enabled'])->group(function () {

    /*
    | Literal paths first. Everything from here to the {challenge:slug} routes
    | at the foot of the group is a fixed word, and the challenge form refuses
    | each of those words as a challenge address, so none can be taken for a
    | slug and no slug can shadow one.
    */

    // What is being played right now.
    Route::get('/games', HubController::class)->name('games');

    // Everybody who has won a prize, from the frozen record.
    Route::get('/games/hall-of-fame', HallOfFameController::class)->name('games.hall-of-fame');

    // Signing in: an e-mail address, then the code sent to it.
    Route::get('/games/join', [SignInController::class, 'create'])->name('games.join');
    Route::post('/games/join', [SignInController::class, 'send'])
        ->middleware('throttle:games-form')->name('games.join.send');

    Route::get('/games/verify', [SignInController::class, 'verifyForm'])->name('games.verify');
    Route::post('/games/verify', [SignInController::class, 'check'])
        ->middleware('throttle:games-form')->name('games.verify.check');

    Route::middleware('player')->group(function () {
        Route::get('/games/me', [ProfileController::class, 'show'])->name('games.me');
        Route::put('/games/me', [ProfileController::class, 'update'])
            ->middleware('throttle:games-form')->name('games.me.update');
        Route::post('/games/logout', [ProfileController::class, 'logout'])->name('games.logout');
    });

    // One challenge. Open to anybody; a draft answers 404.
    Route::get('/games/{challenge:slug}', [ChallengeController::class, 'show'])->name('games.challenge');

    // The same challenge for a screen on a wall: no header, no footer, large
    // type, and a QR code to join by.
    Route::get('/games/{challenge:slug}/screen', [ChallengeController::class, 'screen'])->name('games.screen');

    Route::post('/games/{challenge:slug}/enrol', [ChallengeController::class, 'enrol'])
        ->middleware(['player', 'throttle:games-form'])->name('games.enrol');

    /*
    | Playing one of a challenge's games. {game:slug} is looked up among the
    | games of {challenge:slug}, so a game that is not on the challenge is a 404
    | and not a page.
    |
    | The first of these is only a page and spends nothing. The second is where
    | a run is handed out and an attempt is spent, and AttemptGate decides it.
    */
    Route::middleware('player')->group(function () {
        Route::get('/games/{challenge:slug}/play/{game:slug}', [AttemptController::class, 'play'])
            ->name('games.play');
        Route::post('/games/{challenge:slug}/play/{game:slug}/attempts', [AttemptController::class, 'start'])
            ->middleware('throttle:games-form')->name('games.attempts.start');
    });

});

/*
| The leaderboard feed. NO SESSION, on purpose.
|
| Every open challenge page and every big screen asks this again every few
| seconds. It is the same answer for everybody, kept for a few seconds at a
| time, so a poll is one cache read. Not throttled: the limiter keeps its counts
| in the same database cache, and counting each poll would cost more than
| answering it.
|
| {slug} is a plain word here and not {challenge:slug}. Route binding belongs to
| the web group, and would look the challenge up before the cache could answer.
*/
Route::middleware('games.enabled')->group(function () {
    Route::get('/games/{slug}/board.json', BoardController::class)
        ->where('slug', '[A-Za-z0-9_-]{1,120}')
        ->name('games.board');
});

/*
| The end of a run. NO SESSION AND NO CSRF TOKEN, on purpose.
|
| A run and the loading before it can outlast a session, and a "page expired"
| at the finish line would throw away a result somebody drove. What proves whose
| run it is, is the token in the address: 64 random characters, handed to one
| browser when the run started, good for one result.
|
| games-result throttles per token first and per network far behind it (see
| AppServiceProvider), for the same reason as the forms above: a venue is one IP
| address.
|
| "attempts" is refused as a challenge address, so these can never be taken for
| a challenge page.
*/
Route::middleware(['games.enabled', 'throttle:games-result'])->group(function () {
    Route::post('/games/attempts/{token}/finish', [AttemptController::class, 'finish'])
        ->name('games.attempts.finish');
    Route::post('/games/attempts/{token}/abandon', [AttemptController::class, 'abandon'])
        ->name('games.attempts.abandon');
});
