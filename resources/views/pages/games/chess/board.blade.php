{{--
    One game of a chess tournament: a player's own board, or the same game on
    the big screen for everybody watching.

    @param \App\Models\ChessTournament $tournament
    @param \App\Models\ChessMatch      $match
    @param array                       $config  see ChessTournamentController::board
--}}
@include('layouts.game', [
    'title' => $tournament->name . ' · ' . $match->pairing->label,
    'rootId' => 'chess-match-root',
    'entry' => 'resources/js/games/chess/match.js',
    'config' => $config,
])
