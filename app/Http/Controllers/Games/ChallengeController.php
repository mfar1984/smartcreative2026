<?php

namespace App\Http\Controllers\Games;

use App\Http\Controllers\Controller;
use App\Models\CampaignContact;
use App\Models\GameChallenge;
use App\Models\GameEnrolment;
use App\Models\GamePlayer;
use App\Support\Games\AttemptGate;
use App\Support\Games\AttemptLedger;
use App\Support\Games\PlayerSession;
use App\Support\Games\PublicBoard;
use App\Support\Games\RoundClock;
use App\Support\Games\RoundMoment;
use App\Support\Games\RoundSettler;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * One challenge, as the public sees it, and joining it.
 *
 * Two halves on one page. Everything a person needs in order to be IN a
 * challenge: what it is, where the clock stands, the rules, and the one form
 * that says they accept them. And what everybody comes to look at: the boards,
 * which the page then keeps fresh by asking the feed (see BoardController).
 *
 * The big screen at the booth is the same boards with the website taken away.
 */
class ChallengeController extends Controller
{
    public function show(Request $request, GameChallenge $challenge, PublicBoard $board)
    {
        $this->mustBePublic($challenge);

        /*
         | The QR at the booth is /games/{slug}?code=…. The code goes into the
         | session and the address is tidied at once, so it is not sitting in the
         | address bar to be copied into a group chat along with the link, and
         | nobody ever has to type it.
         */
        if (is_string($code = $request->query('code')) && $code !== '') {
            PlayerSession::carryJoinCode($request, $challenge, $code);

            return redirect()->route('games.challenge', $challenge);
        }

        /** @var GamePlayer|null $player */
        $player = Auth::guard('player')->user();

        // A banned player reads the page like any passer-by, and is offered nothing.
        if ($player?->isBanned() || $player?->isAnonymised()) {
            $player = null;
        }

        $challenge->load(['event:id,title', 'games']);

        $now = now();

        // Whoever opens this page first after a round has ended is the one who
        // gets it ranked. Usually there is nothing due and this is one query.
        app(RoundSettler::class)->settleDueQuietly($challenge, $now);

        $moment = $challenge->isRunning() ? RoundClock::at($challenge, $now) : null;
        $joined = $player?->hasJoined($challenge) ?? false;

        return view('pages.games.challenge', [
            'challenge' => $challenge,
            'moment' => $moment,
            'now' => $now,
            // Built fresh, not taken from the feed's few-second cache: somebody
            // coming back from a run should find that run on the board.
            'board' => $board->of($challenge, $now) + ['server_now' => PublicBoard::milliseconds($now)],
            'feed' => route('games.board', $challenge->slug),
            'player' => $player,
            'joined' => $joined,
            'plays' => $joined ? $this->plays($challenge, $player, $moment, $now) : [],
            'hasJoinCode' => $challenge->acceptsJoinCode(PlayerSession::joinCodeFor($request, $challenge)),
        ]);
    }

    /**
     * The big screen: the boards, the countdown and a QR code, and nothing of
     * the website around them.
     *
     * Public, like the page, because everything on it is public already. The
     * ONE thing that is not is the join code of a challenge that has one, and
     * that is why the QR code only carries it when the screen was opened from
     * the link on the staff side, which is signed. Somebody who guesses this
     * address gets the boards and a QR code that leads to the page, where they
     * are asked for the code like anybody else.
     *
     * The signature is checked against the path alone, not the full address, so
     * it still holds when the site is reached through a proxy that changes the
     * scheme or the host.
     */
    public function screen(Request $request, GameChallenge $challenge, PublicBoard $board)
    {
        $this->mustBePublic($challenge);

        $challenge->load(['event:id,title', 'games']);

        $now = now();

        // The screen is very often the only thing looking when a round ends.
        app(RoundSettler::class)->settleDueQuietly($challenge, $now);

        $carriesCode = $challenge->needsJoinCode() && $request->hasValidRelativeSignature();

        return view('pages.games.screen', [
            'challenge' => $challenge,
            'board' => $board->of($challenge, $now) + ['server_now' => PublicBoard::milliseconds($now)],
            'feed' => route('games.board', $challenge->slug),
            'joinUrl' => $challenge->joinUrl(withCode: $carriesCode),
            'mustTypeCode' => $challenge->needsJoinCode() && ! $carriesCode,
        ]);
    }

    /**
     * Accept the rules and join.
     *
     * Behind the `player` middleware, so whoever reaches this is signed in, has
     * a display name and is not banned.
     */
    public function enrol(Request $request, GameChallenge $challenge): RedirectResponse
    {
        $this->mustBePublic($challenge);

        /** @var GamePlayer $player */
        $player = Auth::guard('player')->user();
        $page = redirect()->route('games.challenge', $challenge);

        if ($player->hasJoined($challenge)) {
            return $page->with('status', 'You have already joined this challenge.');
        }

        if ($challenge->isClosed()) {
            return $page->withErrors(['accept' => 'This challenge has finished, so nobody new can join it.']);
        }

        $data = $request->validate([
            'accept' => ['accepted'],
            'marketing' => ['nullable', 'boolean'],
            'join_code' => ['nullable', 'string', 'max:40'],
        ], [
            'accept.accepted' => 'Tick the box to accept the rules and the privacy policy before joining.',
        ]);

        // What they typed, if the form had to ask, and otherwise what the QR
        // link brought with it.
        $offered = filled($data['join_code'] ?? null)
            ? $data['join_code']
            : PlayerSession::joinCodeFor($request, $challenge);

        if (! $challenge->acceptsJoinCode($offered)) {
            return $page->withInput()->withErrors(['join_code' => filled($data['join_code'] ?? null)
                ? 'That is not the join code for this challenge. It is on the poster at the booth.'
                : 'This challenge is for people at the event. Scan the QR code at the booth, or type the join code shown there.']);
        }

        $wantsMarketing = (bool) ($data['marketing'] ?? false);
        $ip = $request->ip();

        DB::transaction(function () use ($challenge, $player, $wantsMarketing, $ip) {
            // firstOrCreate, and a unique index behind it: a button pressed
            // twice joins once.
            GameEnrolment::firstOrCreate(
                ['game_challenge_id' => $challenge->getKey(), 'game_player_id' => $player->getKey()],
                ['rules_accepted_at' => now(), 'joined_ip' => $ip],
            );

            /*
             | Only ever switched ON here. An unticked box is not a withdrawal:
             | somebody who agreed last month and leaves it empty today has not
             | changed their mind, and nothing is written at all for them.
             */
            if ($wantsMarketing) {
                if (! $player->marketing_consent) {
                    $player->forceFill([
                        'marketing_consent' => true,
                        'consent_recorded_at' => now(),
                        'consent_ip' => $ip,
                    ])->save();
                }

                CampaignContact::absorb(
                    email: $player->email,
                    phone: null,
                    name: $player->display_name,
                    consented: true,
                    source: CampaignContact::SOURCE_GAME,
                    ip: $ip,
                    eventId: $challenge->event_id,
                );
            }
        });

        return $page->with('status', sprintf('You are in, %s. Good luck.', $player->display_name));
    }

    /**
     * Each game of the challenge, as a player who has joined meets it: how many
     * runs they have left in the round that is on, and what is in the way if
     * they cannot start one.
     *
     * Only what the page shows. Pressing Play asks all of it again, on the
     * server, at the moment a run is handed out.
     *
     * @return array<int, array{game: \App\Models\Game, left: int|null, refusal: string|null}>
     */
    private function plays(GameChallenge $challenge, GamePlayer $player, ?RoundMoment $moment, CarbonInterface $now): array
    {
        if ($challenge->isClosed()) {
            return [];
        }

        $gate = app(AttemptGate::class);
        $ledger = app(AttemptLedger::class);
        $round = $moment?->isLive() ? $challenge->rounds()->where('sequence', $moment->sequence)->first() : null;

        return $challenge->games
            ->filter(fn ($game) => $game->is_active)
            ->map(fn ($game) => [
                'game' => $game,
                'left' => $round === null
                    ? null
                    : max(0, (int) $challenge->attempts_per_round - $ledger->usedBy($player, $round, $game)),
                'refusal' => $gate->refusalFor($player, $challenge, $game, $now)?->getMessage(),
            ])
            ->values()
            ->all();
    }

    /**
     * A draft does not exist as far as the public is concerned.
     *
     * 404 and not 403: an address somebody guessed should not be told that a
     * challenge by that name is being prepared.
     */
    private function mustBePublic(GameChallenge $challenge): void
    {
        if (! $challenge->isPublic()) {
            throw new NotFoundHttpException();
        }
    }
}
