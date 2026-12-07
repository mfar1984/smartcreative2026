<?php

namespace App\Http\Controllers\Games;

use App\Http\Controllers\Controller;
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

        return view('pages.games.hall-of-fame', ['challenges' => $challenges]);
    }
}
