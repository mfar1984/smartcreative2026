{{--
    One Open Play game being played, or one that is over.

    Drawn by the chess client (resources/js/games/chess/match.js) from the
    settings block. The two players move; anybody else who has the address
    watches.

    @param \App\Models\ChessMatch $match
    @param array                  $config  see OpenPlayController::room
--}}
@include('layouts.game', [
    'title' => 'Open Play · ' . $match->codeText(),
    'rootId' => 'chess-match-root',
    'entry' => 'resources/js/games/chess/match.js',
    'config' => $config,
])
