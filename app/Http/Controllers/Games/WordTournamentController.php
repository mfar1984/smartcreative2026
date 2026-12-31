<?php

namespace App\Http\Controllers\Games;

use App\Http\Controllers\Controller;
use App\Models\GamePlayer;
use App\Models\WordMatch;
use App\Models\WordPairing;
use App\Models\WordTournament;
use App\Support\Words\WordTournamentDirector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Smart Words tournaments, from the players' and the public's side.
 *
 * Anybody can look: the tournament's page with its league table and bracket,
 * the list of live games, and any one game on the big screen. Joining,
 * pressing Ready and playing need a signed-in player.
 *
 * Who plays whom and what a result leads to is WordTournamentDirector's; the
 * game on the board is WordMatch's. This decides who may ask.
 */
class WordTournamentController extends Controller
{
    public function __construct(private readonly WordTournamentDirector $director)
    {
    }

    private function player(): ?GamePlayer
    {
        return Auth::guard('player')->user();
    }

    private static function nowMs(): int
    {
        return (int) now()->getTimestampMs();
    }

    /** A draft is nobody's business but the staff's. */
    private function shown(WordTournament $words): void
    {
        abort_if($words->status === WordTournament::DRAFT, 404);
    }

    /** A game belongs to the tournament in its address, or it is not found. */
    private function ofThis(WordTournament $words, WordMatch $match): void
    {
        $match->loadMissing(['host', 'guest', 'pairing']);

        abort_unless($match->pairing !== null && (int) $match->pairing->word_tournament_id === (int) $words->getKey(), 404);
    }

    /* ---------------------------------------------------------------------
     | Looking
     * ------------------------------------------------------------------ */

    public function show(WordTournament $words)
    {
        $this->shown($words);

        $player = $this->player();
        $entry = $player ? $words->entries()->where('game_player_id', $player->getKey())->first() : null;
        $next = $entry && $words->isRunning() ? $this->director->nextFor($words, $player) : null;
        $pairings = $words->pairings()->with(['a', 'b', 'winner', 'matches'])->orderBy('id')->get();

        return view('pages.games.words.show', [
            'tournament' => $words,
            'player' => $player,
            'entry' => $entry,
            'next' => $next,
            'nextGame' => $next?->status === WordPairing::PLAYING ? $next->game() : null,
            'entries' => $words->entries()->with('player')->orderBy('id')->get(),
            'standings' => $words->hasLeague() && $words->started_at ? $this->director->standings($words) : [],
            'bracket' => $pairings->where('stage', '!=', 'league'),
            'labels' => $pairings->pluck('label', 'key')->all(),
            'liveCount' => $words->isRunning() ? $this->director->live($words)->count() : 0,
            'winners' => $words->status === WordTournament::FINISHED
                ? $words->entries()->with('player')->whereNotNull('place')->where('place', '<=', $words->prize_places)->orderBy('place')->get()
                : collect(),
        ]);
    }

    /** The list of live games: for a screen on a wall, and for anybody's phone. */
    public function live(WordTournament $words)
    {
        $this->shown($words);

        return view('pages.games.words.live', [
            'tournament' => $words,
            'config' => [
                'feed' => route('games.words.feed', ['slug' => $words->slug]),
                'back' => route('games.words.show', $words),
                'sponsors' => $words->sponsorList(),
                'initial' => $this->feedFor($words),
            ],
        ]);
    }

    /** One game on the big screen, with the sponsors' logos. Nobody plays from here. */
    public function watch(WordTournament $words, WordMatch $match)
    {
        $this->shown($words);

        return $this->board($words, $match, null);
    }

    /* ---------------------------------------------------------------------
     | Taking part
     * ------------------------------------------------------------------ */

    public function join(WordTournament $words): RedirectResponse
    {
        $this->shown($words);

        $refusal = $this->director->join($words, $this->player());

        return $refusal === null
            ? redirect()->route('games.words.show', $words)->with('status', 'You are in. Stay near: you will see your first game here when the tournament starts.')
            : redirect()->route('games.words.show', $words)->withErrors(['join' => $refusal]);
    }

    public function leave(WordTournament $words): RedirectResponse
    {
        $this->shown($words);

        return $this->director->leave($words, $this->player())
            ? redirect()->route('games.words.show', $words)->with('status', 'You have left the tournament.')
            : redirect()->route('games.words.show', $words)->withErrors(['join' => 'You can only leave before the tournament starts.']);
    }

    public function ready(WordTournament $words, WordPairing $pairing): RedirectResponse
    {
        $this->shown($words);
        abort_unless((int) $pairing->word_tournament_id === (int) $words->getKey(), 404);

        // Two players pressing Ready at the same moment: one at a time.
        $refusal = DB::transaction(function () use ($pairing) {
            $fresh = WordPairing::query()->lockForUpdate()->findOrFail($pairing->getKey());

            return $this->director->ready($fresh, $this->player());
        });

        if ($refusal !== null) {
            return redirect()->route('games.words.show', $words)->withErrors(['join' => $refusal]);
        }

        $game = $pairing->refresh()->status === WordPairing::PLAYING ? $pairing->load('matches')->game() : null;

        return $game
            ? redirect()->route('games.words.play', [$words, $game])
            : redirect()->route('games.words.show', $words)->with('status', 'You are ready. The game starts as soon as your opponent is ready too.');
    }

    /** A player's own board. Anybody else who opens it is sent to watch. */
    public function play(WordTournament $words, WordMatch $match)
    {
        $this->shown($words);

        if (! $match->has($this->player())) {
            return redirect()->route('games.words.watch', [$words, $match]);
        }

        return $this->board($words, $match, $this->player());
    }

    private function board(WordTournament $words, WordMatch $match, ?GamePlayer $player)
    {
        $this->ofThis($words, $match);

        $now = self::nowMs();
        $match->flagIfOut($now);

        $watching = $player === null;
        $seat = $match->seatOf($player);
        $title = trim(($match->pairing->stage === 'league' ? 'League · ' : '') . $match->pairing->label);

        return response()
            ->view('pages.games.words.board', [
                'tournament' => $words,
                'match' => $match,
                'config' => [
                    'mode' => 'match',
                    'csrf' => csrf_token(),
                    'seat' => $seat === null ? null : $match->seatToken($seat),
                    'state' => $match->state($now, $seat),
                    'server_now' => $now,
                    'texts' => [
                        'title' => $words->name . ' · ' . $title,
                        'note' => $match->pairing->stage === 'league'
                            ? 'The result is on the league table.'
                            : 'A drawn bracket game is played again, the other player first.',
                        'leave' => $watching ? 'All live games' : 'Back to the tournament',
                    ],
                    // Only where nobody is playing: the logos are for the big screen.
                    'screen' => $watching ? ['sponsors' => $words->sponsorList()] : null,
                    'urls' => [
                        'state' => route('games.words.state', ['code' => $match->code]),
                        'move' => route('games.words.move', [$words, $match]),
                        'resign' => route('games.words.resign', [$words, $match]),
                        'exit' => $watching ? route('games.words.live', $words) : route('games.words.show', $words),
                    ],
                ],
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function move(Request $request, WordTournament $words, WordMatch $match): JsonResponse
    {
        $this->ofThis($words, $match);

        return WordOpenPlayController::turn($request, $match, $this->player());
    }

    public function resign(WordTournament $words, WordMatch $match): JsonResponse
    {
        $this->ofThis($words, $match);

        return WordOpenPlayController::giveUp($match, $this->player());
    }

    /* ---------------------------------------------------------------------
     | The feed of live games
     * ------------------------------------------------------------------ */

    /**
     * Every game being played, as it stands. NO SESSION: the big screen asks
     * every two seconds for as long as the tournament lasts. Nobody's hand is
     * in it.
     */
    public function feed(string $slug): JsonResponse
    {
        $words = WordTournament::query()->shown()->where('slug', $slug)->firstOrFail();

        return response()->json($this->feedFor($words))->header('Cache-Control', 'no-store');
    }

    /** @return array<string, mixed> */
    private function feedFor(WordTournament $words): array
    {
        $now = self::nowMs();

        return [
            'name' => $words->name,
            'stage' => $words->stageText(),
            'status' => $words->status,
            'server_now' => $now,
            'games' => $this->director->live($words)->map(function (WordMatch $match) use ($words, $now) {
                // A clock that has run out is noticed here too, so a game nobody
                // is looking at still ends.
                if ($match->flagIfOut($now)) {
                    return null;
                }

                return [
                    'label' => $match->pairing->label,
                    'url' => route('games.words.watch', [$words, $match]),
                ] + $match->state($now);
            })->filter()->values()->all(),
        ];
    }
}
