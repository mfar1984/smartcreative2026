<?php

namespace App\Http\Controllers\Games;

use App\Http\Controllers\Controller;
use App\Models\ChessTournament;
use App\Models\GameChallenge;
use Illuminate\Contracts\Database\Eloquent\Builder;

/**
 * Everybody who has won a games prize, by challenge, newest first.
 *
 * Separate from the tournament hall of fame: different events, different people.
 *
 * Only the frozen record is read (game_winners): the name as it was when the
 * prize was confirmed, never the player's name today. A winner staff had hidden
 * from the public screens is left off. A challenge stays here after it stops
 * being listed on /games; the prizes were real.
 *
 * Chess tournaments have no prize record of that kind: who won one is where
 * its bracket or its league table left them, so their winning places are read
 * straight from the tournament and shown above the challenges.
 */
class HallOfFameController extends Controller
{
    private const PER_PAGE = 10;

    public function __invoke()
    {
        $shown = fn (Builder $query) => $query->where('is_shown', true);

        $challenges = GameChallenge::query()
            ->whereHas('winners', $shown)
            ->with(['event:id,title', 'winners' => $shown])
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        $chess = ChessTournament::query()
            ->where('status', ChessTournament::FINISHED)
            ->latest('finished_at')
            ->limit(12)
            ->get()
            ->each(fn (ChessTournament $one) => $one->setRelation('winners', $one->entries()->with('player')
                ->whereNotNull('place')->where('place', '<=', $one->prize_places)->orderBy('place')->get()));

        return view('pages.games.hall-of-fame', ['challenges' => $challenges, 'chess' => $chess]);
    }
}
