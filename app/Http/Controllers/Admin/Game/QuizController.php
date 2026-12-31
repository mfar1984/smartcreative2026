<?php

namespace App\Http\Controllers\Admin\Game;

use App\Http\Controllers\Admin\Game\Concerns\ChecksGamePermission;
use App\Http\Controllers\Controller;
use App\Models\QuizPlayer;
use App\Models\QuizSession;
use App\Models\QuizSet;
use App\Services\AdminLogger;
use App\Support\Games\GameSettings;
use App\Support\Quiz\QuizDirector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Quiz sessions, from the staff side: setting one up, opening its lobby, and
 * hosting it (Start, Next, End, and removing a player).
 *
 * A session uses the challenge permissions, as chess tournaments do. Setting
 * one up needs create or update; everything the host presses needs run.
 *
 * The rules are QuizDirector's. This decides who may ask.
 */
class QuizController extends Controller
{
    use ChecksGamePermission;

    public function index(Request $request)
    {
        $this->need($request, 'games.challenges.view');

        return view('admin.game.quiz.index', [
            'sessions' => QuizSession::query()->with('set:id,name')->withCount('activePlayers')->latest('id')->paginate(20),
            'canCreate' => $request->user()->hasPermission('games.challenges.create'),
            'enabled' => GameSettings::enabled(),
            'canSeeSettings' => $request->user()->hasPermission('games.settings.view'),
        ]);
    }

    public function create(Request $request)
    {
        $this->need($request, 'games.challenges.create');

        return view('admin.game.quiz.form', $this->formData($request, new QuizSession));
    }

    public function store(Request $request, QuizDirector $director): RedirectResponse
    {
        $this->need($request, 'games.challenges.create');

        $quiz = new QuizSession(['code' => QuizSession::freshCode()]);

        $this->save($request, $quiz);

        AdminLogger::activity('games.challenges.create', sprintf('Created the quiz session "%s".', $quiz->name));

        return $this->afterSaving($request, $quiz, $director, 'The session is saved as a draft. Open the lobby when the hall is ready.');
    }

    public function show(Request $request, QuizSession $quiz, QuizDirector $director)
    {
        $this->need($request, 'games.challenges.view');

        $director->tick($quiz);

        return view('admin.game.quiz.show', [
            'quiz' => $quiz,
            'players' => $quiz->activePlayers()->latest('id')->limit(300)->get(),
            'winners' => $quiz->status === QuizSession::FINISHED ? $director->winners($quiz) : collect(),
            'canRun' => $request->user()->hasPermission('games.challenges.run'),
            'canUpdate' => $request->user()->hasPermission('games.challenges.update'),
            'canDelete' => $request->user()->hasPermission('games.challenges.delete'),
            'enabled' => GameSettings::enabled(),
            'canSeeSettings' => $request->user()->hasPermission('games.settings.view'),
        ]);
    }

    public function edit(Request $request, QuizSession $quiz)
    {
        $this->need($request, 'games.challenges.update');

        return view('admin.game.quiz.form', $this->formData($request, $quiz));
    }

    public function update(Request $request, QuizSession $quiz, QuizDirector $director): RedirectResponse
    {
        $this->need($request, 'games.challenges.update');

        if (in_array($quiz->status, [QuizSession::PLAYING, QuizSession::FINISHED], true)) {
            return redirect()->route('admin.games.quiz.show', $quiz)->withErrors(['quiz' => 'A quiz that has started can no longer be changed.']);
        }

        $this->save($request, $quiz);

        AdminLogger::activity('games.challenges.update', sprintf('Edited the quiz session "%s".', $quiz->name));

        return $this->afterSaving($request, $quiz, $director, 'The session is saved.');
    }

    public function destroy(Request $request, QuizSession $quiz): RedirectResponse
    {
        $this->need($request, 'games.challenges.delete');

        if ($quiz->status === QuizSession::PLAYING) {
            return back()->withErrors(['quiz' => 'A quiz that is being played cannot be deleted. End it first.']);
        }

        $name = $quiz->name;
        $quiz->delete();

        AdminLogger::activity('games.challenges.delete', sprintf('Deleted the quiz session "%s".', $name));

        return redirect()->route('admin.games.quiz.index')->with('status', sprintf('"%s" is deleted.', $name));
    }

    /** @return array<string, mixed> */
    private function formData(Request $request, QuizSession $quiz): array
    {
        return [
            'quiz' => $quiz,
            'sets' => QuizSet::query()->withCount('questions')->orderBy('name')->get(),
            // Once the lobby is open the session has its own copy of the questions.
            'locked' => $quiz->exists && $quiz->status !== QuizSession::DRAFT,
            'canRun' => $request->user()->hasPermission('games.challenges.run'),
        ];
    }

    private function save(Request $request, QuizSession $quiz): void
    {
        $locked = $quiz->exists && $quiz->status !== QuizSession::DRAFT;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'quiz_set_id' => [$locked ? 'nullable' : 'required', 'integer', Rule::exists('quiz_sets', 'id')],
            'join_mode' => ['required', Rule::in(array_keys(QuizSession::JOIN_MODES))],
            'max_players' => ['required', 'integer', 'between:2,500'],
            'advance' => ['required', Rule::in(array_keys(QuizSession::ADVANCES))],
            'leaderboard' => ['required', Rule::in(array_keys(QuizSession::LEADERBOARDS))],
            'prize_places' => ['required', 'integer', 'between:1,10'],
        ], [], ['quiz_set_id' => 'questions', 'name' => 'session name', 'prize_places' => 'winning places', 'max_players' => 'most players']);

        if ($locked) {
            unset($data['quiz_set_id']);
        }

        $quiz->fill($data + [
            'give_icons' => $request->boolean('give_icons'),
            'change_icon' => $request->boolean('change_icon'),
            'block_rude' => $request->boolean('block_rude'),
            'hall_of_fame' => $request->boolean('hall_of_fame'),
        ])->save();
    }

    /** "Open The Lobby" on the form saves and opens in one press, for whoever may run a quiz. */
    private function afterSaving(Request $request, QuizSession $quiz, QuizDirector $director, string $said): RedirectResponse
    {
        if ($request->input('then') === 'open' && $quiz->status === QuizSession::DRAFT && $request->user()->hasPermission('games.challenges.run')) {
            $refusal = $director->openLobby($quiz);

            if ($refusal !== null) {
                return redirect()->route('admin.games.quiz.show', $quiz)->withErrors(['quiz' => 'Saved as a draft. ' . $refusal]);
            }

            AdminLogger::activity('games.challenges.run', sprintf('Opened the lobby of the quiz "%s".', $quiz->name));

            $said = 'The lobby is open. Put the big screen up and let people scan the code.';
        }

        return redirect()->route('admin.games.quiz.show', $quiz)->with('status', $said);
    }

    /* ---------------------------------------------------------------------
     | Hosting it
     * ------------------------------------------------------------------ */

    public function open(Request $request, QuizSession $quiz, QuizDirector $director): RedirectResponse
    {
        $this->need($request, 'games.challenges.run');

        $refusal = $director->openLobby($quiz);

        if ($refusal !== null) {
            return back()->withErrors(['quiz' => $refusal]);
        }

        AdminLogger::activity('games.challenges.run', sprintf('Opened the lobby of the quiz "%s".', $quiz->name));

        return back()->with('status', 'The lobby is open. Put the big screen up and let people scan the code.');
    }

    public function start(Request $request, QuizSession $quiz, QuizDirector $director): RedirectResponse
    {
        $this->need($request, 'games.challenges.run');

        $refusal = $director->start($quiz);

        if ($refusal !== null) {
            return back()->withErrors(['quiz' => $refusal]);
        }

        AdminLogger::activity('games.challenges.run', sprintf('Started the quiz "%s".', $quiz->name));

        return back()->with('status', 'The quiz has started.');
    }

    public function next(Request $request, QuizSession $quiz, QuizDirector $director): RedirectResponse
    {
        $this->need($request, 'games.challenges.run');

        $refusal = $director->next($quiz);

        return $refusal === null ? back() : back()->withErrors(['quiz' => $refusal]);
    }

    public function end(Request $request, QuizSession $quiz, QuizDirector $director): RedirectResponse
    {
        $this->need($request, 'games.challenges.run');

        $refusal = $director->finish($quiz);

        if ($refusal !== null) {
            return back()->withErrors(['quiz' => $refusal]);
        }

        AdminLogger::activity('games.challenges.run', sprintf('Ended the quiz "%s".', $quiz->name));

        return back()->with('status', 'The quiz has ended. The podium is on the big screen.');
    }

    public function removePlayer(Request $request, QuizSession $quiz, QuizPlayer $quizPlayer, QuizDirector $director): RedirectResponse
    {
        $this->need($request, 'games.challenges.run');
        abort_unless($quizPlayer->quiz_session_id === $quiz->getKey(), 404);

        $director->remove($quizPlayer);

        AdminLogger::activity('games.challenges.run', sprintf('Removed "%s" from the quiz "%s".', $quizPlayer->name, $quiz->name));

        return back()->with('status', sprintf('%s is removed.', $quizPlayer->name));
    }

    /** How the session stands, for the host's page: asked every two seconds. */
    public function host(Request $request, QuizSession $quiz, QuizDirector $director): JsonResponse
    {
        $this->need($request, 'games.challenges.view');

        $director->tick($quiz);

        return response()->json([
            'status' => $quiz->status,
            'phase' => $quiz->phase,
            'stage' => $quiz->stageText(),
            'players' => $quiz->activePlayers()->count(),
            'answered' => $quiz->status === QuizSession::PLAYING && $quiz->phase === QuizSession::QUESTION ? $director->answeredCount($quiz) : null,
            'newest' => $quiz->activePlayers()->latest('id')->limit(300)->get()->map(fn (QuizPlayer $player) => [
                'id' => $player->getKey(),
                'name' => $player->name,
                'avatar' => $player->avatarUrl(),
                'score' => $player->score,
                'joined' => $player->created_at?->diffForHumans(),
            ])->all(),
        ]);
    }
}
