<?php

namespace App\Http\Controllers\Admin\Game;

use App\Games\GameRegistry;
use App\Games\TakesUploads;
use App\Games\WantsRunTime;
use App\Http\Controllers\Admin\Game\Concerns\ChecksGamePermission;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Game;
use App\Models\GameAttempt;
use App\Models\GameAttemptTrace;
use App\Models\GameChallenge;
use App\Models\GameRoundResult;
use App\Models\GameWinner;
use App\Services\AdminLogger;
use App\Support\Games\AttemptLedger;
use App\Support\Games\ChallengeNotReady;
use App\Support\Games\ChallengeOpener;
use App\Support\Games\ChallengeReadiness;
use App\Support\Games\GameSettings;
use App\Support\Games\RoundClock;
use App\Support\Games\RoundSettler;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Challenges: a game, or several, opened to players for a window of time and cut
 * into rounds.
 *
 * Any number can be open at once. Nothing here is shared between two of them:
 * every query is scoped to one challenge, and a round, a setup or a result always
 * belongs to exactly one.
 *
 * The decisions are not made here. Which round is current is RoundClock's, what
 * prevents opening is ChallengeReadiness's, and every change of state goes
 * through ChallengeOpener. This class reads a form, asks them, and says what
 * happened.
 */
class ChallengeController extends Controller
{
    use ChecksGamePermission;

    private const PER_PAGE = 20;

    private const WHEN = 'Y-m-d\TH:i';

    /** @var array<string, array<string, string>> */
    private const TAB_INTRO = [
        'open' => [
            'label' => 'Open',
            'icon' => 'bolt',
            'title' => 'Open',
            'description' => 'Running, or opened and waiting for their window. A paused challenge is listed here too.',
            'accent' => 'green',
        ],
        'draft' => [
            'label' => 'Draft',
            'icon' => 'pencil',
            'title' => 'Draft',
            'description' => 'Being set up. Nothing is public and everything can still be changed.',
            'accent' => 'amber',
        ],
        'closed' => [
            'label' => 'Closed',
            'icon' => 'trophy',
            'title' => 'Closed',
            'description' => 'Finished. The results are final and are what the prizes are given on.',
            'accent' => 'purple',
        ],
    ];

    /**
     * What may not change once a run has been recorded, and the reason given.
     *
     * @var array<string, string>
     */
    private const LOCKED = [
        'starts_at' => 'Runs have been recorded, so the start cannot move: every round is counted from it, and the runs would land in different rounds.',
        'ends_at' => 'Runs have been recorded, so the end is moved with Extend on the challenge page, a whole round at a time.',
        'round_minutes' => 'Runs have been recorded, so the round length cannot change: the rounds already played would no longer be the rounds on record.',
        'attempts_per_round' => 'Runs have been recorded, so the attempts per round cannot change: some players have used theirs under the old number.',
        'entry_cutoff_seconds' => 'Runs have been recorded, so the entry cut-off cannot change: the time limit of every run was set from it.',
        'games' => 'Runs have been recorded, so the games and their options cannot change: what each round plays was fixed when the challenge opened.',
        'points_table' => 'Runs have been recorded, so the points table cannot change: rounds already played would be worth something different.',
    ];

    /* ---------------------------------------------------------------------
     | List
     * ------------------------------------------------------------------ */

    public function index(Request $request, RoundSettler $settler)
    {
        $this->need($request, 'games.challenges.view');

        $tab = array_key_exists((string) $request->query('tab'), self::TAB_INTRO) ? (string) $request->query('tab') : 'open';
        $search = trim((string) $request->query('q', ''));

        // Before anything is counted: a challenge whose last round has just been
        // settled belongs under Closed, and this is what moves it there.
        $now = now();
        GameChallenge::query()->running()->get()->each(fn (GameChallenge $running) => $settler->settleDue($running, $now));

        $counts = GameChallenge::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $inTab = fn (string $name) => match ($name) {
            'open' => (int) ($counts[GameChallenge::STATUS_OPEN] ?? 0) + (int) ($counts[GameChallenge::STATUS_PAUSED] ?? 0),
            default => (int) ($counts[$name] ?? 0),
        };

        $challenges = GameChallenge::query()
            ->with(['event:id,title', 'games:id,name', 'creator:id,name'])
            ->when($tab === 'open', fn ($query) => $query->running(), fn ($query) => $query->where('status', $tab))
            ->when($search !== '', fn ($query) => $query->where('name', 'like', "%{$search}%"))
            ->orderByDesc('starts_at')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('admin.game.challenges.index', [
            'tabs' => collect(self::TAB_INTRO)
                ->map(fn (array $intro, string $name) => ['label' => $intro['label'], 'icon' => $intro['icon'], 'count' => $inTab($name)])
                ->all(),
            'activeTab' => $tab,
            'intro' => self::TAB_INTRO[$tab],
            'challenges' => $challenges,
            'moments' => $challenges->getCollection()
                ->filter(fn (GameChallenge $challenge) => $challenge->isRunning())
                ->mapWithKeys(fn (GameChallenge $challenge) => [$challenge->id => RoundClock::at($challenge, $now)]),
            'search' => $search,
            'runningTotal' => $inTab('open'),
            'canCreate' => $request->user()->hasPermission('games.challenges.create'),
            'enabled' => GameSettings::enabled(),
            'canSeeSettings' => $request->user()->hasPermission('games.settings.view'),
        ]);
    }

    /* ---------------------------------------------------------------------
     | One challenge
     * ------------------------------------------------------------------ */

    public function show(Request $request, GameChallenge $challenge, RoundSettler $settler)
    {
        $this->need($request, 'games.challenges.view');

        $now = now();

        // Not quietly, here: if a round cannot be settled, staff are the ones
        // who need to see why.
        $settler->settleDue($challenge, $now);

        $challenge->load(['event:id,title', 'creator:id,name', 'games']);

        $hasWindow = $challenge->starts_at !== null && $challenge->ends_at !== null && $challenge->roundCount() > 0;
        $rounds = $challenge->rounds()->with('setups.game:id,name')->get();
        $user = $request->user();

        return view('admin.game.challenges.show', [
            'challenge' => $challenge,
            'checklist' => $challenge->isDraft() ? ChallengeReadiness::check($challenge, $now) : [],
            'ready' => $challenge->isDraft() && ChallengeReadiness::ready($challenge, $now),
            'moment' => $hasWindow && ! $challenge->isClosed() ? RoundClock::at($challenge, $now) : null,
            'rounds' => $rounds,

            // A draft has no rounds yet. Its timetable is shown as it WILL be, so
            // the person setting it up can read the day before opening it.
            'preview' => $rounds->isEmpty() && $challenge->isDraft() && $hasWindow ? RoundClock::timetable($challenge) : [],

            'players' => app(AttemptLedger::class)->playersByRound($challenge),
            'hasAttempts' => $challenge->hasAttempts(),
            'now' => $now,
            'enabled' => GameSettings::enabled(),
            'canSeeSettings' => $user->hasPermission('games.settings.view'),
            'canUpdate' => $user->hasPermission('games.challenges.update') && ! $challenge->isClosed(),
            'canRun' => $user->hasPermission('games.challenges.run'),
            'canSeeBoard' => $user->hasPermission('games.leaderboard.view') && ! $challenge->isDraft(),
            'canDelete' => $user->hasPermission('games.challenges.delete'),

            // What deleting it would take with it, said before it is asked for.
            'goesWith' => $challenge->isDraft() ? [] : $this->goesWith($challenge),
        ]);
    }

    /* ---------------------------------------------------------------------
     | Create and edit
     * ------------------------------------------------------------------ */

    public function create(Request $request)
    {
        $this->need($request, 'games.challenges.create');

        $defaults = GameSettings::challengeDefaults();

        // The next whole hour on the office clock, and four hours of it.
        $start = CarbonImmutable::now(LocalTime::zone())->addHour()->startOfHour()->utc();

        return view('admin.game.challenges.form', $this->formData(new GameChallenge([
            'status' => GameChallenge::STATUS_DRAFT,
            'event_id' => $request->query('event'),
            'starts_at' => $start,
            'ends_at' => $start->addMinutes($defaults['round_minutes'] * 4),
            'prize_mode' => GameChallenge::PRIZE_BOTH,
            // A code by default: without one, anybody with the address can play
            // from home against the people standing at the booth.
            'join_code' => strtoupper(Str::random(6)),
        ] + $defaults), 'create'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->need($request, 'games.challenges.create');

        $challenge = new GameChallenge(['status' => GameChallenge::STATUS_DRAFT]);
        [$attributes, $games] = $this->validated($request, $challenge);

        DB::transaction(function () use ($challenge, $attributes, $games, $request) {
            $challenge->fill($attributes + [
                // The defaults as they stand today, kept with the challenge. A
                // default changed next month does not reach back into this one.
                'settings' => GameSettings::all(),
                'created_by' => $request->user()->id,
            ])->save();

            $challenge->games()->sync($games);
        });

        AdminLogger::activity('games.challenges.create', sprintf('Created the challenge "%s".', $challenge->name));
        AdminLogger::audit($challenge, 'challenge.created', null, $this->snapshot($challenge));

        return redirect()
            ->route('admin.games.challenges.show', $challenge)
            ->with('status', 'The challenge is saved as a draft. The checklist below says what is left before it can be opened.')
            ->with('warning', $this->cutoffNotice());
    }

    public function edit(Request $request, GameChallenge $challenge)
    {
        $this->need($request, 'games.challenges.update');

        if ($challenge->isClosed()) {
            return redirect()
                ->route('admin.games.challenges.show', $challenge)
                ->withErrors(['challenge' => 'A closed challenge cannot be edited. Its results are what the prizes were given on.']);
        }

        return view('admin.game.challenges.form', $this->formData($challenge->load('games'), 'edit'));
    }

    public function update(Request $request, GameChallenge $challenge): RedirectResponse
    {
        $this->need($request, 'games.challenges.update');

        if ($challenge->isClosed()) {
            throw ValidationException::withMessages(['challenge' => 'A closed challenge cannot be edited. Its results are what the prizes were given on.']);
        }

        $challenge->load('games');

        $before = $this->snapshot($challenge);
        $timetableBefore = $this->timetableKey($challenge, $this->attached($challenge));

        [$attributes, $games] = $this->validated($request, $challenge);

        DB::transaction(function () use ($challenge, $attributes, $games, $timetableBefore) {
            $challenge->update($attributes);
            $challenge->games()->sync($games);
            $challenge->load('games');

            // Already open, nobody has played, and something the rounds were
            // built from has changed: build them again.
            if ($challenge->isRunning() && $this->timetableKey($challenge, $this->attached($challenge)) !== $timetableBefore) {
                ChallengeOpener::rebuild($challenge);
            }
        });

        AdminLogger::activity('games.challenges.update', sprintf('Edited the challenge "%s".', $challenge->name));
        AdminLogger::audit($challenge, 'challenge.updated', $before, $this->snapshot($challenge));

        return redirect()
            ->route('admin.games.challenges.show', $challenge)
            ->with('status', 'The challenge is saved.')
            ->with('warning', $this->cutoffNotice());
    }

    /**
     * Delete a challenge and everything recorded on it.
     *
     * A draft goes at a click: it has never been opened and nothing is lost but
     * the setup. Anything that has been opened goes too, with every run, result
     * and winner on it, because a challenge set up wrongly and played by staff
     * to try it is a mistake and not a record. That is asked for by typing the
     * challenge's address, and what went is written to the audit log, since
     * nothing of it can be brought back.
     *
     * The players themselves stay. They signed in to the site, not to this
     * challenge, and may be on others.
     */
    public function destroy(Request $request, GameChallenge $challenge): RedirectResponse
    {
        $this->need($request, 'games.challenges.delete');

        $draft = $challenge->isDraft();

        if (! $draft && strtolower(trim((string) $request->input('confirm_delete'))) !== strtolower($challenge->slug)) {
            return back()->withErrors(['confirm_delete' => sprintf('To delete it, type the challenge\'s address exactly: %s', $challenge->slug)]);
        }

        $before = $this->snapshot($challenge);
        $lost = $draft ? [] : $this->goesWith($challenge);
        $name = $challenge->name;
        $slug = $challenge->slug;

        DB::transaction(function () use ($challenge) {
            $id = $challenge->getKey();

            // In the order the foreign keys allow: what points at a run before
            // the run, runs before the rounds they were made in.
            GameWinner::where('game_challenge_id', $id)->delete();
            GameRoundResult::where('game_challenge_id', $id)->delete();
            GameAttemptTrace::whereIn('game_attempt_id', GameAttempt::where('game_challenge_id', $id)->select('id'))->delete();
            GameAttempt::where('game_challenge_id', $id)->delete();

            $challenge->enrolments()->delete();
            $challenge->rounds()->each(fn ($round) => $round->setups()->delete());
            $challenge->rounds()->delete();
            $challenge->games()->detach();
            $challenge->delete();
        });

        // The public board answers from a short cache, by address.
        Cache::forget('games.board.' . $slug);

        if ($draft) {
            AdminLogger::activity('games.challenges.delete', sprintf('Deleted the draft challenge "%s".', $name), level: AdminLogger::LEVEL_WARN);
            AdminLogger::audit($challenge, 'challenge.deleted', $before, null);

            return redirect()
                ->route('admin.games.challenges.index', ['tab' => 'draft'])
                ->with('status', sprintf('The draft "%s" is deleted.', $name));
        }

        $summary = self::summary($lost);

        AdminLogger::activity(
            'games.challenges.delete',
            sprintf('Deleted the challenge "%s" and everything recorded on it: %s.', $name, $summary),
            level: AdminLogger::LEVEL_WARN,
        );
        AdminLogger::audit($challenge, 'challenge.deleted', $before + ['deleted_with' => $lost], null);

        return redirect()
            ->route('admin.games.challenges.index')
            ->with('status', sprintf('"%s" is deleted, with %s.', $name, $summary));
    }

    /**
     * What is recorded on a challenge and would be deleted with it.
     *
     * @return array{players: int, runs: int, results: int, winners: int}
     */
    private function goesWith(GameChallenge $challenge): array
    {
        $id = $challenge->getKey();

        return [
            'players' => $challenge->enrolments()->count(),
            'runs' => GameAttempt::where('game_challenge_id', $id)->count(),
            'results' => GameRoundResult::where('game_challenge_id', $id)->count(),
            'winners' => GameWinner::where('game_challenge_id', $id)->count(),
        ];
    }

    /** "3 players, 12 runs, 9 results and 1 winner". */
    private static function summary(array $lost): string
    {
        $parts = [];

        foreach (['players' => 'player', 'runs' => 'run', 'results' => 'result', 'winners' => 'winner'] as $key => $one) {
            $n = (int) ($lost[$key] ?? 0);
            $parts[] = $n . ' ' . ($n === 1 ? $one : $one . 's');
        }

        return implode(', ', array_slice($parts, 0, -1)) . ' and ' . end($parts);
    }

    /* ---------------------------------------------------------------------
     | Running it
     * ------------------------------------------------------------------ */

    public function open(Request $request, GameChallenge $challenge): RedirectResponse
    {
        return $this->run($request, $challenge, 'open', 'Opened', function () use ($challenge) {
            ChallengeOpener::open($challenge, now());

            $rounds = $challenge->rounds()->count();

            return sprintf('The challenge is open, with %d %s on the timetable.', $rounds, Str::plural('round', $rounds));
        });
    }

    public function pause(Request $request, GameChallenge $challenge): RedirectResponse
    {
        return $this->run($request, $challenge, 'pause', 'Paused', function () use ($challenge) {
            ChallengeOpener::pause($challenge);

            return 'The challenge is paused. No new run can start; runs already under way may finish. The round clock is still running.';
        });
    }

    public function resume(Request $request, GameChallenge $challenge): RedirectResponse
    {
        return $this->run($request, $challenge, 'resume', 'Resumed', function () use ($challenge) {
            ChallengeOpener::resume($challenge);

            return 'The challenge is open again.';
        });
    }

    public function extend(Request $request, GameChallenge $challenge): RedirectResponse
    {
        // Before the form is read: somebody who may not do this is told so, not
        // told what was wrong with the number they typed.
        $this->need($request, 'games.challenges.run');

        $rounds =(int) $request->validate(['rounds' => ['required', 'integer', 'between:1,48']])['rounds'];

        return $this->run($request, $challenge, 'extend', sprintf('Extended by %d %s', $rounds, Str::plural('round', $rounds)), function () use ($challenge, $rounds) {
            ChallengeOpener::extend($challenge, $rounds);

            return sprintf(
                '%d %s added. The challenge now ends on %s.',
                $rounds,
                Str::plural('round', $rounds),
                LocalTime::format($challenge->ends_at),
            );
        });
    }

    public function close(Request $request, GameChallenge $challenge): RedirectResponse
    {
        $this->need($request, 'games.challenges.run');

        // Typed, not clicked. Closing cannot be undone and ends the round people
        // are playing in at this moment.
        if (strtolower(trim((string) $request->input('confirm'))) !== strtolower($challenge->slug)) {
            return back()->withErrors(['confirm' => sprintf('To close it, type the challenge\'s address exactly: %s', $challenge->slug)]);
        }

        return $this->run($request, $challenge, 'close', 'Closed', function () use ($challenge) {
            ChallengeOpener::close($challenge, now());

            $settled = $challenge->rounds()->whereNotNull('settled_at')->count();

            return $settled > 0
                ? sprintf('The challenge is closed and its %s settled. It cannot be opened again.', $settled === 1 ? 'round is' : $settled . ' rounds are')
                : 'The challenge is closed. It cannot be opened again.';
        }, AdminLogger::LEVEL_WARN);
    }

    /**
     * One change of state: permission, the change, the two log lines, the answer.
     *
     * @param  callable(): string  $change  does it, and returns what to tell the person
     */
    private function run(Request $request, GameChallenge $challenge, string $action, string $verb, callable $change, string $level = 'info'): RedirectResponse
    {
        $this->need($request, 'games.challenges.run');

        $before = $this->snapshot($challenge);

        try {
            $message = $change();
        } catch (ChallengeNotReady $refusal) {
            return back()->withErrors(['challenge' => $refusal->getMessage()]);
        }

        AdminLogger::activity('games.challenges.' . $action, sprintf('%s the challenge "%s".', $verb, $challenge->name), level: $level);
        AdminLogger::audit($challenge, 'challenge.' . $action, $before, $this->snapshot($challenge->refresh()));

        return redirect()->route('admin.games.challenges.show', $challenge)->with('status', $message);
    }

    /* ---------------------------------------------------------------------
     | The form
     * ------------------------------------------------------------------ */

    /** @return array<string, mixed> */
    private function formData(GameChallenge $challenge, string $mode): array
    {
        $attached = $challenge->exists ? $challenge->games->keyBy('id') : collect();

        // Games that can be chosen: switched on and installed, plus any already
        // on this challenge, so one switched off since does not vanish from it.
        $games = Game::query()->ordered()->get()
            ->filter(fn (Game $game) => $attached->has($game->id) || ($game->is_active && GameRegistry::has($game->slug)))
            ->values();

        return [
            'challenge' => $challenge,
            'mode' => $mode,
            'games' => $games,
            'fields' => $games->mapWithKeys(fn (Game $game) => [
                $game->id => GameRegistry::has($game->slug) ? GameRegistry::for($game)->optionFields() : [],
            ]),
            'picked' => $attached->map(fn (Game $game) => $game->pivot->options ?? [])->all(),
            'events' => Event::query()->orderByDesc('starts_at')->limit(200)->pluck('title', 'id'),
            'prizeModes' => GameChallenge::PRIZE_MODES,
            'zone' => LocalTime::zone(),
            'startsAt' => LocalTime::format($challenge->starts_at, self::WHEN, ''),
            'endsAt' => LocalTime::format($challenge->ends_at, self::WHEN, ''),
            'pointsTable' => implode(', ', $challenge->points_table ?? []),
            'roundPrizes' => implode("\n", $challenge->prize_labels['round'] ?? []),
            'overallPrizes' => implode("\n", $challenge->prize_labels['overall'] ?? []),

            // Fixed once anybody has played; shown as text, with the reason.
            'locked' => $challenge->exists && $challenge->hasAttempts(),
            // The public address is fixed from the moment it has been given out.
            'slugFixed' => $challenge->exists && ! $challenge->isDraft(),
            'reserved' => GameChallenge::RESERVED_SLUGS,
        ];
    }

    /**
     * Read and check the form.
     *
     * @return array{0: array<string, mixed>, 1: array<int, array{sort_order: int, options: array<string, mixed>}>}
     *                                                                               attributes, then games ready for sync()
     */
    private function validated(Request $request, GameChallenge $challenge): array
    {
        $locked = $challenge->exists && $challenge->hasAttempts();

        // Left blank, the address is made from the name.
        if (trim((string) $request->input('slug')) === '') {
            $request->merge(['slug' => Str::slug((string) $request->input('name'))]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'slug' => [
                'required', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::notIn(GameChallenge::RESERVED_SLUGS),
                Rule::unique('game_challenges', 'slug')->ignore($challenge->id),
            ],
            'event_id' => ['nullable', 'integer', Rule::exists('events', 'id')],
            'starts_at' => [$locked ? 'nullable' : 'required', 'date_format:' . self::WHEN],
            'ends_at' => [$locked ? 'nullable' : 'required', 'date_format:' . self::WHEN],
            'round_minutes' => [$locked ? 'nullable' : 'required', 'integer', 'between:15,240'],
            'attempts_per_round' => [$locked ? 'nullable' : 'required', 'integer', 'between:1,20'],
            'entry_cutoff_seconds' => [$locked ? 'nullable' : 'required', 'integer', 'min:60', 'max:' . self::MOST_CUTOFF],
            'prize_mode' => ['required', Rule::in(array_keys(GameChallenge::PRIZE_MODES))],
            'points_table' => [$locked ? 'nullable' : 'required', 'string', 'max:400'],
            'participation_points' => ['required', 'integer', 'between:0,100'],
            'round_prize_places' => ['required', 'integer', 'between:0,10'],
            'overall_prize_places' => ['required', 'integer', 'between:0,10'],
            'one_round_prize_per_player' => ['nullable', 'boolean'],
            'round_prizes' => ['nullable', 'string', 'max:2000'],
            'overall_prizes' => ['nullable', 'string', 'max:2000'],
            'join_code' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9]+$/'],
            'rules' => ['nullable', 'string', 'max:20000'],
            // One game per challenge. The platform can still run a challenge that
            // holds more (one saved before this rule keeps working), but the
            // form no longer makes one.
            'games' => ['nullable', 'array', 'max:1'],
            'games.*' => ['integer', Rule::exists('games', 'id')],
            'options' => ['nullable', 'array'],
            'uploads' => ['nullable', 'array'],
        ], [
            'slug.regex' => 'The address may hold small letters, digits and single hyphens only, such as rally-borneo-2026.',
            'slug.not_in' => 'That address is already a page of its own under /games. Choose another.',
            'slug.unique' => 'Another challenge already uses that address.',
            'entry_cutoff_seconds.min' => 'Entries have to close at least 60 seconds before a round ends, or a run started at the last moment cannot finish inside it.',
            'join_code.regex' => 'The join code may hold letters and digits only.',
            'games.max' => 'Choose one game. A challenge plays a single game.',
        ]);

        $errors = [];

        if (! $challenge->isDraft() && $challenge->exists && $data['slug'] !== $challenge->slug) {
            $errors['slug'] = 'The address was given out when the challenge opened, on links and on the QR code, so it can no longer change.';
        }

        $attributes = [
            'name' => $data['name'],
            'slug' => $data['slug'],
            'event_id' => $data['event_id'] ?? null,
            'prize_mode' => $data['prize_mode'],
            'participation_points' => (int) $data['participation_points'],
            'round_prize_places' => (int) $data['round_prize_places'],
            'overall_prize_places' => (int) $data['overall_prize_places'],
            'one_round_prize_per_player' => (bool) ($data['one_round_prize_per_player'] ?? false),
            'prize_labels' => [
                'round' => $this->lines($data['round_prizes'] ?? ''),
                'overall' => $this->lines($data['overall_prizes'] ?? ''),
            ],
            'join_code' => ($data['join_code'] ?? '') === '' ? null : strtoupper($data['join_code']),
            'rules' => $data['rules'] ?? null,
        ];

        $games = $this->chosenGames($request, $challenge, $errors);

        if ($locked) {
            $errors += $this->lockedChanges($request, $challenge, $games);

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            // Nothing that is locked is written, whatever was posted.
            return [$attributes, $this->attached($challenge)];
        }

        $table = GameSettings::parsePointsTable($data['points_table']);

        if ($table === null) {
            $errors['points_table'] = 'The points table is whole numbers separated by commas, first place first, never rising: 25, 18, 15, 12.';
        }

        $start = CarbonImmutable::createFromFormat(self::WHEN, $data['starts_at'], LocalTime::zone())->startOfMinute()->utc();
        $end = CarbonImmutable::createFromFormat(self::WHEN, $data['ends_at'], LocalTime::zone())->startOfMinute()->utc();
        $round = (int) $data['round_minutes'] * 60;

        // A game that needs longer runs than the cut-off allows gets them: the
        // cut-off is raised to fit, and whoever saved is told. Working it out
        // is the system's job, not theirs.
        //
        // Beyond what it needs, the game is given what lets a slow player
        // finish as well, as far as the round has room: never more than half a
        // round, so entries are open for at least the other half.
        [$needed, $forGame, $roomy] = $this->cutoffNeeded($games);
        $given = max($needed, min($roomy, self::MOST_CUTOFF, intdiv($round, 20) * 10));
        $this->cutoffRaised = null;

        if ($given > (int) $data['entry_cutoff_seconds']) {
            $this->cutoffRaised = [(int) $data['entry_cutoff_seconds'], $given, $forGame];
            $data['entry_cutoff_seconds'] = $given;
        }

        if ((int) $data['entry_cutoff_seconds'] >= $round) {
            $errors['entry_cutoff_seconds'] = $this->cutoffRaised === null
                ? 'Entries would close before the round had begun. The cut-off has to be shorter than a round.'
                : sprintf(
                    '%s as it is set up needs entries to close %d seconds before a round ends, and a round is only %d minutes. Make the rounds at least %d minutes, or make the game shorter.',
                    $forGame,
                    $needed,
                    (int) $data['round_minutes'],
                    intdiv($needed, 60) + 5,
                );
        }

        if ($end->lessThanOrEqualTo($start)) {
            $errors['ends_at'] = 'The end has to be after the start.';
        } elseif (($end->getTimestamp() - $start->getTimestamp()) % $round !== 0) {
            $errors['ends_at'] = $this->unevenWindow($start, $end, (int) $data['round_minutes']);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [$attributes + [
            'starts_at' => $start,
            'ends_at' => $end,
            'round_minutes' => (int) $data['round_minutes'],
            'attempts_per_round' => (int) $data['attempts_per_round'],
            'entry_cutoff_seconds' => (int) $data['entry_cutoff_seconds'],
            'points_table' => $table,
        ], $games];
    }

    /** The longest entry cut-off the form accepts, in seconds. */
    private const MOST_CUTOFF = 1800;

    /** [what was typed, what it was raised to, the game it was raised for], when the last save raised the cut-off. */
    private ?array $cutoffRaised = null;

    /**
     * The entry cut-off the chosen games need, in seconds, and the name of the
     * game that needs most. 0 when none of them asks for anything.
     *
     * A run is cut off 20 seconds before entries close (GameChallenge::
     * runLimitMs), so the cut-off is what the game wants plus those 20, rounded
     * up to a figure a person would have typed.
     *
     * @param  array<int, array{sort_order: int, options: array<string, mixed>}>  $games
     * Third, the cut-off that would let a slow player finish too, worked out
     * the same way from what the game calls roomy.
     *
     * @return array{0: int, 1: string, 2: int}
     */
    private function cutoffNeeded(array $games): array
    {
        $needed = 0;
        $roomy = 0;
        $name = '';
        $cutoffFor = fn (int $ms): int => (int) (ceil((intdiv($ms + 999, 1000) + 20) / 10) * 10);

        foreach (Game::query()->whereIn('id', array_keys($games))->get() as $game) {
            $definition = GameRegistry::has($game->slug) ? GameRegistry::for($game) : null;

            if (! $definition instanceof WantsRunTime) {
                continue;
            }

            $wanted = $definition->wantedRunMs($games[$game->id]['options'] ?? []);

            if ($wanted <= 0) {
                continue;
            }

            $cutoff = $cutoffFor($wanted);
            $roomy = max($roomy, $cutoffFor($definition->roomyRunMs($games[$game->id]['options'] ?? [])));

            if ($cutoff > $needed) {
                $needed = $cutoff;
                $name = $game->name;
            }
        }

        return [$needed, $name, $roomy];
    }

    /** What to tell whoever saved, when the cut-off was raised for them. */
    private function cutoffNotice(): ?string
    {
        if ($this->cutoffRaised === null) {
            return null;
        }

        [$typed, $now, $game] = $this->cutoffRaised;

        return sprintf(
            'The entry cut-off was raised from %d to %d seconds, so that a run of %s as it is set up may take up to %s. New runs stop %s before each round ends.',
            $typed,
            $now,
            $game,
            self::span($now - 20),
            self::span($now),
        );
    }

    /** 380 becomes "6 minutes 20 seconds". */
    private static function span(int $seconds): string
    {
        $minutes = intdiv($seconds, 60);
        $rest = $seconds % 60;

        return trim(
            ($minutes > 0 ? $minutes . ($minutes === 1 ? ' minute ' : ' minutes ') : '')
            . ($rest > 0 || $minutes === 0 ? $rest . ($rest === 1 ? ' second' : ' seconds') : ''),
        );
    }

    /**
     * The games ticked on the form, with each one's options checked against what
     * that game says it takes.
     *
     * @param  array<string, string>  $errors
     * @return array<int, array{sort_order: int, options: array<string, mixed>}>
     */
    private function chosenGames(Request $request, GameChallenge $challenge, array &$errors): array
    {
        $ids = collect($request->input('games', []))->map(fn ($id) => (int) $id)->unique()->values();
        $already = $challenge->exists ? $challenge->games->pluck('id') : collect();
        $posted = (array) $request->input('options', []);
        $chosen = [];

        foreach (Game::query()->whereIn('id', $ids)->ordered()->get() as $position => $game) {
            // A game switched off, or with nothing to run it, may stay on a
            // challenge that already has it but cannot be newly added to one.
            if (! $already->contains($game->id) && ! ($game->is_active && GameRegistry::has($game->slug))) {
                $errors['games'] = sprintf('%s is switched off in the Catalogue and cannot be added.', $game->name);

                continue;
            }

            $options = [];
            $definition = GameRegistry::has($game->slug) ? GameRegistry::for($game) : null;

            // Files uploaded on the form for this game go to the game first.
            // What it answers is what the form is taken to have said: a picture
            // just uploaded counts as ticked. Not once runs are recorded; the
            // games are fixed by then.
            if ($definition instanceof TakesUploads && ! ($challenge->exists && $challenge->hasAttempts())) {
                [$posted[$game->id], $problems] = $definition->receiveUploads(
                    is_array($posted[$game->id] ?? null) ? $posted[$game->id] : [],
                    (array) $request->file("uploads.{$game->id}", []),
                    $request->user(),
                );

                foreach ($problems as $key => $problem) {
                    $errors["options.{$game->id}.{$key}"] = $problem;
                }
            }

            foreach ($definition?->optionFields() ?? [] as $field) {
                // An upload has no value of its own. The game has already
                // turned the files into its other options.
                if ($field['type'] === 'upload') {
                    continue;
                }

                $given = $posted[$game->id][$field['key']] ?? null;

                if ($field['type'] === 'checkboxes') {
                    $kept = array_values(array_intersect(array_keys($field['choices']), is_array($given) ? $given : []));

                    if ($kept === []) {
                        $errors["options.{$game->id}.{$field['key']}"] = sprintf('Tick at least one under %s for %s.', $field['label'], $game->name);
                    }

                    $options[$field['key']] = $kept;
                } elseif (in_array($field['type'], ['select', 'radios'], true)) {
                    $options[$field['key']] = array_key_exists((string) $given, $field['choices']) ? (string) $given : ($field['default'] ?? null);
                } else {
                    $options[$field['key']] = Str::limit(trim((string) $given), 190, '');
                }
            }

            $chosen[$game->id] = ['sort_order' => ($position + 1) * 10, 'options' => $options];
        }

        // If the form comes back with errors, it comes back with what the games
        // made of it: the pictures uploaded a moment ago are still ticked.
        $request->merge(['options' => $posted]);

        return $chosen;
    }

    /**
     * Anything locked that the form is trying to change, each with its reason.
     *
     * A locked field is not on the form at all, so in ordinary use nothing here
     * fires. It is for the request that was built by hand, and for the form that
     * was opened before the first run and saved after it.
     *
     * @param  array<int, array{sort_order: int, options: array<string, mixed>}>  $games
     * @return array<string, string>
     */
    private function lockedChanges(Request $request, GameChallenge $challenge, array $games): array
    {
        $changed = [];

        $when = fn (string $key) => $request->filled($key)
            && LocalTime::format($challenge->{$key}, self::WHEN) !== $request->input($key);
        $number = fn (string $key) => $request->filled($key) && (int) $request->input($key) !== (int) $challenge->{$key};

        foreach (['starts_at', 'ends_at'] as $key) {
            if ($when($key)) {
                $changed[$key] = self::LOCKED[$key];
            }
        }

        foreach (['round_minutes', 'attempts_per_round', 'entry_cutoff_seconds'] as $key) {
            if ($number($key)) {
                $changed[$key] = self::LOCKED[$key];
            }
        }

        if ($request->filled('points_table') && GameSettings::parsePointsTable((string) $request->input('points_table')) !== $challenge->points_table) {
            $changed['points_table'] = self::LOCKED['points_table'];
        }

        if ($request->has('games') && $this->gamesKey($games) !== $this->gamesKey($this->attached($challenge))) {
            $changed['games'] = self::LOCKED['games'];
        }

        return $changed;
    }

    /** "13:20 is 3 rounds and a last one of 20 minutes; end at 13:00 or 14:00." */
    private function unevenWindow(CarbonImmutable $start, CarbonImmutable $end, int $minutes): string
    {
        $total = intdiv($end->getTimestamp() - $start->getTimestamp(), 60);
        $whole = intdiv($total, $minutes);
        $over = $total % $minutes;

        $at = fn (int $rounds) => LocalTime::format($start->addMinutes($rounds * $minutes), 'j M, ' . LocalTime::timeFormat());

        if ($whole === 0) {
            return sprintf(
                'The window is %d minutes, shorter than one round of %d. The earliest it can end is %s.',
                $total,
                $minutes,
                $at(1),
            );
        }

        return sprintf(
            'The window is %d %s of %d minutes and then a last round of only %d. End it at %s for %d %s, or at %s for %d.',
            $whole,
            Str::plural('round', $whole),
            $minutes,
            $over,
            $at($whole),
            $whole,
            Str::plural('round', $whole),
            $at($whole + 1),
            $whole + 1,
        );
    }

    /* ---------------------------------------------------------------------
     | Small things
     * ------------------------------------------------------------------ */

    /**
     * The games on a challenge, in the shape sync() takes.
     *
     * @return array<int, array{sort_order: int, options: array<string, mixed>}>
     */
    private function attached(GameChallenge $challenge): array
    {
        return $challenge->games
            ->mapWithKeys(fn (Game $game) => [$game->id => [
                'sort_order' => (int) $game->pivot->sort_order,
                'options' => $game->pivot->options ?? [],
            ]])
            ->all();
    }

    /** @param  array<int, array{sort_order: int, options: array<string, mixed>}>  $games */
    private function gamesKey(array $games): string
    {
        ksort($games);

        return json_encode(array_map(fn (array $game) => $game['options'], $games));
    }

    /** Everything a round is built from. If this is unchanged, so is the timetable. */
    private function timetableKey(GameChallenge $challenge, array $games): string
    {
        return implode('|', [
            $challenge->starts_at?->getTimestamp(),
            $challenge->ends_at?->getTimestamp(),
            $challenge->round_minutes,
            $challenge->entry_cutoff_seconds,
            $this->gamesKey($games),
        ]);
    }

    /** @return array<int, string>  one entry per line that has something on it */
    private function lines(string $text): array
    {
        return array_values(array_filter(
            array_map(fn (string $line) => Str::limit(trim($line), 190, ''), preg_split('/\R/', $text) ?: []),
            fn (string $line) => $line !== '',
        ));
    }

    /** @return array<string, mixed>  what the audit log keeps of a challenge */
    private function snapshot(GameChallenge $challenge): array
    {
        return [
            'name' => $challenge->name,
            'slug' => $challenge->slug,
            'status' => $challenge->status,
            'starts_at' => $challenge->starts_at?->toIso8601String(),
            'ends_at' => $challenge->ends_at?->toIso8601String(),
            'round_minutes' => $challenge->round_minutes,
            'attempts_per_round' => $challenge->attempts_per_round,
            'entry_cutoff_seconds' => $challenge->entry_cutoff_seconds,
            'prize_mode' => $challenge->prize_mode,
            'points_table' => $challenge->points_table,
        ];
    }
}
