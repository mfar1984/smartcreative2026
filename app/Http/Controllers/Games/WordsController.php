<?php

namespace App\Http\Controllers\Games;

use App\Games\Words\WordsRules;
use App\Http\Controllers\Controller;
use App\Models\GameChallenge;
use App\Models\WordMatch;
use App\Models\WordTournament;
use App\Support\Games\GameSettings;
use App\Support\Words\WordList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * Smart Words: its front page, and the two answers its pages ask for without
 * a session.
 *
 * The front page puts the three ways to play side by side: against the
 * computer (a challenge, like any other game), against another player (Open
 * Play), and in a tournament.
 */
class WordsController extends Controller
{
    public function index()
    {
        $player = Auth::guard('player')->user();
        $openPlay = GameSettings::openPlay();
        $tournaments = WordTournament::query()->shown()->withCount('entries')->latest('id')->limit(30)->get();

        $mine = collect();
        $waiting = collect();
        $recent = collect();

        if ($openPlay && $player !== null) {
            $friendIds = array_map('intval', $player->friends()->modelKeys());

            $mine = WordMatch::query()->liveFor($player)->with(['host', 'guest'])->latest('id')->get()
                ->reject(fn (WordMatch $match) => $match->waitedTooLong())->values();

            $waiting = WordMatch::query()->open()->with(['host', 'invited'])
                ->where('host_id', '!=', $player->getKey())->latest('id')->limit(40)->get()
                ->filter(fn (WordMatch $match) => $match->listedFor($player, $friendIds))->values();

            $recent = WordMatch::query()->with(['host', 'guest'])
                ->whereNull('word_pairing_id')->where('status', WordMatch::FINISHED)
                ->where(fn ($either) => $either->where('host_id', $player->getKey())->orWhere('guest_id', $player->getKey()))
                ->latest('finished_at')->limit(5)->get();
        }

        return view('pages.games.words.index', [
            'player' => $player,
            'openPlay' => $openPlay,
            'challenges' => GameChallenge::query()->running()
                ->whereHas('games', fn ($games) => $games->where('slug', 'words'))->latest('id')->limit(6)->get(),
            'running' => $tournaments->where('status', '!=', WordTournament::FINISHED)->values(),
            'finished' => $tournaments->where('status', WordTournament::FINISHED)->values()
                ->each(fn (WordTournament $one) => $one->setRelation('winners', $one->entries()->with('player')
                    ->whereNotNull('place')->where('place', '<=', $one->prize_places)->orderBy('place')->get())),
            'mine' => $mine,
            'waiting' => $waiting,
            'recent' => $recent,
        ]);
    }

    /**
     * Every word of one language, a word a line. NO SESSION.
     *
     * The page that plays against the computer needs the whole list: the
     * computer finds its words in it. The address carries the list's version,
     * so a browser keeps its copy until staff change a word.
     */
    public function list(string $language): Response
    {
        abort_unless(isset(WordsRules::LANGUAGES[$language]), 404);

        return response(WordList::text($language), 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Cache-Control' => 'public, max-age=604800',
        ]);
    }

    /**
     * How one game between two players stands. NO SESSION: both players' pages
     * and every screen that shows the game ask this about once a second.
     *
     * A hand is its own player's business, so a player's page sends the token
     * it was given with the page (X-Seat) and is handed that seat's letters.
     * Without it the answer has the board and the scores and nobody's hand.
     *
     * It is also where a clock that has run out is noticed.
     */
    public function state(Request $request, string $code): JsonResponse
    {
        $match = WordMatch::query()->with(['host', 'guest'])->where('code', $code)->firstOrFail();

        // A tournament's game is there whenever the games are; an Open Play
        // game only while Open Play is switched on.
        abort_unless($match->word_pairing_id !== null || GameSettings::openPlay(), 404);

        $now = (int) now()->getTimestampMs();

        $match->flagIfOut($now);

        return response()->json($match->state($now, $match->seatForToken($request->header('X-Seat'))))
            ->header('Cache-Control', 'no-store');
    }
}
