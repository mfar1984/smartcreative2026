{{--
    Playing one of a challenge's games.

    Everything a player sees here is drawn by the game itself, from the settings
    block: the round, the runs they have left, their best, and whatever the
    server said if they cannot start. Opening this page spends nothing. A run is
    handed out, and an attempt used, only when Start is pressed and the game asks
    for one (AttemptController::start).

    @param \App\Models\GameChallenge $challenge
    @param \App\Models\Game          $game
    @param string                    $entry   the Vite entry for the game's client
    @param array                     $config  see AttemptController::play
--}}
@include('layouts.game', [
    'title' => $game->name . ' · ' . $challenge->name,
    'rootId' => $game->slug . '-root',
    'entry' => $entry,
    'config' => $config,
])
