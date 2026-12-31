<?php

use App\Http\Controllers\Games\AttemptController;
use App\Http\Controllers\Games\BoardController;
use App\Http\Controllers\Games\ChallengeController;
use App\Http\Controllers\Games\ChessTournamentController;
use App\Http\Controllers\Games\HallOfFameController;
use App\Http\Controllers\Games\HubController;
use App\Http\Controllers\Games\OpenPlayController;
use App\Http\Controllers\Games\OpenPlayStateController;
use App\Http\Controllers\Games\ProfileController;
use App\Http\Controllers\Games\QuizController;
use App\Http\Controllers\Games\SignInController;
use App\Http\Controllers\Games\WordOpenPlayController;
use App\Http\Controllers\Games\WordsController;
use App\Http\Controllers\Games\WordTournamentController;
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

    /*
    | Open Play: chess between two players, with no challenge. Staff switch it
    | on in Settings; while it is off each of these answers 404 (the controller
    | asks). "open" is refused as a challenge address.
    */
    Route::middleware('player')->prefix('games/open')->name('games.open')->group(function () {
        Route::get('/', [OpenPlayController::class, 'index']);
        Route::get('/icon', [OpenPlayController::class, 'icon'])->name('.icon');
        Route::put('/icon', [OpenPlayController::class, 'saveIcon'])->middleware('throttle:games-form')->name('.icon.save');

        Route::post('/friends', [OpenPlayController::class, 'addFriend'])->middleware('throttle:games-form')->name('.friends.add');
        Route::post('/friends/{friendship}/accept', [OpenPlayController::class, 'acceptFriend'])->name('.friends.accept');
        Route::delete('/friends/{friendship}', [OpenPlayController::class, 'removeFriend'])->name('.friends.remove');

        Route::get('/create', [OpenPlayController::class, 'create'])->name('.create');
        Route::post('/games', [OpenPlayController::class, 'store'])->middleware('throttle:games-form')->name('.store');
        Route::post('/find', [OpenPlayController::class, 'find'])->middleware('throttle:games-form')->name('.find');

        Route::get('/games/{match}', [OpenPlayController::class, 'room'])->name('.room');
        Route::post('/games/{match}/join', [OpenPlayController::class, 'join'])->name('.join');
        Route::post('/games/{match}/invite', [OpenPlayController::class, 'invite'])->name('.invite');
        Route::post('/games/{match}/close', [OpenPlayController::class, 'close'])->name('.close');

        // A move a second at most is all chess needs; a page that sends more is not a person.
        Route::post('/games/{match}/move', [OpenPlayController::class, 'move'])->middleware('throttle:120,1')->name('.move');
        Route::post('/games/{match}/resign', [OpenPlayController::class, 'resign'])->name('.resign');
    });

    /*
    | Chess tournaments: player against player. Anybody can look at the table,
    | the bracket, the list of live games and any one game; taking part needs a
    | signed-in player. "chess" is refused as a challenge address.
    */
    Route::prefix('games/chess')->name('games.chess')->group(function () {
        Route::get('/', [ChessTournamentController::class, 'index']);
        Route::get('/{chess}', [ChessTournamentController::class, 'show'])->name('.show');
        Route::get('/{chess}/live', [ChessTournamentController::class, 'live'])->name('.live');
        Route::get('/{chess}/live/{match}', [ChessTournamentController::class, 'watch'])->name('.watch');

        Route::middleware('player')->group(function () {
            Route::post('/{chess}/join', [ChessTournamentController::class, 'join'])->middleware('throttle:games-form')->name('.join');
            Route::post('/{chess}/leave', [ChessTournamentController::class, 'leave'])->name('.leave');
            Route::put('/{chess}/pieces', [ChessTournamentController::class, 'pieces'])->name('.pieces');
            Route::post('/{chess}/pairings/{pairing}/ready', [ChessTournamentController::class, 'ready'])->name('.ready');
            Route::get('/{chess}/play/{match}', [ChessTournamentController::class, 'play'])->name('.play');
            Route::post('/{chess}/play/{match}/move', [ChessTournamentController::class, 'move'])->middleware('throttle:120,1')->name('.move');
            Route::post('/{chess}/play/{match}/resign', [ChessTournamentController::class, 'resign'])->name('.resign');
        });
    });

    /*
    | Smart Words: words made on a board. Its front page shows the three ways to
    | play: against the computer (a challenge like any other), against another
    | player (Open Play, behind the same switch as chess) and in a tournament.
    | Anybody can look at a tournament and its games; taking part needs a
    | signed-in player. "words" is refused as a challenge address, and "open" as
    | a tournament's.
    */
    Route::prefix('games/words')->name('games.words')->group(function () {
        Route::get('/', [WordsController::class, 'index']);

        Route::middleware('player')->prefix('open')->name('.open')->group(function () {
            Route::get('/create', [WordOpenPlayController::class, 'create'])->name('.create');
            Route::post('/games', [WordOpenPlayController::class, 'store'])->middleware('throttle:games-form')->name('.store');
            Route::post('/find', [WordOpenPlayController::class, 'find'])->middleware('throttle:games-form')->name('.find');

            Route::get('/games/{match}', [WordOpenPlayController::class, 'room'])->name('.room');
            Route::post('/games/{match}/join', [WordOpenPlayController::class, 'join'])->name('.join');
            Route::post('/games/{match}/invite', [WordOpenPlayController::class, 'invite'])->name('.invite');
            Route::post('/games/{match}/close', [WordOpenPlayController::class, 'close'])->name('.close');

            // A wrong word is a turn tried again, so more than chess needs; still far more than a person sends.
            Route::post('/games/{match}/move', [WordOpenPlayController::class, 'move'])->middleware('throttle:120,1')->name('.move');
            Route::post('/games/{match}/resign', [WordOpenPlayController::class, 'resign'])->name('.resign');
        });

        Route::get('/{words}', [WordTournamentController::class, 'show'])->name('.show');
        Route::get('/{words}/live', [WordTournamentController::class, 'live'])->name('.live');
        Route::get('/{words}/live/{match}', [WordTournamentController::class, 'watch'])->name('.watch');

        Route::middleware('player')->group(function () {
            Route::post('/{words}/join', [WordTournamentController::class, 'join'])->middleware('throttle:games-form')->name('.join');
            Route::post('/{words}/leave', [WordTournamentController::class, 'leave'])->name('.leave');
            Route::post('/{words}/pairings/{pairing}/ready', [WordTournamentController::class, 'ready'])->name('.ready');
            Route::get('/{words}/play/{match}', [WordTournamentController::class, 'play'])->name('.play');
            Route::post('/{words}/play/{match}/move', [WordTournamentController::class, 'move'])->middleware('throttle:120,1')->name('.move');
            Route::post('/{words}/play/{match}/resign', [WordTournamentController::class, 'resign'])->name('.resign');
        });
    });

    /*
    | Smart Quiz: a live quiz on a big screen, answered from phones. The code
    | is what the QR on the big screen carries. No sign-in here: a session
    | that asks for registered players says so on its own page. "quiz" is
    | refused as a challenge address.
    */
    Route::prefix('games/quiz')->name('games.quiz')->group(function () {
        Route::get('/', [QuizController::class, 'index']);
        Route::get('/{code}', [QuizController::class, 'play'])->where('code', '[0-9]{6}')->name('.play');
        Route::get('/{code}/screen', [QuizController::class, 'screen'])->where('code', '[0-9]{6}')->name('.screen');
        Route::post('/{code}/join', [QuizController::class, 'join'])->where('code', '[0-9]{6}')
            ->middleware('throttle:games-form')->name('.join');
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
    // How one Open Play game stands. Asked every second by both players, so no
    // session either. Before the board feed: "open" is not a challenge.
    Route::get('/games/open/games/{code}/state.json', OpenPlayStateController::class)
        ->where('code', '[A-Z0-9]{4,12}')
        ->name('games.open.state');

    // Every live game of one chess tournament, for the list on the big screen.
    Route::get('/games/chess/{slug}/live.json', [ChessTournamentController::class, 'feed'])
        ->where('slug', '[A-Za-z0-9_-]{1,120}')
        ->name('games.chess.feed');

    // How one Smart Words game between two players stands. A player's page says
    // which seat is its own with a token in a header, and is handed that hand.
    Route::get('/games/words/games/{code}/state.json', [WordsController::class, 'state'])
        ->where('code', '[A-Z0-9]{4,12}')
        ->name('games.words.state');

    // Every live game of one Smart Words tournament, for the big screen.
    Route::get('/games/words/{slug}/live.json', [WordTournamentController::class, 'feed'])
        ->where('slug', '[A-Za-z0-9_-]{1,120}')
        ->name('games.words.feed');

    // The word list of one language, for the page that plays against the computer.
    Route::get('/games/words/list/{language}.txt', [WordsController::class, 'list'])
        ->where('language', '[a-z]{2}')
        ->name('games.words.list');

    /*
    | How one quiz session stands, and one phone's answer to its open question.
    | A hall of phones asks the first about once a second, so neither has a
    | session. A phone says who it is with the token it was handed when it
    | joined, in a header. The answers are not throttled: a venue is one IP
    | address, a player has one answer a question, and a second is refused by
    | the table itself.
    */
    Route::get('/games/quiz/{code}/state.json', [QuizController::class, 'state'])
        ->where('code', '[0-9]{6}')
        ->name('games.quiz.state');
    Route::post('/games/quiz/{code}/answer', [QuizController::class, 'answer'])
        ->where('code', '[0-9]{6}')
        ->name('games.quiz.answer');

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
