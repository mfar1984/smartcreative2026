{{--
    One recorded run, played back by the game's own client.

    The same bare page a player gets (layouts/game). The settings block says
    "replay" and carries the recording, so the client draws the stage and moves
    the car along it, and asks the server for nothing.

    @param \App\Models\GameAttempt $attempt
    @param string                  $entry   the Vite entry for the game's client
    @param array                   $config
--}}
@include('layouts.game', [
    'title' => sprintf('Replay · %s · Round %d', $attempt->player?->label() ?? 'A removed player', $attempt->round->sequence),
    'rootId' => $attempt->game->slug . '-root',
    'entry' => $entry,
    'config' => $config,
])
