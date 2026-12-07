<?php

namespace App\Http\Controllers\Admin\Game;

use App\Games\GameRegistry;
use App\Http\Controllers\Admin\Game\Concerns\ChecksGamePermission;
use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Services\AdminLogger;
use App\Support\Games\GameSettings;
use Illuminate\Http\Request;

/**
 * The games the module can run.
 *
 * A game is a row here and a class under app/Games. This screen is the row: its
 * name, whether it is offered when a challenge is being set up, and a way to
 * play it without anything being recorded.
 *
 * Games are not created here. A game is code, and adding one is a deployment.
 */
class CatalogueController extends Controller
{
    use ChecksGamePermission;

    public function index(Request $request)
    {
        $this->need($request, 'games.catalogue.view');

        $games = Game::query()->ordered()->get();

        return view('admin.game.catalogue', [
            'games' => $games,

            // A row whose slug has no class cannot be played or put in a
            // challenge. Shown on the row, so it is found here and not by a
            // player.
            'runnable' => $games->mapWithKeys(fn (Game $game) => [$game->id => GameRegistry::has($game->slug)])->all(),

            'enabled' => GameSettings::enabled(),
            'canUpdate' => $request->user()->hasPermission('games.catalogue.update'),
            'canSeeSettings' => $request->user()->hasPermission('games.settings.view'),
        ]);
    }

    /**
     * Offer a game, or stop offering it.
     *
     * Switching a game off takes it out of the list a NEW challenge chooses
     * from. A game that an open challenge is using must not be switched off
     * under it; that refusal is written with challenges themselves, because
     * until they exist there is nothing that could be using a game.
     */
    public function update(Request $request, Game $game)
    {
        $this->need($request, 'games.catalogue.update');

        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $active = (bool) $data['is_active'];

        if ($active === $game->is_active) {
            return redirect()->route('admin.games.catalogue.index');
        }

        // Not while it is being played. A game switched off under a challenge
        // that is open would leave players at the booth with a round they can
        // no longer start, and nothing on their screen to say why.
        if (! $active) {
            $inUse = $game->challenges()->running()->orderBy('name')->pluck('name');

            if ($inUse->isNotEmpty()) {
                return back()->withErrors(['game' => sprintf(
                    '%s is being played in %s: %s. Close %s first, or let %s finish.',
                    $game->name,
                    $inUse->count() === 1 ? 'a challenge that is open' : $inUse->count() . ' challenges that are open',
                    $inUse->implode(', '),
                    $inUse->count() === 1 ? 'it' : 'them',
                    $inUse->count() === 1 ? 'it' : 'them',
                )]);
            }
        }

        $before = ['is_active' => $game->is_active];

        $game->update(['is_active' => $active]);

        AdminLogger::activity(
            'games.catalogue.update',
            sprintf('%s the game "%s".', $active ? 'Switched on' : 'Switched off', $game->name),
        );
        AdminLogger::audit($game, 'game.updated', $before, ['is_active' => $active]);

        return redirect()
            ->route('admin.games.catalogue.index')
            ->with('status', sprintf(
                '%s is now %s.',
                $game->name,
                $active ? 'offered when a challenge is set up' : 'switched off for new challenges',
            ));
    }

    /**
     * Test Drive: the game itself, on a page of its own, with nothing recorded.
     *
     * No attempt is created, no result is sent anywhere and no leaderboard knows
     * it happened. It works for a game that is switched off, because trying a
     * game is how somebody decides whether to switch it on, and it works with
     * the module's master switch off for the same reason.
     */
    public function test(Request $request, Game $game)
    {
        $this->need($request, 'games.catalogue.view');

        abort_unless(GameRegistry::has($game->slug), 404, 'This game has no class in config/games.php.');

        return view('admin.game.test-drive', [
            'game' => $game,
            'entry' => GameRegistry::for($game)->clientEntry(),
        ]);
    }
}
