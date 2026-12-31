<?php

namespace App\Http\Controllers\Games;

use App\Games\Words\WordsRules;
use App\Http\Controllers\Controller;
use App\Models\GamePlayer;
use App\Models\WordMatch;
use App\Support\Games\GameSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Open Play for Smart Words: a game between two players, with no challenge
 * and no tournament.
 *
 * A player creates a game and waits in its room, or sits down at somebody
 * else's. Icons and friends are the ones of Open Play itself; this only adds
 * the word games. Staff switch Open Play on (Settings, General): while it is
 * off every address here answers 404.
 *
 * The game is kept by WordMatch, which checks every turn against the rules
 * and the word list, keeps the clocks, and keeps each hand to its own player.
 * This only decides who may ask.
 */
class WordOpenPlayController extends Controller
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
     | Creating a game, and its room
     * ------------------------------------------------------------------ */

    public function create()
    {
        $player = $this->player();

        // An icon first: it is how everybody in Open Play is told apart.
        if ($player->icon === null) {
            return redirect()->route('games.open.icon');
        }

        return view('pages.games.words.open.create', ['player' => $player]);
    }

    public function store(Request $request): RedirectResponse
    {
        $player = $this->player();

        $data = $request->validate([
            'language' => ['required', Rule::in(array_keys(WordsRules::LANGUAGES))],
            'size' => ['required', Rule::in(WordsRules::SIZES)],
            'minutes' => ['required', Rule::in(array_keys(WordMatch::TIMES))],
            'wrong_word' => ['required', Rule::in(array_keys(WordMatch::WRONG_WORD))],
            'access' => ['required', Rule::in(array_keys(WordMatch::ACCESS))],
        ]);

        // One game at a time: the one already open is where they are sent.
        $live = WordMatch::query()->liveFor($player)->latest('id')->first();

        if ($live !== null && ! $live->waitedTooLong()) {
            return redirect()->route('games.words.open.room', $live)
                ->with('status', 'You already have a game open. Finish or close it before creating another.');
        }

        $match = WordMatch::create([
            'code' => WordMatch::newCode(),
            'host_id' => $player->getKey(),
            'language' => $data['language'],
            'size' => (int) $data['size'],
            'look' => 'paper',
            'wrong_word' => $data['wrong_word'],
            'bonus' => WordMatch::DEFAULT_BONUS,
            'minutes' => (int) $data['minutes'],
            'access' => $data['access'],
            'status' => WordMatch::WAITING,
        ]);

        return redirect()->route('games.words.open.room', $match);
    }

    /** Typing a code somebody sent. */
    public function find(Request $request): RedirectResponse
    {
        $code = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $request->input('code')));
        $match = $code === '' ? null : WordMatch::query()->whereNull('word_pairing_id')->where('code', $code)->first();

        if ($match === null) {
            return back()->withErrors(['code' => 'There is no game with that code.'])->withInput();
        }

        return redirect()->route('games.words.open.room', $match);
    }

    /** The waiting room while the game waits; the board once it is being played. */
    public function room(WordMatch $match)
    {
        $player = $this->player();

        // A tournament's games have pages of their own.
        abort_if($match->word_pairing_id !== null, 404);

        $match->loadMissing(['host', 'guest']);

        if ($match->status === WordMatch::WAITING) {
            $isHost = (int) $match->host_id === (int) $player->getKey();

            return view('pages.games.words.open.room', [
                'match' => $match,
                'player' => $player,
                'isHost' => $isHost,
                'mayJoin' => $match->admits($player),
                'friends' => $isHost ? $player->friends() : collect(),
                'invitedIds' => $match->invited()->pluck('game_players.id')->all(),
            ]);
        }

        abort_if($match->status === WordMatch::CLOSED, 404);

        $now = self::nowMs();
        $match->flagIfOut($now);

        $seat = $match->seatOf($player);

        return response()
            ->view('pages.games.words.open.play', [
                'match' => $match,
                'config' => [
                    'mode' => 'match',
                    'csrf' => csrf_token(),
                    'seat' => $seat === null ? null : $match->seatToken($seat),
                    'state' => $match->state($now, $seat),
                    'server_now' => $now,
                    'texts' => [
                        'title' => 'Open Play · ' . $match->codeText(),
                        'leave' => 'Back to Smart Words',
                    ],
                    'screen' => null,
                    'urls' => [
                        'state' => route('games.words.state', ['code' => $match->code]),
                        'move' => route('games.words.open.move', $match),
                        'resign' => route('games.words.open.resign', $match),
                        'exit' => route('games.words'),
                    ],
                ],
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function join(WordMatch $match): RedirectResponse
    {
        $player = $this->player();

        abort_if($match->word_pairing_id !== null, 404);

        if ($player->icon === null) {
            return redirect()->route('games.open.icon');
        }

        // Two people pressing Join at once: the row is locked, and the second finds the seat taken.
        $seated = DB::transaction(function () use ($match, $player) {
            $fresh = WordMatch::query()->lockForUpdate()->findOrFail($match->getKey());

            if (! $fresh->admits($player)) {
                return false;
            }

            $fresh->seat($player, self::nowMs());

            return true;
        });

        return $seated
            ? redirect()->route('games.words.open.room', $match)
            : redirect()->route('games.words.open.room', $match)->withErrors(['join' => 'That seat has just been taken.']);
    }

    public function invite(Request $request, WordMatch $match): RedirectResponse
    {
        $player = $this->player();

        abort_unless((int) $match->host_id === (int) $player->getKey() && $match->status === WordMatch::WAITING, 404);

        // Only a friend can be invited by name. Anybody else is sent the code.
        $friend = $player->friends()->firstWhere('id', (int) $request->input('player'));

        if ($friend === null) {
            return back()->withErrors(['invite' => 'Only a friend can be invited. Send anybody else the code.']);
        }

        $match->invited()->syncWithoutDetaching([$friend->getKey()]);

        return back()->with('status', sprintf('%s is invited. This game is now on their Smart Words page.', $friend->label()));
    }

    public function close(WordMatch $match): RedirectResponse
    {
        abort_unless((int) $match->host_id === (int) $this->player()->getKey() && $match->status === WordMatch::WAITING, 404);

        $match->update(['status' => WordMatch::CLOSED, 'version' => $match->version + 1]);

        return redirect()->route('games.words')->with('status', 'That game is closed.');
    }

    /* ---------------------------------------------------------------------
     | Playing
     * ------------------------------------------------------------------ */

    public function move(Request $request, WordMatch $match): JsonResponse
    {
        abort_if($match->word_pairing_id !== null, 404);

        return self::turn($request, $match, $this->player());
    }

    public function resign(WordMatch $match): JsonResponse
    {
        abort_if($match->word_pairing_id !== null, 404);

        return self::giveUp($match, $this->player());
    }

    /**
     * One turn of a player's: a word put down, letters changed, or a pass.
     * Shared with the tournament's games, which are played the same way.
     */
    public static function turn(Request $request, WordMatch $match, GamePlayer $player): JsonResponse
    {
        $type = $request->input('type');

        // One turn at a time, whatever arrives together.
        $answer = DB::transaction(function () use ($request, $match, $player, $type) {
            $fresh = WordMatch::query()->lockForUpdate()->findOrFail($match->getKey());
            $now = self::nowMs();

            return match ($type) {
                'place' => $fresh->place($player, $request->input('tiles'), $now),
                'swap' => $fresh->swap($player, $request->input('letters'), $now),
                'pass' => $fresh->pass($player, $now),
                default => ['made' => false, 'message' => 'That is not a turn.'],
            };
        });

        $match->refresh()->loadMissing(['host', 'guest']);

        return response()->json(
            $answer + ['state' => $match->state(self::nowMs(), $match->seatOf($player))],
            $answer['made'] || isset($answer['rejected']) ? 200 : 422,
        );
    }

    public static function giveUp(WordMatch $match, GamePlayer $player): JsonResponse
    {
        $made = DB::transaction(fn () => WordMatch::query()->lockForUpdate()->findOrFail($match->getKey())->resign($player));

        $match->refresh()->loadMissing(['host', 'guest']);

        return response()->json(['made' => $made, 'state' => $match->state(self::nowMs(), $match->seatOf($player))], $made ? 200 : 422);
    }
}
