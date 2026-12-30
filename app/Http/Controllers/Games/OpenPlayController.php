<?php

namespace App\Http\Controllers\Games;

use App\Games\Chess\ChessGame;
use App\Http\Controllers\Controller;
use App\Models\ChessMatch;
use App\Models\GameFriendship;
use App\Models\GamePlayer;
use App\Support\Games\GameSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Open Play: chess between two players, open to everybody who has signed in.
 *
 * A player chooses an icon, makes friends, creates a game and waits in its
 * room for somebody to sit down, or sits down at somebody else's. None of it
 * belongs to a challenge and none of it reaches a leaderboard.
 *
 * Staff switch it on (Settings, General). While it is off every address here
 * answers 404, the same as the rest of the games when the master switch is off.
 *
 * The game itself is kept by ChessMatch, which checks every move against the
 * rules and keeps the clocks. This only decides who may ask.
 */
class OpenPlayController extends Controller
{
    public function __construct()
    {
        abort_unless(GameSettings::openPlay(), 404);
    }

    private function player(): GamePlayer
    {
        return Auth::guard('player')->user();
    }

    private static function nowMs(): int
    {
        return (int) now()->getTimestampMs();
    }

    /* ---------------------------------------------------------------------
     | The lobby
     * ------------------------------------------------------------------ */

    public function index()
    {
        $player = $this->player();

        // Before anything else, an icon: it is how everybody here is told apart.
        if ($player->icon === null) {
            return redirect()->route('games.open.icon');
        }

        $friends = $player->friends();
        $friendIds = array_map('intval', $friends->modelKeys());

        $waiting = ChessMatch::query()->open()
            ->with(['host', 'invited'])
            ->where('host_id', '!=', $player->getKey())
            ->latest('id')->limit(40)->get()
            // Only the games this player could sit down at.
            ->filter(fn (ChessMatch $match) => $match->listedFor($player, $friendIds))
            ->values();

        return view('pages.games.open.hub', [
            'player' => $player,
            'mine' => ChessMatch::query()->liveFor($player)->with(['host', 'guest'])->latest('id')->get()
                ->reject(fn (ChessMatch $match) => $match->waitedTooLong())->values(),
            'waiting' => $waiting,
            'friends' => $friends,
            'requests' => GameFriendship::query()->with('requester')
                ->where('addressee_id', $player->getKey())->whereNull('accepted_at')->latest('id')->get(),
            'asked' => GameFriendship::query()->with('addressee')
                ->where('requester_id', $player->getKey())->whereNull('accepted_at')->latest('id')->get(),
            'recent' => ChessMatch::query()->with(['host', 'guest'])
                ->whereNull('chess_pairing_id')
                ->where('status', ChessMatch::FINISHED)
                ->where(fn ($either) => $either->where('host_id', $player->getKey())->orWhere('guest_id', $player->getKey()))
                ->latest('finished_at')->limit(5)->get(),
        ]);
    }

    /* ---------------------------------------------------------------------
     | The icon
     * ------------------------------------------------------------------ */

    public function icon()
    {
        return view('pages.games.open.icon', ['player' => $this->player()]);
    }

    public function saveIcon(Request $request): RedirectResponse
    {
        $data = $request->validate(
            ['icon' => ['required', 'integer', Rule::in(array_keys(GamePlayer::ICONS))]],
            ['icon.*' => 'Choose one of the icons.'],
        );

        $this->player()->update(['icon' => (int) $data['icon']]);

        return redirect()->route('games.open')
            ->with('status', sprintf('Your icon is %s.', GamePlayer::ICONS[(int) $data['icon']]));
    }

    /* ---------------------------------------------------------------------
     | Friends
     * ------------------------------------------------------------------ */

    public function addFriend(Request $request): RedirectResponse
    {
        $player = $this->player();
        $name = GamePlayer::normaliseName((string) $request->input('name'));
        $other = $name === '' ? null : GamePlayer::query()->named($name)->whereNull('banned_at')->whereNull('anonymised_at')->first();

        if ($other === null) {
            return back()->withErrors(['name' => 'Nobody plays under that name. Check the spelling.'])->withInput();
        }

        if ($other->is($player)) {
            return back()->withErrors(['name' => 'That is your own name.'])->withInput();
        }

        $existing = GameFriendship::between($player, $other);

        if ($existing?->isAccepted()) {
            return back()->with('status', sprintf('%s is already your friend.', $other->label()));
        }

        // They had already asked: asking back is the same as saying yes.
        if ($existing !== null && $existing->addressee_id === $player->getKey()) {
            $existing->update(['accepted_at' => now()]);

            return back()->with('status', sprintf('You and %s are now friends.', $other->label()));
        }

        GameFriendship::firstOrCreate(['requester_id' => $player->getKey(), 'addressee_id' => $other->getKey()]);

        return back()->with('status', sprintf('%s has been asked. They become a friend once they accept.', $other->label()));
    }

    public function acceptFriend(GameFriendship $friendship): RedirectResponse
    {
        abort_unless($friendship->addressee_id === $this->player()->getKey(), 404);

        $friendship->update(['accepted_at' => $friendship->accepted_at ?? now()]);

        return back()->with('status', sprintf('You and %s are now friends.', $friendship->requester->label()));
    }

    /** Decline a request, take one back, or end a friendship: all the same deletion. */
    public function removeFriend(GameFriendship $friendship): RedirectResponse
    {
        abort_unless(in_array($this->player()->getKey(), [$friendship->requester_id, $friendship->addressee_id], true), 404);

        $friendship->delete();

        return back()->with('status', 'Done.');
    }

    /* ---------------------------------------------------------------------
     | Creating a game, and its room
     * ------------------------------------------------------------------ */

    public function create()
    {
        return view('pages.games.open.create', ['player' => $this->player()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $player = $this->player();

        $data = $request->validate([
            'time' => ['required', Rule::in(array_keys(ChessMatch::TIMES))],
            'access' => ['required', Rule::in(array_keys(ChessMatch::ACCESS))],
        ]);

        // One game at a time: the one already open is where they are sent.
        $live = ChessMatch::query()->liveFor($player)->latest('id')->first();

        if ($live !== null && ! $live->waitedTooLong()) {
            return redirect()->route('games.open.room', $live)
                ->with('status', 'You already have a game open. Finish or close it before creating another.');
        }

        [, $minutes, $increment] = ChessMatch::TIMES[$data['time']];

        $match = ChessMatch::create([
            'code' => ChessMatch::newCode(),
            'host_id' => $player->getKey(),
            'minutes' => $minutes,
            'increment' => $increment,
            'access' => $data['access'],
            'status' => ChessMatch::WAITING,
        ]);

        return redirect()->route('games.open.room', $match);
    }

    /** Typing a code somebody sent. */
    public function find(Request $request): RedirectResponse
    {
        $code = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $request->input('code')));
        $match = $code === '' ? null : ChessMatch::where('code', $code)->first();

        if ($match === null) {
            return back()->withErrors(['code' => 'There is no game with that code.'])->withInput();
        }

        return redirect()->route('games.open.room', $match);
    }

    /** The waiting room while the game waits; the board once it is being played. */
    public function room(ChessMatch $match)
    {
        $player = $this->player();

        // A tournament's games have pages of their own.
        abort_if($match->chess_pairing_id !== null, 404);

        $match->loadMissing(['host', 'guest']);

        if ($match->status === ChessMatch::WAITING) {
            $isHost = $match->host_id === $player->getKey();

            return view('pages.games.open.room', [
                'match' => $match,
                'player' => $player,
                'isHost' => $isHost,
                'mayJoin' => $match->admits($player),
                'friends' => $isHost ? $player->friends() : collect(),
                'invitedIds' => $match->invited()->pluck('game_players.id')->all(),
                'others' => ChessMatch::query()->open()->with('host')->whereKeyNot($match->getKey())
                    ->where('access', ChessMatch::ANYONE)->where('host_id', '!=', $player->getKey())->latest('id')->limit(6)->get(),
            ]);
        }

        abort_if($match->status === ChessMatch::CLOSED, 404);

        $now = self::nowMs();
        $match->flagIfOut($now);

        $look = collect((new ChessGame)->optionFields())->whereIn('key', ['board', 'light', 'dark', 'background'])
            ->mapWithKeys(fn (array $field) => [$field['key'] => $field['default']])->all();

        return response()
            ->view('pages.games.open.play', [
                'match' => $match,
                'config' => [
                    'mode' => 'match',
                    'csrf' => csrf_token(),
                    'me' => $match->sideOf($player),
                    'game' => $look,
                    'state' => $match->state($now),
                    'server_now' => $now,
                    'urls' => [
                        'state' => route('games.open.state', ['code' => $match->code]),
                        'move' => route('games.open.move', $match),
                        'resign' => route('games.open.resign', $match),
                        'exit' => route('games.open'),
                    ],
                ],
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function join(ChessMatch $match): RedirectResponse
    {
        $player = $this->player();

        // Two people pressing Join at once: the row is locked, and the second finds the seat taken.
        $seated = DB::transaction(function () use ($match, $player) {
            $fresh = ChessMatch::query()->lockForUpdate()->findOrFail($match->getKey());

            if (! $fresh->admits($player)) {
                return false;
            }

            $fresh->seat($player, self::nowMs());

            return true;
        });

        return $seated
            ? redirect()->route('games.open.room', $match)
            : redirect()->route('games.open.room', $match)->withErrors(['join' => 'That seat has just been taken.']);
    }

    public function invite(Request $request, ChessMatch $match): RedirectResponse
    {
        $player = $this->player();

        abort_unless($match->host_id === $player->getKey() && $match->status === ChessMatch::WAITING, 404);

        // Only a friend can be invited by name. Anybody else is sent the code.
        $friend = $player->friends()->firstWhere('id', (int) $request->input('player'));

        if ($friend === null) {
            return back()->withErrors(['invite' => 'Only a friend can be invited. Send anybody else the code.']);
        }

        $match->invited()->syncWithoutDetaching([$friend->getKey()]);

        return back()->with('status', sprintf('%s is invited. This game is now on their Open Play page.', $friend->label()));
    }

    public function close(ChessMatch $match): RedirectResponse
    {
        abort_unless($match->host_id === $this->player()->getKey() && $match->status === ChessMatch::WAITING, 404);

        $match->update(['status' => ChessMatch::CLOSED, 'version' => $match->version + 1]);

        return redirect()->route('games.open')->with('status', 'That game is closed.');
    }

    /* ---------------------------------------------------------------------
     | Playing
     * ------------------------------------------------------------------ */

    public function move(Request $request, ChessMatch $match): JsonResponse
    {
        $player = $this->player();
        $move = $request->input('move');

        $refusal = ! is_int($move) ? 'That is not a move.' : DB::transaction(function () use ($match, $player, $move) {
            // One move at a time, whatever arrives together.
            $fresh = ChessMatch::query()->lockForUpdate()->findOrFail($match->getKey());

            return $fresh->move($player, $move, self::nowMs());
        });

        $match->refresh();

        return response()->json(
            ['made' => $refusal === null, 'message' => $refusal, 'state' => $match->state(self::nowMs())],
            $refusal === null ? 200 : 422,
        );
    }

    public function resign(ChessMatch $match): JsonResponse
    {
        $made = $match->resign($this->player());

        return response()->json(['made' => $made, 'state' => $match->refresh()->state(self::nowMs())], $made ? 200 : 422);
    }
}
