<?php

namespace App\Http\Controllers\Admin\Game;

use App\Games\GameRegistry;
use App\Http\Controllers\Admin\Game\Concerns\ChecksGamePermission;
use App\Http\Controllers\Admin\Game\Concerns\PicksChallenge;
use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\GameAttempt;
use App\Models\GameChallenge;
use App\Models\GameRound;
use App\Models\GameRoundSetup;
use App\Services\AdminLogger;
use App\Support\Games\AttemptLedger;
use App\Support\Games\BoardRow;
use App\Support\Games\GameSettings;
use App\Support\Games\Leaderboard;
use App\Support\Games\ResultVoider;
use App\Support\Games\RoundClock;
use App\Support\Games\RoundMoment;
use App\Support\Games\RoundSettler;
use App\Support\Games\StandingRow;
use App\Support\Games\VoidRefused;
use App\Support\LocalTime;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The staff view of a challenge's boards: one round at a time, and the running
 * total across all of them.
 *
 * A CHALLENGE IS ALWAYS CHOSEN FIRST, and which one is on screen is always
 * written at the top. Two challenges can be open at the same booth on the same
 * day, and a result struck out on the wrong one is somebody's prize.
 *
 * The boards themselves are Leaderboard's. This reads a query string, asks for
 * the board it names, and takes the two decisions staff make here: striking a
 * result out, and putting one back.
 */
class LeaderboardController extends Controller
{
    use ChecksGamePermission;
    use PicksChallenge;

    /** @var array<string, array<string, string>> */
    private const TABS = [
        'round' => ['label' => 'Round', 'icon' => 'activity'],
        'cumulative' => ['label' => 'Cumulative', 'icon' => 'trophy'],
    ];

    public function index(Request $request, RoundSettler $settler, Leaderboard $boards, AttemptLedger $ledger)
    {
        $this->need($request, 'games.leaderboard.view');

        $user = $request->user();
        $choices = $this->choices();
        $challenge = $this->chosen($request);

        // Nothing asked for and only one challenge it could mean: go there, with
        // the challenge in the address so the page still says which it is.
        if ($challenge === null && ($single = $this->onlyRunning($request, $choices)) !== null) {
            return redirect()->route('admin.games.leaderboard.index', ['challenge' => $single->id]);
        }

        $shared = [
            'choices' => $choices,
            'challenge' => $challenge,
            'tabs' => self::TABS,
            'enabled' => GameSettings::enabled(),
            'canSeeSettings' => $user->hasPermission('games.settings.view'),
            'canSeeChallenge' => $user->hasPermission('games.challenges.view'),
        ];

        if ($challenge === null) {
            return view('admin.game.leaderboard', $shared + [
                'activeTab' => null,
                'unknown' => $request->filled('challenge'),
            ]);
        }

        $now = now();

        // Not quietly: if a round cannot be ranked, this is the screen that has
        // to say so.
        $settler->settleDue($challenge, $now);

        $challenge->load('games');

        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? (string) $request->query('tab') : 'round';
        $rounds = $challenge->rounds()->get();
        $moment = $challenge->isRunning() && $rounds->isNotEmpty() ? RoundClock::at($challenge, $now) : null;

        $shared += [
            'activeTab' => $tab,
            'unknown' => false,
            'rounds' => $rounds,
            'moment' => $moment,
            'now' => $now,
            'canExport' => $user->hasPermission('games.leaderboard.export'),
            'canSeePlayers' => $user->hasPermission('games.players.view'),
        ];

        if ($tab === 'cumulative') {
            return view('admin.game.leaderboard', $shared + [
                'standings' => $boards->cumulative($challenge),
                'settledRounds' => $rounds->filter(fn (GameRound $round) => $round->isSettled())->count(),
                'games' => $challenge->games,
            ]);
        }

        $round = $this->roundFor($request, $rounds, $moment, $now);
        $game = $this->gameFor($request, $challenge);
        $board = $round !== null && $game !== null ? $boards->round($round, $game) : null;
        $only = $request->query('only') === 'flagged' ? 'flagged' : '';

        return view('admin.game.leaderboard', $shared + [
            'round' => $round,
            'game' => $game,
            'games' => $challenge->games,
            'board' => $board,
            'only' => $only,
            'rows' => $board === null ? collect() : $board->rows
                ->when($only === 'flagged', fn (Collection $rows) => $rows->filter(fn (BoardRow $row) => $row->isFlagged()))
                ->values(),
            'runs' => $board === null ? [] : $ledger->runsByPlayer($round, $game),
            'voided' => $board === null ? collect() : GameAttempt::query()
                ->where('game_round_id', $round->getKey())
                ->where('game_id', $game->getKey())
                ->whereNotNull('voided_at')
                ->with(['player', 'voider:id,name'])
                ->orderByDesc('voided_at')
                ->get(),
            'format' => $game === null ? null : $this->formatter($game),
            'canVoid' => $user->hasPermission('games.results.void'),
        ]);
    }

    /* ---------------------------------------------------------------------
     | Export
     * ------------------------------------------------------------------ */

    /**
     * The board on screen, as a file.
     *
     * No e-mail address is in it. The addresses are the Players export, which
     * has a permission of its own; a board is places and results.
     */
    public function export(Request $request, RoundSettler $settler, Leaderboard $boards, AttemptLedger $ledger): StreamedResponse|RedirectResponse
    {
        $this->need($request, 'games.leaderboard.export');

        $challenge = $this->chosen($request);

        if ($challenge === null) {
            return redirect()->route('admin.games.leaderboard.index')
                ->withErrors(['challenge' => 'Choose a challenge before exporting its board.']);
        }

        $now = now();
        $settler->settleDue($challenge, $now);
        $challenge->load('games');

        if ($request->query('tab') === 'cumulative') {
            $standings = $boards->cumulative($challenge);

            AdminLogger::activity('games.leaderboard.export', sprintf('Exported the cumulative board of "%s" (%d players).', $challenge->name, $standings->count()));

            return $this->csv(
                sprintf('%s-cumulative-%s.csv', $challenge->slug, LocalTime::format($now, 'Y-m-d')),
                ['Place', 'Player', 'Player ID', 'Points', 'Rounds Won', 'Rounds Played', 'Best Place', 'Reached At'],
                $standings->map(fn (StandingRow $row) => [
                    $row->rank,
                    $this->csvSafe($row->player->label()),
                    $row->player->id,
                    $row->points,
                    $row->roundsWon,
                    $row->roundsPlayed,
                    $row->bestRank,
                    LocalTime::format($row->reachedAt, 'Y-m-d H:i:s'),
                ]),
            );
        }

        $rounds = $challenge->rounds()->get();
        $moment = $challenge->isRunning() && $rounds->isNotEmpty() ? RoundClock::at($challenge, $now) : null;
        $round = $this->roundFor($request, $rounds, $moment, $now);
        $game = $this->gameFor($request, $challenge);

        if ($round === null || $game === null) {
            return redirect()->route('admin.games.leaderboard.index', ['challenge' => $challenge->id])
                ->withErrors(['challenge' => 'This challenge has no round to export.']);
        }

        $board = $boards->round($round, $game);
        $runs = $ledger->runsByPlayer($round, $game);
        $format = $this->formatter($game);

        AdminLogger::activity('games.leaderboard.export', sprintf(
            'Exported the board of round %d of "%s" (%d players%s).',
            $round->sequence,
            $challenge->name,
            $board->rows->count(),
            $board->live ? ', still being played' : '',
        ));

        return $this->csv(
            sprintf('%s-round-%d-%s.csv', $challenge->slug, $round->sequence, LocalTime::format($now, 'Y-m-d')),
            ['Place', 'Player', 'Player ID', 'Result', 'Result (Raw)', 'Points', 'Verdict', 'Runs Started', 'Achieved At', 'Board'],
            $board->rows->map(fn (BoardRow $row) => [
                $row->rank,
                $this->csvSafe($row->player->label()),
                $row->player->id,
                $format($row->value),
                $row->value,
                $row->points ?? '',
                $row->attempt->verdict,
                $runs[$row->player->id] ?? 0,
                LocalTime::format($row->achievedAt, 'Y-m-d H:i:s'),
                $board->live ? 'live' : 'settled',
            ]),
        );
    }

    /* ---------------------------------------------------------------------
     | Striking a result out, and putting one back
     * ------------------------------------------------------------------ */

    public function void(Request $request, GameAttempt $attempt, ResultVoider $voider): RedirectResponse
    {
        $this->need($request, 'games.results.void');

        $reason = $this->reason($request, 'Say why. Whoever asks about this result next week will need to know.');
        $before = $this->snapshot($attempt);
        $attempt->load(['player', 'round', 'challenge', 'game']);

        try {
            $resettled = $voider->void($attempt, $request->user(), $reason, now());
        } catch (VoidRefused $refusal) {
            return $this->backToBoard($attempt)->withErrors(['result' => $refusal->getMessage()]);
        }

        AdminLogger::activity('games.results.void', sprintf(
            'Voided the result %s of %s in round %d of "%s": %s',
            $this->formatter($attempt->game)((int) $attempt->result_value),
            $this->named($attempt),
            $attempt->round->sequence,
            $attempt->challenge->name,
            $reason,
        ), level: AdminLogger::LEVEL_WARN);
        AdminLogger::audit($attempt, 'result.void', $before, $this->snapshot($attempt));

        return $this->backToBoard($attempt)->with('status', $resettled
            ? 'The result is voided, and the round has been worked out again without it.'
            : 'The result is voided. It is off the board, and the run still counts as used.');
    }

    public function restore(Request $request, GameAttempt $attempt, ResultVoider $voider): RedirectResponse
    {
        $this->need($request, 'games.results.void');

        $reason = $this->reason($request, 'Say why it is being put back.');
        $before = $this->snapshot($attempt);
        $attempt->load(['player', 'round', 'challenge', 'game']);

        try {
            $resettled = $voider->restore($attempt);
        } catch (VoidRefused $refusal) {
            return $this->backToBoard($attempt)->withErrors(['result' => $refusal->getMessage()]);
        }

        AdminLogger::activity('games.results.restore', sprintf(
            'Restored the voided result %s of %s in round %d of "%s": %s',
            $attempt->result_value === null ? '(none)' : $this->formatter($attempt->game)((int) $attempt->result_value),
            $this->named($attempt),
            $attempt->round->sequence,
            $attempt->challenge->name,
            $reason,
        ), level: AdminLogger::LEVEL_WARN);
        AdminLogger::audit($attempt, 'result.restore', $before, $this->snapshot($attempt) + ['restore_reason' => $reason]);

        return $this->backToBoard($attempt)->with('status', $resettled
            ? 'The result is restored, and the round has been worked out again with it.'
            : 'The result is restored.');
    }

    /* ---------------------------------------------------------------------
     | Watching a run again
     * ------------------------------------------------------------------ */

    /**
     * The game's own client, in its replay mode, with the recording of one run.
     *
     * The car is moved along the recorded positions; nothing is driven or
     * worked out again, so what is seen is what the server checked. What a
     * recording holds is the game's business: this only hands it over with the
     * round's stage.
     */
    public function replay(Request $request, GameAttempt $attempt)
    {
        $this->need($request, 'games.leaderboard.view');

        $attempt->load(['trace', 'game', 'round', 'challenge', 'player']);

        $setup = $attempt->round === null ? null : GameRoundSetup::query()
            ->where('game_round_id', $attempt->game_round_id)
            ->where('game_id', $attempt->game_id)
            ->first();

        $refusal = match (true) {
            $attempt->trace === null || ! is_array($attempt->trace->trace) => 'That run has no recording. Only a run that reached the finish and sent its result has one.',
            ! GameRegistry::has($attempt->game->slug) => 'That game is no longer installed, so its runs cannot be played back.',
            $setup === null => 'The round that run was in has no stage on record, so it cannot be played back.',
            default => null,
        };

        if ($refusal !== null) {
            return $this->backToBoard($attempt)->withErrors(['replay' => $refusal]);
        }

        $definition = GameRegistry::for($attempt->game);
        $format = $this->formatter($attempt->game);

        return response()
            ->view('admin.game.replay', [
                'attempt' => $attempt,
                'entry' => $definition->clientEntry(),
                'config' => [
                    'mode' => 'replay',
                    'game' => $definition->clientPayload($setup->toRoundSetup()),
                    'replay' => [
                        'trace' => $attempt->trace->trace,
                        'player' => $attempt->player?->label() ?? 'A removed player',
                        'result' => $attempt->result_value === null ? null : $format((int) $attempt->result_value),
                        'run' => $attempt->sequence,
                        'round' => $attempt->round->sequence,
                        'challenge' => $attempt->challenge->name,
                        'verdict' => $attempt->isVoided() ? 'voided' : $attempt->verdict,
                    ],
                    'urls' => ['exit' => $this->backToBoard($attempt)->getTargetUrl()],
                ],
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    /* ---------------------------------------------------------------------
     | Which board
     * ------------------------------------------------------------------ */

    /**
     * The round asked for; otherwise the one being played; otherwise the last
     * one that ended; otherwise the first.
     *
     * @param  Collection<int, GameRound>  $rounds
     */
    private function roundFor(Request $request, Collection $rounds, ?RoundMoment $moment, \DateTimeInterface $now): ?GameRound
    {
        $asked = $request->query('round');

        if (is_string($asked) && ctype_digit($asked) && ($round = $rounds->firstWhere('sequence', (int) $asked)) !== null) {
            return $round;
        }

        if ($moment?->isLive() && ($round = $rounds->firstWhere('sequence', $moment->sequence)) !== null) {
            return $round;
        }

        return $rounds->filter(fn (GameRound $round) => $round->ends_at->getTimestamp() <= $now->getTimestamp())->last()
            ?? $rounds->first();
    }

    private function gameFor(Request $request, GameChallenge $challenge): ?Game
    {
        $asked = $request->query('game');

        if (is_string($asked) && ctype_digit($asked) && ($game = $challenge->games->firstWhere('id', (int) $asked)) !== null) {
            return $game;
        }

        return $challenge->games->first();
    }

    /* ---------------------------------------------------------------------
     | Small things
     * ------------------------------------------------------------------ */

    /**
     * A result the way its own game writes one. A game whose class has gone
     * from config/games.php still has its number shown.
     *
     * @return Closure(int): string
     */
    private function formatter(Game $game): Closure
    {
        if (! GameRegistry::has($game->slug)) {
            return static fn (int $value): string => (string) $value;
        }

        $definition = GameRegistry::for($game);

        return static fn (int $value): string => $definition->formatResult($value);
    }

    private function reason(Request $request, string $whenMissing): string
    {
        return trim($request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ], [
            'reason.required' => $whenMissing,
        ])['reason']);
    }

    private function backToBoard(GameAttempt $attempt): RedirectResponse
    {
        return redirect()->route('admin.games.leaderboard.index', [
            'challenge' => $attempt->game_challenge_id,
            'round' => $attempt->round?->sequence,
            'game' => $attempt->game_id,
        ]);
    }

    private function named(GameAttempt $attempt): string
    {
        return sprintf('%s (player %d)', $attempt->player?->label() ?? 'a removed player', $attempt->game_player_id);
    }

    /** @return array<string, mixed> */
    private function snapshot(GameAttempt $attempt): array
    {
        return [
            'status' => $attempt->status,
            'verdict' => $attempt->verdict,
            'result_value' => $attempt->result_value,
            'voided_at' => $attempt->voided_at?->toDateTimeString(),
            'voided_by' => $attempt->voided_by,
            'void_reason' => $attempt->void_reason,
        ];
    }

    /**
     * @param  array<int, string>  $head
     * @param  iterable<int, array<int, mixed>>  $lines
     */
    private function csv(string $name, array $head, iterable $lines): StreamedResponse
    {
        return response()->streamDownload(function () use ($head, $lines) {
            $handle = fopen('php://output', 'wb');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $head);

            foreach ($lines as $line) {
                fputcsv($handle, $line);
            }

            fclose($handle);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** A name a spreadsheet would run as a formula is handed over as text. */
    private function csvSafe(?string $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $value : $value;
    }
}
