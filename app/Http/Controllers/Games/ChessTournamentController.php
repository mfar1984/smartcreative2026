<?php

namespace App\Http\Controllers\Games;

use App\Http\Controllers\Controller;
use App\Models\ChessMatch;
use App\Models\ChessPairing;
use App\Models\ChessTournament;
use App\Models\GamePlayer;
use App\Support\Chess\TournamentDirector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Chess tournaments, from the players' and the public's side.
 *
 * Anybody can look: the tournament's page with its league table and bracket,
 * the list of live games, and any one game on the big screen. Joining,
 * choosing colours, pressing Ready and playing need a signed-in player.
 *
 * Who plays whom and what a result leads to is TournamentDirector's; the game
 * on the board is ChessMatch's. This decides who may ask.
 */
class ChessTournamentController extends Controller
{
    public function __construct(private readonly TournamentDirector $director)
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
    private function shown(ChessTournament $chess): void
    {
        abort_if($chess->status === ChessTournament::DRAFT, 404);
    }

    /* ---------------------------------------------------------------------
     | Looking
     * ------------------------------------------------------------------ */

    public function index()
    {
        $tournaments = ChessTournament::query()->shown()->withCount('entries')->latest('id')->limit(30)->get();

        return view('pages.games.chess.index', [
            'running' => $tournaments->where('status', '!=', ChessTournament::FINISHED)->values(),
            'finished' => $tournaments->where('status', ChessTournament::FINISHED)->values()
                ->each(fn (ChessTournament $one) => $one->setRelation('winners', $this->winners($one))),
        ]);
    }

    public function show(ChessTournament $chess)
    {
        $this->shown($chess);

        $player = $this->player();
        $entry = $player ? $chess->entries()->where('game_player_id', $player->getKey())->first() : null;
        $next = $entry && $chess->isRunning() ? $this->director->nextFor($chess, $player) : null;
        $pairings = $chess->pairings()->with(['a', 'b', 'winner', 'matches'])->orderBy('id')->get();

        return view('pages.games.chess.show', [
            'tournament' => $chess,
            'player' => $player,
            'entry' => $entry,
            'next' => $next,
            'nextGame' => $next?->status === ChessPairing::PLAYING ? $next->game() : null,
            'entries' => $chess->entries()->with('player')->orderBy('id')->get(),
            'standings' => $chess->hasLeague() && $chess->started_at ? $this->director->standings($chess) : [],
            'bracket' => $pairings->where('stage', '!=', 'league'),
            'labels' => $pairings->pluck('label', 'key')->all(),
            'liveCount' => $chess->isRunning() ? $this->director->live($chess)->count() : 0,
            'winners' => $chess->status === ChessTournament::FINISHED ? $this->winners($chess) : collect(),
        ]);
    }

    /** Everybody who finished in a place that wins, best first. */
    private function winners(ChessTournament $chess)
    {
        return $chess->entries()->with('player')->whereNotNull('place')
            ->where('place', '<=', $chess->prize_places)->orderBy('place')->get();
    }

    /** The list of live games: for a screen on a wall, and for anybody's phone. */
    public function live(ChessTournament $chess)
    {
        $this->shown($chess);

        return view('pages.games.chess.live', [
            'tournament' => $chess,
            'config' => [
                'feed' => route('games.chess.feed', ['slug' => $chess->slug]),
                'back' => route('games.chess.show', $chess),
                'initial' => $this->feedFor($chess),
            ],
        ]);
    }

    /** One game on the big screen, with the sponsors' logos. Nobody moves from here. */
    public function watch(ChessTournament $chess, ChessMatch $match)
    {
        $this->shown($chess);

        return $this->board($chess, $match, null);
    }

    /* ---------------------------------------------------------------------
     | Taking part
     * ------------------------------------------------------------------ */

    public function join(ChessTournament $chess): RedirectResponse
    {
        $this->shown($chess);

        $refusal = $this->director->join($chess, $this->player());

        return $refusal === null
            ? redirect()->route('games.chess.show', $chess)->with('status', 'You are in. Stay near: you will see your first game here when the tournament starts.')
            : redirect()->route('games.chess.show', $chess)->withErrors(['join' => $refusal]);
    }

    public function leave(ChessTournament $chess): RedirectResponse
    {
        $this->shown($chess);

        return $this->director->leave($chess, $this->player())
            ? redirect()->route('games.chess.show', $chess)->with('status', 'You have left the tournament.')
            : redirect()->route('games.chess.show', $chess)->withErrors(['join' => 'You can only leave before the tournament starts.']);
    }

    /** The colours a player plays with: one for when they are White, one for Black. */
    public function pieces(Request $request, ChessTournament $chess): RedirectResponse
    {
        $this->shown($chess);

        $data = $request->validate([
            'light' => ['required', Rule::in($chess->light_pieces ?? [])],
            'dark' => ['required', Rule::in($chess->dark_pieces ?? [])],
        ], ['*' => 'Choose one of the colours on offer.']);

        $changed = $chess->entries()->where('game_player_id', $this->player()->getKey())->update($data);

        return $changed
            ? back()->with('status', 'Your colours are saved. They are used from your next game.')
            : back()->withErrors(['join' => 'Join the tournament first.']);
    }

    public function ready(ChessTournament $chess, ChessPairing $pairing): RedirectResponse
    {
        $this->shown($chess);
        abort_unless((int) $pairing->chess_tournament_id === (int) $chess->getKey(), 404);

        // Two players pressing Ready at the same moment: one at a time.
        $refusal = DB::transaction(function () use ($pairing) {
            $fresh = ChessPairing::query()->lockForUpdate()->findOrFail($pairing->getKey());

            return $this->director->ready($fresh, $this->player());
        });

        if ($refusal !== null) {
            return redirect()->route('games.chess.show', $chess)->withErrors(['join' => $refusal]);
        }

        $game = $pairing->refresh()->status === ChessPairing::PLAYING ? $pairing->load('matches')->game() : null;

        return $game
            ? redirect()->route('games.chess.play', [$chess, $game])
            : redirect()->route('games.chess.show', $chess)->with('status', 'You are ready. The clocks start as soon as your opponent is ready too.');
    }

    /** A player's own board. Anybody else who opens it is sent to watch. */
    public function play(ChessTournament $chess, ChessMatch $match)
    {
        $this->shown($chess);

        if (! $match->has($this->player())) {
            return redirect()->route('games.chess.watch', [$chess, $match]);
        }

        return $this->board($chess, $match, $this->player());
    }

    private function board(ChessTournament $chess, ChessMatch $match, ?GamePlayer $player)
    {
        $match->loadMissing(['host', 'guest', 'pairing']);

        abort_unless($match->pairing !== null && (int) $match->pairing->chess_tournament_id === (int) $chess->getKey(), 404);

        $now = self::nowMs();
        $match->flagIfOut($now);

        $watching = $player === null;
        $title = trim(($match->pairing->stage === 'league' ? 'League · ' : '') . $match->pairing->label);

        return response()
            ->view('pages.games.chess.board', [
                'tournament' => $chess,
                'match' => $match,
                'config' => [
                    'mode' => 'match',
                    'csrf' => csrf_token(),
                    'me' => $match->sideOf($player),
                    'game' => $chess->look($match->light, $match->dark),
                    'background_url' => $chess->backgroundUrl(),
                    'state' => $match->state($now),
                    'server_now' => $now,
                    'texts' => [
                        'eyebrow' => $chess->name . ' · ' . $title,
                        'note' => $match->pairing->stage === 'league'
                            ? 'The result is on the league table.'
                            : 'A drawn bracket game is played again, colours changed.',
                        'leave' => $watching ? 'All live games' : 'Back to the tournament',
                    ],
                    // Only where nobody is playing: the logos are for the big screen.
                    'screen' => $watching ? [
                        'title' => $chess->name . ' · ' . $title,
                        'sponsors' => $chess->sponsorList(),
                    ] : null,
                    'urls' => [
                        'state' => route('games.open.state', ['code' => $match->code]),
                        'move' => route('games.chess.move', [$chess, $match]),
                        'resign' => route('games.chess.resign', [$chess, $match]),
                        'exit' => $watching ? route('games.chess.live', $chess) : route('games.chess.show', $chess),
                    ],
                ],
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function move(Request $request, ChessTournament $chess, ChessMatch $match): JsonResponse
    {
        $player = $this->player();
        $move = $request->input('move');

        $refusal = ! is_int($move) ? 'That is not a move.' : DB::transaction(function () use ($match, $player, $move) {
            $fresh = ChessMatch::query()->lockForUpdate()->findOrFail($match->getKey());

            return $fresh->move($player, $move, self::nowMs());
        });

        $match->refresh();

        return response()->json(
            ['made' => $refusal === null, 'message' => $refusal, 'state' => $match->state(self::nowMs())],
            $refusal === null ? 200 : 422,
        );
    }

    public function resign(ChessTournament $chess, ChessMatch $match): JsonResponse
    {
        $made = $match->resign($this->player());

        return response()->json(['made' => $made, 'state' => $match->refresh()->state(self::nowMs())], $made ? 200 : 422);
    }

    /* ---------------------------------------------------------------------
     | The feed of live games
     * ------------------------------------------------------------------ */

    /**
     * Every game being played, with its moves and clocks. NO SESSION: the big
     * screen asks every two seconds for as long as the tournament lasts.
     */
    public function feed(string $slug): JsonResponse
    {
        $chess = ChessTournament::query()->shown()->where('slug', $slug)->firstOrFail();

        return response()->json($this->feedFor($chess))->header('Cache-Control', 'no-store');
    }

    /** @return array<string, mixed> */
    private function feedFor(ChessTournament $chess): array
    {
        $now = self::nowMs();

        return [
            'name' => $chess->name,
            'stage' => $chess->stageText(),
            'status' => $chess->status,
            'server_now' => $now,
            'games' => $this->director->live($chess)->map(function (ChessMatch $match) use ($chess, $now) {
                // A clock that has run out is noticed here too, so a game nobody
                // is looking at still ends.
                if ($match->flagIfOut($now)) {
                    return null;
                }

                return [
                    'label' => $match->pairing->label,
                    'url' => route('games.chess.watch', [$chess, $match]),
                ] + $match->state($now);
            })->filter()->values()->all(),
        ];
    }
}
