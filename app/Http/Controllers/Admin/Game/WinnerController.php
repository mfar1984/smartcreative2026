<?php

namespace App\Http\Controllers\Admin\Game;

use App\Http\Controllers\Admin\Game\Concerns\ChecksGamePermission;
use App\Http\Controllers\Admin\Game\Concerns\PicksChallenge;
use App\Http\Controllers\Controller;
use App\Models\GameChallenge;
use App\Models\GameRound;
use App\Models\GameWinner;
use App\Services\AdminLogger;
use App\Support\Games\GameSettings;
use App\Support\Games\RoundSettler;
use App\Support\Games\WinnerBook;
use App\Support\Games\WinnerRefused;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Who has won what, and whether they have collected it.
 *
 * A round's winners are worked out automatically and shown as provisional. They
 * become official when somebody presses Confirm, which copies them into a record
 * that does not change afterwards. A prize is ticked off here when it is handed
 * over, once. The overall winners can be confirmed when the challenge is closed.
 *
 * The rules (one prize each, the order of confirming, what a claim locks) are
 * WinnerBook's. This reads the request, asks, and writes the log.
 */
class WinnerController extends Controller
{
    use ChecksGamePermission;
    use PicksChallenge;

    public function index(Request $request, RoundSettler $settler, WinnerBook $book)
    {
        $this->need($request, 'games.winners.view');

        $user = $request->user();
        $choices = $this->choices();
        $challenge = $this->chosen($request);

        if ($challenge === null && ($single = $this->onlyRunning($request, $choices)) !== null) {
            return redirect()->route('admin.games.winners.index', ['challenge' => $single->id]);
        }

        $shared = [
            'choices' => $choices,
            'challenge' => $challenge,
            'enabled' => GameSettings::enabled(),
            'canSeeSettings' => $user->hasPermission('games.settings.view'),
            'canSeeChallenge' => $user->hasPermission('games.challenges.view'),
            'canSeeBoard' => $user->hasPermission('games.leaderboard.view'),
            'canSeePlayers' => $user->hasPermission('games.players.view'),
            'canConfirm' => $user->hasPermission('games.winners.confirm'),
            'canClaim' => $user->hasPermission('games.winners.claim'),
        ];

        if ($challenge === null) {
            return view('admin.game.winners', $shared + ['unknown' => $request->filled('challenge')]);
        }

        $now = now();

        // Not quietly: a round that cannot be counted is a prize that cannot be
        // confirmed, and this is the screen that has to say so.
        $settler->settleDue($challenge, $now);

        $challenge->refresh()->load('games');
        $rounds = $challenge->rounds()->get()->each(fn (GameRound $round) => $round->setRelation('challenge', $challenge));
        $records = $challenge->winners()->with(['claimer:id,name', 'confirmer:id,name', 'player'])->get()->groupBy('round_sequence');

        $blocks = $challenge->hasRoundPrizes()
            ? $rounds->map(fn (GameRound $round) => [
                'round' => $round,
                'confirmed' => $records->get($round->sequence, collect()),
                'provisional' => $round->isSettled() && ! $round->winnersConfirmed() ? $book->provisional($round) : collect(),
                'blockedBy' => $this->waitingFor($challenge, $rounds, $round),
                'ended' => $round->ends_at->getTimestamp() <= $now->getTimestamp(),
            ])
            : collect();

        $overall = $challenge->hasOverallPrizes() ? [
            'confirmed' => $records->get(GameWinner::OVERALL, collect()),
            'provisional' => $challenge->overallConfirmed() ? collect() : $book->provisionalOverall($challenge),
            'unsettled' => $rounds->filter(fn (GameRound $round) => ! $round->isSettled())->count(),
        ] : null;

        return view('admin.game.winners', $shared + [
            'unknown' => false,
            'rounds' => $rounds,
            'blocks' => $blocks,
            'overall' => $overall,
            'now' => $now,
        ]);
    }

    /* ---------------------------------------------------------------------
     | A round
     * ------------------------------------------------------------------ */

    public function confirmRound(Request $request, GameRound $round, RoundSettler $settler, WinnerBook $book): RedirectResponse
    {
        $this->need($request, 'games.winners.confirm');

        $challenge = $round->challenge;
        $settler->settleDue($challenge, now());
        $round->refresh();

        try {
            $winners = $book->confirm($round, $request->user(), now());
        } catch (WinnerRefused $refusal) {
            return $this->back($challenge)->withErrors(['winners' => $refusal->getMessage()]);
        }

        AdminLogger::activity('games.winners.confirm', sprintf(
            'Confirmed the winners of round %d of "%s": %s.',
            $round->sequence,
            $challenge->name,
            $this->names($winners),
        ));
        AdminLogger::audit($round, 'winners.confirm', null, ['winners' => $this->figures($winners)]);

        return $this->back($challenge)->with('status', $winners->isEmpty()
            ? sprintf('Round %d is confirmed. Nobody had a result in it, so there are no prizes to hand over.', $round->sequence)
            : sprintf('Round %d\'s winners are confirmed and on record. Their prizes can now be handed over.', $round->sequence));
    }

    public function withdrawRound(Request $request, GameRound $round, WinnerBook $book): RedirectResponse
    {
        $this->need($request, 'games.winners.confirm');

        $reason = $this->reason($request);
        $challenge = $round->challenge;
        $before = $this->figures($book->confirmed($challenge, $round->sequence));

        try {
            $book->withdraw($round);
        } catch (WinnerRefused $refusal) {
            return $this->back($challenge)->withErrors(['winners' => $refusal->getMessage()]);
        }

        AdminLogger::activity('games.winners.withdraw', sprintf(
            'Withdrew the confirmed winners of round %d of "%s": %s',
            $round->sequence,
            $challenge->name,
            $reason,
        ), level: AdminLogger::LEVEL_WARN);
        AdminLogger::audit($round, 'winners.withdraw', ['winners' => $before], ['reason' => $reason]);

        return $this->back($challenge)->with('status', sprintf(
            'Round %d\'s winners are withdrawn and provisional again. Its results can be corrected now; confirm it again afterwards.',
            $round->sequence,
        ));
    }

    /* ---------------------------------------------------------------------
     | Overall
     * ------------------------------------------------------------------ */

    public function confirmOverall(Request $request, GameChallenge $challenge, RoundSettler $settler, WinnerBook $book): RedirectResponse
    {
        $this->need($request, 'games.winners.confirm');

        $settler->settleDue($challenge, now());

        try {
            $winners = $book->confirmOverall($challenge, $request->user(), now());
        } catch (WinnerRefused $refusal) {
            return $this->back($challenge)->withErrors(['winners' => $refusal->getMessage()]);
        }

        AdminLogger::activity('games.winners.confirm', sprintf(
            'Confirmed the overall winners of "%s": %s.',
            $challenge->name,
            $this->names($winners),
        ));
        AdminLogger::audit($challenge, 'winners.confirm_overall', null, ['winners' => $this->figures($winners)]);

        return $this->back($challenge)->with('status', 'The overall winners are confirmed and on record, and they are in the hall of fame.');
    }

    public function withdrawOverall(Request $request, GameChallenge $challenge, WinnerBook $book): RedirectResponse
    {
        $this->need($request, 'games.winners.confirm');

        $reason = $this->reason($request);
        $before = $this->figures($book->confirmed($challenge, GameWinner::OVERALL));

        try {
            $book->withdrawOverall($challenge);
        } catch (WinnerRefused $refusal) {
            return $this->back($challenge)->withErrors(['winners' => $refusal->getMessage()]);
        }

        AdminLogger::activity('games.winners.withdraw', sprintf(
            'Withdrew the confirmed overall winners of "%s": %s',
            $challenge->name,
            $reason,
        ), level: AdminLogger::LEVEL_WARN);
        AdminLogger::audit($challenge, 'winners.withdraw_overall', ['winners' => $before], ['reason' => $reason]);

        return $this->back($challenge)->with('status', 'The overall winners are withdrawn and provisional again.');
    }

    /* ---------------------------------------------------------------------
     | Handing a prize over
     * ------------------------------------------------------------------ */

    public function claim(Request $request, GameWinner $winner, WinnerBook $book): RedirectResponse
    {
        $this->need($request, 'games.winners.claim');

        $note = $request->validate(['note' => ['nullable', 'string', 'max:255']])['note'] ?? null;
        $challenge = $winner->challenge;

        try {
            $book->claim($winner, $request->user(), $note, now());
        } catch (WinnerRefused $refusal) {
            return $this->back($challenge)->withErrors(['winners' => $refusal->getMessage()]);
        }

        AdminLogger::activity('games.winners.claim', sprintf(
            'Handed over the %s prize "%s" of "%s" to %s (player %d)%s.',
            mb_strtolower($winner->standingLabel()) . ' ' . self::ordinal($winner->place),
            $winner->prize_label !== '' ? $winner->prize_label : 'no label',
            $challenge->name,
            $winner->display_name,
            $winner->game_player_id,
            $winner->claim_note ? ': ' . $winner->claim_note : '',
        ));
        AdminLogger::audit($winner, 'winner.claim', ['claimed_at' => null], [
            'claimed_at' => $winner->claimed_at?->toDateTimeString(),
            'claimed_by' => $winner->claimed_by,
            'claim_note' => $winner->claim_note,
        ]);

        return $this->back($challenge)->with('status', sprintf('Marked as handed over to %s.', $winner->display_name));
    }

    /* ---------------------------------------------------------------------
     | Small things
     * ------------------------------------------------------------------ */

    /**
     * The earlier round that has to be confirmed before this one can be, when
     * the challenge gives one round prize each; null when none has to be.
     *
     * @param  Collection<int, GameRound>  $rounds
     */
    private function waitingFor(GameChallenge $challenge, Collection $rounds, GameRound $round): ?int
    {
        if (! $challenge->one_round_prize_per_player) {
            return null;
        }

        return $rounds->first(fn (GameRound $each) => $each->sequence < $round->sequence && ! $each->winnersConfirmed())?->sequence;
    }

    private function reason(Request $request): string
    {
        return trim($request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ], [
            'reason.required' => 'Say why. Whoever asks about these winners later will need to know.',
        ])['reason']);
    }

    private function back(GameChallenge $challenge): RedirectResponse
    {
        return redirect()->route('admin.games.winners.index', ['challenge' => $challenge->id]);
    }

    /** @param  Collection<int, GameWinner>  $winners */
    private function names(Collection $winners): string
    {
        return $winners->isEmpty()
            ? 'nobody had a result'
            : $winners->map(fn (GameWinner $winner) => sprintf('%s %s (player %d)', self::ordinal($winner->place), $winner->display_name, $winner->game_player_id))->implode(', ');
    }

    /**
     * @param  Collection<int, GameWinner>  $winners
     * @return array<int, array<string, mixed>>
     */
    private function figures(Collection $winners): array
    {
        return $winners->map(fn (GameWinner $winner) => [
            'place' => $winner->place,
            'player' => $winner->game_player_id,
            'name' => $winner->display_name,
            'prize' => $winner->prize_label,
            'figures' => $winner->figures,
        ])->values()->all();
    }

    private static function ordinal(int $place): string
    {
        $suffix = in_array($place % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$place % 10] ?? 'th');

        return $place . $suffix;
    }
}
