<?php

namespace App\Http\Controllers\Games;

use App\Http\Controllers\Controller;
use App\Models\GameChallenge;
use App\Models\GamePlayer;
use App\Services\Games\LoginCodeCheck;
use App\Services\Games\LoginCodeNotSent;
use App\Services\Games\LoginCodeRefused;
use App\Services\Games\PlayerLoginCodes;
use App\Support\Games\PlayerSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Signing in to play: an e-mail address, then the code sent to it.
 *
 * Two screens and no password. A visitor at a booth has a phone in one hand and
 * about a minute of patience, so this asks for the one thing they certainly
 * know, and proves it is theirs with something that arrives while they wait.
 *
 * Nothing here says whether an address has played before. Every address gets a
 * code; the player is only created, or found, once the code comes back.
 */
class SignInController extends Controller
{
    private const SUSPENDED = 'This player may no longer take part. If you think that is a mistake, speak to the staff at the booth.';

    /* ---------------------------------------------------------------------
     | The address
     * ------------------------------------------------------------------ */

    public function create(Request $request)
    {
        // Arriving from a challenge's Join button: that is where to go back to.
        if (is_string($slug = $request->query('challenge'))) {
            $challenge = GameChallenge::where('slug', $slug)->first();

            if ($challenge?->isPublic()) {
                PlayerSession::rememberChallenge($request, $challenge);
            }
        }

        if (Auth::guard('player')->check()) {
            return redirect()->to(PlayerSession::takeDestination($request, route('games.me')));
        }

        return view('pages.games.join', [
            'email' => old('email', PlayerSession::pendingEmail($request)),
        ]);
    }

    public function send(Request $request, PlayerLoginCodes $codes): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'max:190', 'email:rfc'],
        ], [
            'email.required' => 'Type your e-mail address.',
            'email.email' => 'That does not look like an e-mail address. Check it and try again.',
        ]);

        $email = GamePlayer::normaliseEmail($data['email']);

        // The challenge they came for goes in the message with its join code,
        // so the way back does not depend on this browser remembering it.
        $challenge = PlayerSession::challengeInMind($request);

        try {
            $codes->issue(
                $email,
                for: $challenge,
                joinCode: $challenge !== null ? PlayerSession::joinCodeFor($request, $challenge) : null,
            );
        } catch (LoginCodeRefused $refusal) {
            // Asked twice in a row. The first code is still good, so take them
            // to where it is entered and say when another can be had.
            if ($refusal->reason === LoginCodeRefused::TOO_SOON && $codes->hasPending($email)) {
                PlayerSession::expectCodeFor($request, $email);

                return redirect()->route('games.verify')->withErrors(['code' => $refusal->getMessage()]);
            }

            return back()->withInput()->withErrors(['email' => $refusal->getMessage()]);
        } catch (LoginCodeNotSent $failure) {
            return back()->withInput()->withErrors(['email' => $failure->getMessage()]);
        }

        PlayerSession::expectCodeFor($request, $email);

        return redirect()->route('games.verify')
            ->with('status', sprintf('A six-digit code is on its way to %s.', $email));
    }

    /* ---------------------------------------------------------------------
     | The code
     * ------------------------------------------------------------------ */

    /**
     * Where the code is typed.
     *
     * Normally the address is already known from the step before. Without one
     * this still opens, asking for both, because that is how a booth pass is
     * used: the code was read out by staff and no e-mail was ever asked for.
     */
    public function verifyForm(Request $request, PlayerLoginCodes $codes)
    {
        if (Auth::guard('player')->check()) {
            return redirect()->to(PlayerSession::takeDestination($request, route('games.me')));
        }

        // "I have a code from the booth" on the first screen: start clean, so
        // the address typed here is the one staff issued the pass for.
        if ($request->boolean('pass')) {
            PlayerSession::forgetPendingEmail($request);
        }

        $email = PlayerSession::pendingEmail($request);

        return view('pages.games.verify', [
            'email' => $email,
            'retryAt' => $email !== null ? $codes->retryAt($email) : null,
        ]);
    }

    public function check(Request $request, PlayerLoginCodes $codes): RedirectResponse
    {
        $pending = PlayerSession::pendingEmail($request);

        $data = $request->validate([
            'email' => [$pending === null ? 'required' : 'nullable', 'string', 'max:190', 'email:rfc'],
            'code' => ['required', 'string', 'max:20'],
        ], [
            'email.required' => 'Type the e-mail address the code is for.',
            'email.email' => 'That does not look like an e-mail address. Check it and try again.',
            'code.required' => 'Type the six-digit code.',
        ]);

        $email = $pending ?? GamePlayer::normaliseEmail($data['email']);
        $check = $codes->verify($email, $data['code']);

        if ($check->passed()) {
            return $this->signIn($request, $email);
        }

        if ($check->outcome === LoginCodeCheck::WRONG) {
            return back()->withInput(['email' => $email])->withErrors(['code' => sprintf(
                'That is not the code. %d %s left before a new one is needed.',
                $check->attemptsLeft,
                $check->attemptsLeft === 1 ? 'try' : 'tries',
            )]);
        }

        // Everything else ends this code. Back to the start, address kept.
        PlayerSession::forgetPendingEmail($request);

        return redirect()->route('games.join')->withInput(['email' => $email])->withErrors(['email' => match ($check->outcome) {
            LoginCodeCheck::BURNED => 'Too many wrong tries, so that code no longer works. Ask for a new one.',
            LoginCodeCheck::EXPIRED => 'That code has run out of time. Ask for a new one.',
            default => 'No code is waiting for this address. Ask for one, or check the address with the booth staff.',
        }]);
    }

    /**
     * The address is proven. Find the player, or make one, and sign them in.
     */
    private function signIn(Request $request, string $email): RedirectResponse
    {
        $player = GamePlayer::firstOrNew(['email' => $email]);

        // Told only now, to somebody who has just proven the address is theirs.
        // Saying it on the first screen would tell anybody who typed an address
        // that its owner had been banned.
        if ($player->isBanned()) {
            PlayerSession::forgetPendingEmail($request);

            return redirect()->route('games.join')->withErrors(['email' => self::SUSPENDED]);
        }

        $player->email_verified_at ??= now();
        $player->last_seen_at = now();
        $player->last_ip = $request->ip();
        $player->save();

        // Remembered: the next round is an hour away and must not cost another code.
        Auth::guard('player')->login($player, remember: true);

        PlayerSession::forgetPendingEmail($request);

        if ($player->needsName()) {
            return redirect()->route('games.me');
        }

        return redirect()->to(PlayerSession::takeDestination($request, route('games')))
            ->with('status', sprintf('You are signed in as %s.', $player->display_name));
    }
}
