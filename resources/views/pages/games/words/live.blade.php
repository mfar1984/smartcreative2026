{{--
    The list of live games of one Smart Words tournament: every board as it
    stands, asked for again every two seconds. Made for a screen on a wall;
    clicking a board puts that one game on the screen, with the sponsors' logos.

    @param \App\Models\WordTournament $tournament
    @param array                      $config  the feed's address and its first answer
--}}
@include('layouts.game', [
    'title' => 'Live games · ' . $tournament->name,
    'rootId' => 'words-live-root',
    'entry' => 'resources/js/games/words/live.js',
    'config' => $config,
])
