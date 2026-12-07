<?php

namespace App\Http\Controllers\Admin\Game;

use App\Http\Controllers\Admin\Game\Concerns\ChecksGamePermission;
use App\Http\Controllers\Controller;
use App\Games\GameRegistry;
use App\Models\GameAttempt;
use App\Models\GameAttemptTrace;
use App\Models\GameEnrolment;
use App\Models\GameLoginCode;
use App\Models\GamePlayer;
use App\Models\GameRound;
use App\Models\GameRoundResult;
use App\Models\GameWinner;
use App\Services\AdminLogger;
use App\Services\Games\PlayerLoginCodes;
use App\Support\Games\GameSettings;
use App\Support\Games\RoundSettler;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The people who have signed in to play.
 *
 * A game player is not a tournament player and not an admin user: somebody who
 * gave an e-mail address at a booth to have a go. This is where staff look one
 * up, put right a name that should not be on a screen, keep somebody off the
 * boards, and read a sign-in code out when the e-mail is slow to arrive.
 *
 * Four permissions divide it, because the people at a booth are not all trusted
 * with the same things: seeing players, editing one, banning or removing one,
 * and taking the whole list of e-mail addresses away as a file.
 */
class PlayerController extends Controller
{
    use ChecksGamePermission;

    private const PER_PAGE = 30;

    /** How many of a player's latest runs their page lists. */
    private const RUNS_SHOWN = 40;

    private const TAB_INTRO = [
        'all' => [
            'label' => 'All',
            'icon' => 'users',
            'title' => 'Everybody Who Has Signed In',
            'description' => 'Each person is listed from the first time a code is entered correctly for their address.',
            'accent' => 'blue',
        ],
        'hidden' => [
            'label' => 'Hidden',
            'icon' => 'lock',
            'title' => 'Hidden From The Boards',
            'description' => 'They can still play and their results still count. Their name is simply not shown to the public.',
            'accent' => 'amber',
        ],
        'banned' => [
            'label' => 'Banned',
            'icon' => 'shield',
            'title' => 'Banned',
            'description' => 'They cannot sign in or start a run, and they are on no public board.',
            'accent' => 'red',
        ],
    ];

    /* ---------------------------------------------------------------------
     | The list
     * ------------------------------------------------------------------ */

    public function index(Request $request)
    {
        $this->need($request, 'games.players.view');

        $tab = array_key_exists((string) $request->query('tab'), self::TAB_INTRO) ? (string) $request->query('tab') : 'all';
        $search = trim((string) $request->query('q', ''));
        $user = $request->user();

        $inTab = fn ($query, string $name) => match ($name) {
            'hidden' => $query->where('is_hidden', true),
            'banned' => $query->whereNotNull('banned_at'),
            default => $query,
        };

        $players = $inTab(GamePlayer::query(), $tab)
            ->withCount('enrolments')
            ->when($search !== '', function ($query) use ($search) {
                // LIKE with the wildcards of the search itself made literal, so
                // somebody looking for "a_b" finds that and not "axb". The
                // escape character is named, and is not a backslash, because
                // the two databases this runs on disagree about backslashes.
                $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)) . '%';

                $query->where(fn ($inner) => $inner
                    ->whereRaw("LOWER(email) LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("LOWER(display_name) LIKE ? ESCAPE '!'", [$like]));
            })
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('admin.game.players.index', [
            'tabs' => collect(self::TAB_INTRO)
                ->map(fn (array $intro, string $name) => [
                    'label' => $intro['label'],
                    'icon' => $intro['icon'],
                    'count' => $inTab(GamePlayer::query(), $name)->count(),
                ])
                ->all(),
            'activeTab' => $tab,
            'intro' => self::TAB_INTRO[$tab],
            'players' => $players,
            'search' => $search,
            'canPass' => $user->hasPermission('games.players.pass'),
            'canExport' => $user->hasPermission('games.players.export'),
            'enabled' => GameSettings::enabled(),
            'canSeeSettings' => $user->hasPermission('games.settings.view'),
        ]);
    }

    /* ---------------------------------------------------------------------
     | One player
     * ------------------------------------------------------------------ */

    public function show(Request $request, GamePlayer $player)
    {
        $this->need($request, 'games.players.view');

        $player->load('bannedBy:id,name');
        $user = $request->user();

        return view('admin.game.players.show', [
            'player' => $player,
            'enrolments' => $player->enrolments()->with('challenge:id,name,slug,status')->orderByDesc('id')->get(),

            // Their latest runs, newest first: what was played, how it ended and
            // what was made of the result. The reasons are for staff only; the
            // player was told nothing more than "could not be verified".
            'attempts' => GameAttempt::query()
                ->where('game_player_id', $player->getKey())
                ->with(['challenge:id,name', 'round:id,sequence', 'game:id,name,slug'])
                ->orderByDesc('id')
                ->limit(self::RUNS_SHOWN)
                ->get(),
            'attemptCount' => GameAttempt::query()->where('game_player_id', $player->getKey())->count(),
            'runsShown' => self::RUNS_SHOWN,
            'now' => now(),

            // A result the way its own game writes one. A game whose class has
            // gone from config/games.php still has its number shown.
            'resultText' => static fn (GameAttempt $attempt): string => $attempt->result_value === null
                ? '—'
                : ($attempt->game !== null && GameRegistry::has($attempt->game->slug)
                    ? GameRegistry::for($attempt->game)->formatResult($attempt->result_value)
                    : (string) $attempt->result_value),

            // The last few codes for this address: whether one was sent, whether
            // it was used, and who read it out. Never the code.
            'codes' => $player->email === null ? collect() : GameLoginCode::query()
                ->where('email', $player->email)
                ->with('issuer:id,name')
                ->orderByDesc('id')
                ->limit(8)
                ->get(),

            'canUpdate' => $user->hasPermission('games.players.update') && ! $player->isAnonymised(),
            'canBan' => $user->hasPermission('games.players.ban'),

            // What deleting them would take with them, said before it is asked for.
            'goesWith' => $this->goesWith($player),
            'enabled' => GameSettings::enabled(),
            'canSeeSettings' => $user->hasPermission('games.settings.view'),
        ]);
    }

    /**
     * Rename, or hide from the boards.
     *
     * One action for both because they are one decision at the booth: a name
     * that should not be on the big screen is either changed or kept off it.
     */
    public function update(Request $request, GamePlayer $player): RedirectResponse
    {
        $this->need($request, 'games.players.update');

        if ($player->isAnonymised()) {
            return back()->withErrors(['player' => 'This player has been anonymised. There is nothing left to edit.']);
        }

        $request->merge(['display_name' => GamePlayer::normaliseName((string) $request->input('display_name'))]);

        $data = $request->validate([
            // A player who has not chosen a name yet may be left without one.
            'display_name' => [
                $player->needsName() ? 'nullable' : 'required',
                'string',
                'min:' . GamePlayer::NAME_MIN,
                'max:' . GamePlayer::NAME_MAX,
                'regex:' . GamePlayer::NAME_PATTERN,
                function (string $attribute, mixed $value, Closure $fail) use ($player) {
                    if (GamePlayer::named((string) $value)->whereKeyNot($player->getKey())->exists()) {
                        $fail('Another player already has that name.');
                    }
                },
            ],
            'is_hidden' => ['required', 'boolean'],
        ], [
            'display_name.regex' => 'Use letters and numbers, with single spaces, dots, hyphens or underscores between them.',
        ]);

        $before = $this->snapshot($player);

        $player->update([
            'display_name' => filled($data['display_name'] ?? null) ? $data['display_name'] : $player->display_name,
            'is_hidden' => (bool) $data['is_hidden'],
        ]);

        $after = $this->snapshot($player);

        if ($before !== $after) {
            AdminLogger::activity('games.players.update', sprintf('Edited the game player %s.', $this->named($player)));
            AdminLogger::audit($player, 'player.update', $before, $after);
        }

        return redirect()->route('admin.games.players.show', $player)->with('status', 'The player is saved.');
    }

    public function ban(Request $request, GamePlayer $player, RoundSettler $settler): RedirectResponse
    {
        $this->need($request, 'games.players.ban');

        if ($player->isBanned()) {
            return back()->withErrors(['player' => 'This player is already banned.']);
        }

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ], [
            'reason.required' => 'Say why. Whoever looks at this player next month will need to know.',
        ]);

        $before = $this->snapshot($player);

        $player->forceFill([
            'banned_at' => now(),
            'banned_reason' => trim($data['reason']),
            'banned_by' => $request->user()->getKey(),

            // Their remembered devices stop working now, not at the next request
            // each happens to make.
            'remember_token' => null,
        ])->save();

        // A banned player holds no place. Rounds already ranked with them in are
        // worked out again, so whoever was behind them moves up.
        $redone = $settler->resettleFor($player);

        AdminLogger::activity('games.players.ban', sprintf('Banned the game player %s: %s', $this->named($player), $player->banned_reason), level: AdminLogger::LEVEL_WARN);
        AdminLogger::audit($player, 'player.ban', $before, $this->snapshot($player));

        return redirect()->route('admin.games.players.show', $player)
            ->with('status', 'The player is banned. They are signed out, cannot start a run, and are off every board.' . $this->redone($redone));
    }

    public function unban(Request $request, GamePlayer $player, RoundSettler $settler): RedirectResponse
    {
        $this->need($request, 'games.players.ban');

        if (! $player->isBanned()) {
            return back()->withErrors(['player' => 'This player is not banned.']);
        }

        $before = $this->snapshot($player);

        $player->forceFill(['banned_at' => null, 'banned_reason' => null, 'banned_by' => null])->save();

        // Their results stand again, in the rounds already ranked as well.
        $redone = $settler->resettleFor($player);

        AdminLogger::activity('games.players.unban', sprintf('Lifted the ban on the game player %s.', $this->named($player)));
        AdminLogger::audit($player, 'player.unban', $before, $this->snapshot($player));

        return redirect()->route('admin.games.players.show', $player)
            ->with('status', 'The ban is lifted. They can sign in and play again.' . $this->redone($redone));
    }

    /**
     * Take the person out of the player, on request.
     *
     * The e-mail address and the name go, with every address this module holds
     * about them: where they joined from, where they consented from, the codes
     * issued to them. What stays is a numbered player with results, because a
     * leaderboard with a hole in it would change who came third.
     *
     * It cannot be undone, which is why it wants the word typed.
     */
    public function anonymise(Request $request, GamePlayer $player, PlayerLoginCodes $codes): RedirectResponse
    {
        $this->need($request, 'games.players.ban');

        if ($player->isAnonymised()) {
            return back()->withErrors(['player' => 'This player has already been anonymised.']);
        }

        if (strtoupper(trim((string) $request->input('confirm'))) !== 'ANONYMISE') {
            return back()->withErrors(['confirm' => 'To go ahead, type ANONYMISE in the box. This cannot be undone.']);
        }

        $email = $player->email;

        DB::transaction(function () use ($player, $codes, $email) {
            if ($email !== null) {
                $codes->forget($email);
            }

            GameEnrolment::where('game_player_id', $player->getKey())->update(['joined_ip' => null]);

            // Their runs stay: a result on a board is not theirs alone to take
            // back. What goes is where each run was started from.
            GameAttempt::where('game_player_id', $player->getKey())->update(['ip_address' => null, 'user_agent' => null]);

            $player->forceFill([
                'email' => null,
                'display_name' => null,
                'email_verified_at' => null,
                'marketing_consent' => false,
                'consent_recorded_at' => null,
                'consent_ip' => null,
                'last_ip' => null,
                'remember_token' => null,
                'anonymised_at' => now(),
            ])->save();
        });

        // The log says THAT it was done and to which numbered player. It does
        // not repeat the address that has just been removed everywhere else.
        AdminLogger::activity('games.players.anonymise', sprintf('Anonymised game player #%d.', $player->getKey()), level: AdminLogger::LEVEL_WARN);
        AdminLogger::audit($player, 'player.anonymise', ['anonymised' => false], ['anonymised' => true]);

        return redirect()->route('admin.games.players.show', $player)->with(
            'status',
            'The player is anonymised. Their results stay, under a number. If they also agreed to marketing, remove them from Campaign Contacts as well: that list is kept separately.',
        );
    }

    /**
     * Delete a player and everything recorded for them.
     *
     * For an account that should not be there: one staff made to try the games,
     * or one signed in with the wrong address. Unlike anonymising, nothing is
     * kept: their runs, results and any prize recorded for them go too, and the
     * settled rounds they were ranked in are worked out again without them, so
     * whoever was behind them moves up.
     *
     * The same permission as banning and anonymising: each decides whether a
     * person takes part at all. It cannot be undone, which is why it wants the
     * word typed.
     */
    public function destroy(Request $request, GamePlayer $player, PlayerLoginCodes $codes, RoundSettler $settler): RedirectResponse
    {
        $this->need($request, 'games.players.ban');

        if (strtoupper(trim((string) $request->input('confirm_delete'))) !== 'DELETE') {
            return back()->withErrors(['confirm_delete' => 'To go ahead, type DELETE in the box. This cannot be undone.']);
        }

        $id = $player->getKey();
        $lost = $this->goesWith($player);
        $email = $player->email;

        // Asked before their runs go, since the runs are how the rounds are found.
        $rounds = GameRound::query()
            ->whereNotNull('settled_at')
            ->whereIn('id', GameAttempt::where('game_player_id', $id)->select('game_round_id'))
            ->orderBy('id')
            ->get();

        DB::transaction(function () use ($player, $codes, $email, $id) {
            if ($email !== null) {
                $codes->forget($email);
            }

            // In the order the foreign keys allow.
            GameWinner::where('game_player_id', $id)->delete();
            GameRoundResult::where('game_player_id', $id)->delete();
            GameAttemptTrace::whereIn('game_attempt_id', GameAttempt::where('game_player_id', $id)->select('id'))->delete();
            GameAttempt::where('game_player_id', $id)->delete();
            GameEnrolment::where('game_player_id', $id)->delete();

            $player->delete();
        });

        $redone = 0;

        foreach ($rounds as $round) {
            $redone += $settler->resettle($round) ? 1 : 0;
        }

        $summary = sprintf(
            '%d %s, %d %s and %d %s',
            $lost['challenges'], $lost['challenges'] === 1 ? 'challenge' : 'challenges',
            $lost['runs'], $lost['runs'] === 1 ? 'run' : 'runs',
            $lost['winners'], $lost['winners'] === 1 ? 'prize record' : 'prize records',
        );

        // As with anonymising: the log says THAT it was done and to which
        // numbered player, and does not keep the address that was just removed.
        AdminLogger::activity('games.players.delete', sprintf('Deleted game player #%d, with %s.', $id, $summary), level: AdminLogger::LEVEL_WARN);
        AdminLogger::audit($player, 'player.delete', ['deleted' => false, 'deleted_with' => $lost], ['deleted' => true]);

        return redirect()->route('admin.games.players.index')
            ->with('status', sprintf('The player is deleted, with %s.', $summary) . $this->redone($redone));
    }

    /**
     * What is recorded for a player and would be deleted with them.
     *
     * @return array{challenges: int, runs: int, results: int, winners: int}
     */
    private function goesWith(GamePlayer $player): array
    {
        $id = $player->getKey();

        return [
            'challenges' => GameEnrolment::where('game_player_id', $id)->count(),
            'runs' => GameAttempt::where('game_player_id', $id)->count(),
            'results' => GameRoundResult::where('game_player_id', $id)->count(),
            'winners' => GameWinner::where('game_player_id', $id)->count(),
        ];
    }

    /* ---------------------------------------------------------------------
     | Booth pass
     * ------------------------------------------------------------------ */

    /**
     * Issue a sign-in code for an address the player has just said aloud.
     *
     * For the venue where e-mail takes five minutes to arrive, or does not. No
     * message is sent. The code is drawn straight into this response and is
     * never stored anywhere it could be read back: reload the page and a new
     * one is issued, the old one dead.
     */
    public function pass(Request $request, PlayerLoginCodes $codes)
    {
        $this->need($request, 'games.players.pass');

        $data = $request->validate([
            'email' => ['required', 'string', 'max:190', 'email:rfc'],
        ], [
            'email.required' => 'Type the e-mail address the player gave you.',
            'email.email' => 'That does not look like an e-mail address. Ask them to spell it.',
        ]);

        $email = GamePlayer::normaliseEmail($data['email']);
        $known = GamePlayer::where('email', $email)->first();

        if ($known?->isBanned()) {
            return back()->withInput()->withErrors(['email' => 'That address belongs to a banned player. A pass would not let them in.']);
        }

        $issued = $codes->issue($email, $request->user());

        AdminLogger::activity('games.players.pass', sprintf('Issued a booth pass for %s.', $email));
        AdminLogger::audit($issued->code, 'player.pass', null, ['email' => $email, 'expires_at' => $issued->code->expires_at->toIso8601String()]);

        return response()
            ->view('admin.game.players.pass', [
                'email' => $email,
                'digits' => $issued->digits,
                'expiresAt' => $issued->code->expires_at,
                'minutes' => GameSettings::codeTtlMinutes(),
                'known' => $known !== null,
                'enabled' => GameSettings::enabled(),
                'canSeeSettings' => $request->user()->hasPermission('games.settings.view'),
            ])
            // A code on screen is not something for a browser or a proxy to keep.
            ->header('Cache-Control', 'no-store, private');
    }

    /* ---------------------------------------------------------------------
     | Export
     * ------------------------------------------------------------------ */

    /**
     * Every player as a CSV.
     *
     * Its own permission, apart from seeing players, because this is the whole
     * list of e-mail addresses leaving the system in one file. Each row says
     * whether that person agreed to marketing, so the file cannot be mistaken
     * for a mailing list.
     */
    public function export(Request $request): StreamedResponse
    {
        $this->need($request, 'games.players.export');

        AdminLogger::activity('games.players.export', sprintf('Exported the game players list (%d players).', GamePlayer::count()), level: AdminLogger::LEVEL_WARN);

        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'wb');
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Player', 'Display Name', 'Email', 'Agreed To Marketing', 'Agreed At',
                'Challenges Joined', 'First Signed In', 'Last Seen', 'Hidden', 'Banned', 'Ban Reason', 'Anonymised',
            ]);

            GamePlayer::withCount('enrolments')->orderBy('id')->chunk(200, function ($rows) use ($handle) {
                foreach ($rows as $player) {
                    fputcsv($handle, [
                        $player->id,
                        $this->csvSafe($player->display_name),
                        $this->csvSafe($player->email),
                        $player->marketing_consent ? 'yes' : 'no',
                        $player->consent_recorded_at?->toDateTimeString() ?? '',
                        $player->enrolments_count,
                        $player->created_at?->toDateTimeString() ?? '',
                        $player->last_seen_at?->toDateTimeString() ?? '',
                        $player->is_hidden ? 'yes' : 'no',
                        $player->banned_at?->toDateTimeString() ?? '',
                        $this->csvSafe($player->banned_reason),
                        $player->anonymised_at?->toDateTimeString() ?? '',
                    ]);
                }
            });

            fclose($handle);
        }, 'game-players-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /* ---------------------------------------------------------------------
     | Internals
     * ------------------------------------------------------------------ */

    /**
     * A value a spreadsheet will show and not run.
     *
     * A display name is whatever a stranger typed, and a cell that starts with
     * one of these characters is a formula to Excel. The apostrophe makes it
     * text.
     */
    /** A sentence for the notice, when rounds already settled had to be worked out again. */
    private function redone(int $rounds): string
    {
        return match (true) {
            $rounds === 0 => '',
            $rounds === 1 => ' One settled round was worked out again.',
            default => sprintf(' %d settled rounds were worked out again.', $rounds),
        };
    }

    private function csvSafe(?string $value): string
    {
        $value = (string) $value;

        return $value !== '' && str_contains("=+-@\t\r", $value[0]) ? "'" . $value : $value;
    }

    private function named(GamePlayer $player): string
    {
        return sprintf('%s (#%d)', $player->label(), $player->getKey());
    }

    /** @return array<string, mixed> */
    private function snapshot(GamePlayer $player): array
    {
        return [
            'display_name' => $player->display_name,
            'is_hidden' => (bool) $player->is_hidden,
            'banned' => $player->isBanned(),
            'banned_reason' => $player->banned_reason,
        ];
    }
}
