<?php

namespace App\Http\Controllers\Admin\Game\Concerns;

use App\Models\GameChallenge;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The challenge picker at the top of the Leaderboard and Winners screens.
 *
 * A CHALLENGE IS ALWAYS CHOSEN FIRST, and named at the top. Two challenges can
 * be open at the same booth on the same day, and a result struck out or a prize
 * confirmed on the wrong one is somebody's prize.
 */
trait PicksChallenge
{
    /**
     * Every challenge that has been opened: running ones first, then by date.
     * The sixty newest; a booth does not look further back than that.
     *
     * @return Collection<int, GameChallenge>
     */
    protected function choices(): Collection
    {
        return GameChallenge::query()
            ->where('status', '!=', GameChallenge::STATUS_DRAFT)
            ->orderByDesc('starts_at')
            ->limit(60)
            ->get(['id', 'name', 'slug', 'status', 'starts_at', 'ends_at', 'round_minutes'])
            ->sortBy(fn (GameChallenge $challenge) => $challenge->isRunning() ? 0 : 1)
            ->values();
    }

    /** The challenge the address names, or null. A draft has no board and is not one. */
    protected function chosen(Request $request): ?GameChallenge
    {
        $id = $request->query('challenge');

        if (! is_string($id) || ! ctype_digit($id)) {
            return null;
        }

        return GameChallenge::query()
            ->where('status', '!=', GameChallenge::STATUS_DRAFT)
            ->find((int) $id);
    }

    /**
     * Nothing asked for and only one running challenge it could mean: that one.
     *
     * @param  Collection<int, GameChallenge>  $choices
     */
    protected function onlyRunning(Request $request, Collection $choices): ?GameChallenge
    {
        if ($request->has('challenge')) {
            return null;
        }

        $running = $choices->filter(fn (GameChallenge $choice) => $choice->isRunning());

        return $running->count() === 1 ? $running->first() : null;
    }
}
