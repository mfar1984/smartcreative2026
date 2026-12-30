{{--
    The list of live games of one chess tournament: every board as it stands,
    drawn again every two seconds. Made for a screen on a wall; clicking a board
    puts that one game on the screen, with the sponsors' logos.

    @param \App\Models\ChessTournament $tournament
    @param array                       $config  the feed's address and its first answer
--}}
@include('layouts.game', [
    'title' => 'Live games · ' . $tournament->name,
    'rootId' => 'chess-live-root',
    'entry' => 'resources/js/games/chess/live.js',
    'config' => $config,
])
