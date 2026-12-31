{{--
    One quiz session, live: the phone's page or the big screen, whichever
    script is named. Both are drawn in the browser and ask the state feed about
    once a second.

    @param string $title
    @param string $rootId  quiz-play-root or quiz-screen-root
    @param string $entry   the Vite entry of the script that draws it
    @param array  $config  the addresses to ask and the first answer
--}}
@include('layouts.game', ['title' => $title, 'rootId' => $rootId, 'entry' => $entry, 'config' => $config])
