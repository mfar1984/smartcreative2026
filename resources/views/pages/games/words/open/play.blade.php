{{--
    One Open Play game of Smart Words being played, or one that is over.

    Drawn by the client (resources/js/games/words/match.js) from the settings
    block. The two players play; anybody else who has the address watches, and
    sees nobody's letters.

    @param \App\Models\WordMatch $match
    @param array                 $config  see WordOpenPlayController::room
--}}
@include('layouts.game', [
    'title' => 'Smart Words · ' . $match->codeText(),
    'rootId' => 'words-match-root',
    'entry' => 'resources/js/games/words/match.js',
    'config' => $config,
])
