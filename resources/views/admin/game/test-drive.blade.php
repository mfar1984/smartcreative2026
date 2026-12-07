{{--
    Test Drive: one game, on a page of its own, with nothing recorded.

    The same bare page a player gets (layouts/game), with one difference: no
    settings block. That absence is what tells the game's client there is no
    server behind it, so it asks for no run, spends no attempt and sends no
    result. Staff can drive as often as they like.

    @param \App\Models\Game $game
    @param string           $entry  the Vite entry for the game's client
--}}
@include('layouts.game', [
    'title' => $game->name . ' · Test Drive',
    'rootId' => $game->slug . '-root',
    'entry' => $entry,
    'config' => null,
])
