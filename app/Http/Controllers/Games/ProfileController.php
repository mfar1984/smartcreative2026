<?php

namespace App\Http\Controllers\Games;

use App\Http\Controllers\Controller;
use App\Models\GamePlayer;
use App\Support\Games\PlayerSession;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * A player's own page: the name they play under, what they have joined, and
 * the way out.
 *
 * The first visit is the one that matters. Somebody who has just signed in for
 * the first time has no name, and every board shows one, so this is where they
 * are sent before anything else and where they pick it.
 */
class ProfileController extends Controller
{
    public function show(Request $request)
    {
        /** @var GamePlayer $player */
        $player = Auth::guard('player')->user();

        return view('pages.games.me', [
            'player' => $player,
            'firstTime' => $player->needsName(),
            'onward' => PlayerSession::hasDestination($request),
            'challenges' => $player->challenges()
                ->where('status', '!=', 'draft')
                ->orderByDesc('starts_at')
                ->get(['game_challenges.id', 'name', 'slug', 'status', 'starts_at', 'ends_at']),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var GamePlayer $player */
        $player = Auth::guard('player')->user();

        $request->merge(['display_name' => GamePlayer::normaliseName((string) $request->input('display_name'))]);

        $data = $request->validate([
            'display_name' => [
                'required',
                'string',
                'min:' . GamePlayer::NAME_MIN,
                'max:' . GamePlayer::NAME_MAX,
                'regex:' . GamePlayer::NAME_PATTERN,
                function (string $attribute, mixed $value, Closure $fail) use ($player) {
                    if (GamePlayer::named((string) $value)->whereKeyNot($player->getKey())->exists()) {
                        $fail('Somebody is already playing under that name. Choose another.');
                    }
                },
            ],
        ], [
            'display_name.required' => 'Choose a name to play under.',
            'display_name.min' => 'The name needs at least :min characters.',
            'display_name.max' => 'The name can be :max characters at most.',
            'display_name.regex' => 'Use letters and numbers, with single spaces, dots, hyphens or underscores between them.',
        ]);

        $first = $player->needsName();

        $player->update(['display_name' => $data['display_name']]);

        // On the way somewhere when the name was asked for: carry on there.
        if (PlayerSession::hasDestination($request)) {
            return redirect()->to(PlayerSession::takeDestination($request, route('games.me')))
                ->with('status', sprintf('You are playing as %s.', $player->display_name));
        }

        return redirect()->route('games.me')->with('status', $first
            ? sprintf('You are playing as %s.', $player->display_name)
            : 'Your name is changed.');
    }

    public function logout(Request $request): RedirectResponse
    {
        // This guard only. A staff member trying the game in the same browser
        // stays signed in to the admin area, so the session itself is kept and
        // only its CSRF token is renewed.
        Auth::guard('player')->logout();

        $request->session()->regenerateToken();

        return redirect()->route('games')->with('status', 'You are signed out on this device.');
    }
}
