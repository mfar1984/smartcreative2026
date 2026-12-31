{{--
    One game of a Smart Words tournament: a player's own board, or the same
    game on the big screen for everybody watching.

    @param \App\Models\WordTournament $tournament
    @param \App\Models\WordMatch      $match
    @param array                      $config  see WordTournamentController::board
--}}
@include('layouts.game', [
    'title' => $tournament->name . ' · ' . $match->pairing->label,
    'rootId' => 'words-match-root',
    'entry' => 'resources/js/games/words/match.js',
    'config' => $config,
])
