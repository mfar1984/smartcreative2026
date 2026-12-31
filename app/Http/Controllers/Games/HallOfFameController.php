<?php

namespace App\Http\Controllers\Games;

use App\Http\Controllers\Controller;
use App\Models\ChessTournament;
use App\Models\WordTournament;
use App\Models\GameChallenge;
use App\Models\QuizSession;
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
 *
 * A quiz is the same: its places are where the points left the players when it
 * ended, and only a quiz whose host asked for it is shown.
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

        $words = WordTournament::query()
            ->where('status', WordTournament::FINISHED)
            ->where('hall_of_fame', true)
            ->latest('finished_at')
            ->limit(12)
            ->get()
            ->each(fn (WordTournament $one) => $one->setRelation('winners', $one->entries()->with('player')
                ->whereNotNull('place')->where('place', '<=', $one->prize_places)->orderBy('place')->get()))
            ->filter(fn (WordTournament $one) => $one->winners->isNotEmpty())
            ->values();

        $quizzes = QuizSession::query()
            ->where('status', QuizSession::FINISHED)
            ->where('hall_of_fame', true)
            ->latest('finished_at')
            ->limit(12)
            ->get()
            ->each(fn (QuizSession $one) => $one->setRelation('winners', $one->activePlayers()
                ->whereNotNull('place')->where('place', '<=', $one->prize_places)->orderBy('place')->get()))
            ->filter(fn (QuizSession $one) => $one->winners->isNotEmpty())
            ->values();

        return view('pages.games.hall-of-fame', ['challenges' => $challenges, 'chess' => $chess, 'words' => $words, 'quizzes' => $quizzes]);
    }
}
