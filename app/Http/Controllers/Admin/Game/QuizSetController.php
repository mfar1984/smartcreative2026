<?php

namespace App\Http\Controllers\Admin\Game;

use App\Http\Controllers\Admin\Game\Concerns\ChecksGamePermission;
use App\Http\Controllers\Controller;
use App\Models\QuizQuestion;
use App\Models\QuizSet;
use App\Services\AdminLogger;
use App\Support\Games\GameSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * The question bank: sets of quiz questions, and the questions in each.
 *
 * It uses the challenge permissions, as chess tournaments do: whoever may
 * prepare a challenge may prepare a quiz.
 *
 * A session plays its own copy of a set, taken when its lobby opens. So a set
 * can be edited at any time; a quiz already open is not touched by it.
 */
class QuizSetController extends Controller
{
    use ChecksGamePermission;

    private const PICTURES = 'quiz/questions';

    /** The most rows one imported file may add. */
    private const MOST_IMPORTED = 200;

    public function index(Request $request)
    {
        $this->need($request, 'games.challenges.view');

        return view('admin.game.quiz.sets', [
            'sets' => QuizSet::query()->withCount(['questions', 'sessions'])->orderBy('name')->get(),
            'canCreate' => $request->user()->hasPermission('games.challenges.create'),
            'enabled' => GameSettings::enabled(),
            'canSeeSettings' => $request->user()->hasPermission('games.settings.view'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->need($request, 'games.challenges.create');

        $set = QuizSet::create($request->validate(['name' => ['required', 'string', 'max:120']]));

        AdminLogger::activity('games.challenges.create', sprintf('Created the quiz question set "%s".', $set->name));

        return redirect()->route('admin.games.quiz.sets.show', $set)->with('status', 'The set is made. Add its first question on the right.');
    }

    public function show(Request $request, QuizSet $set)
    {
        $this->need($request, 'games.challenges.view');

        $questions = $set->questions()->get();
        $editing = $request->filled('question') ? $questions->firstWhere('id', (int) $request->query('question')) : null;

        return view('admin.game.quiz.bank', [
            'set' => $set,
            'questions' => $questions,
            'editing' => $editing ?? new QuizQuestion(['answers' => ['', '', '', '']]),
            'canUpdate' => $request->user()->hasPermission('games.challenges.update'),
            'canDelete' => $request->user()->hasPermission('games.challenges.delete'),
            'enabled' => GameSettings::enabled(),
            'canSeeSettings' => $request->user()->hasPermission('games.settings.view'),
        ]);
    }

    public function update(Request $request, QuizSet $set): RedirectResponse
    {
        $this->need($request, 'games.challenges.update');

        $set->update($request->validate(['name' => ['required', 'string', 'max:120']]));

        return back()->with('status', 'The set is renamed.');
    }

    public function destroy(Request $request, QuizSet $set): RedirectResponse
    {
        $this->need($request, 'games.challenges.delete');

        foreach ($set->questions()->whereNotNull('image_path')->pluck('image_path') as $path) {
            Storage::disk('public')->delete($path);
        }

        $name = $set->name;
        $set->delete();

        AdminLogger::activity('games.challenges.delete', sprintf('Deleted the quiz question set "%s".', $name));

        return redirect()->route('admin.games.quiz.sets.index')->with('status', sprintf('"%s" is deleted. Quizzes already opened keep their own copy of its questions.', $name));
    }

    /* ---------------------------------------------------------------------
     | Questions
     * ------------------------------------------------------------------ */

    public function storeQuestion(Request $request, QuizSet $set): RedirectResponse
    {
        $this->need($request, 'games.challenges.update');

        $question = new QuizQuestion(['quiz_set_id' => $set->getKey(), 'position' => (int) $set->questions()->max('position') + 1]);

        $this->saveQuestion($request, $question);

        return redirect()->route('admin.games.quiz.sets.show', $set)->with('status', 'The question is added.');
    }

    public function updateQuestion(Request $request, QuizSet $set, QuizQuestion $question): RedirectResponse
    {
        $this->need($request, 'games.challenges.update');
        abort_unless($question->quiz_set_id === $set->getKey(), 404);

        $this->saveQuestion($request, $question);

        return redirect()->route('admin.games.quiz.sets.show', [$set, 'question' => $question->getKey()])->with('status', 'The question is saved.');
    }

    public function destroyQuestion(Request $request, QuizSet $set, QuizQuestion $question): RedirectResponse
    {
        $this->need($request, 'games.challenges.update');
        abort_unless($question->quiz_set_id === $set->getKey(), 404);

        if ($question->image_path) {
            Storage::disk('public')->delete($question->image_path);
        }

        $question->delete();

        return redirect()->route('admin.games.quiz.sets.show', $set)->with('status', 'The question is deleted.');
    }

    private function saveQuestion(Request $request, QuizQuestion $question): void
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'max:300'],
            'answers' => ['required', 'array', 'size:4'],
            'answers.*' => ['required', 'string', 'max:80'],
            'correct' => ['required', 'integer', 'between:0,3'],
            'seconds' => ['required', Rule::in(QuizQuestion::TIMES)],
            'points' => ['required', Rule::in(array_keys(QuizQuestion::POINTS))],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:2048'],
        ], [], ['answers.*' => 'answer', 'text' => 'question']);

        $question->fill([
            'text' => trim($data['text']),
            'answers' => array_map('trim', array_values($data['answers'])),
            'correct' => (int) $data['correct'],
            'seconds' => (int) $data['seconds'],
            'points' => $data['points'],
        ]);

        if ($request->boolean('remove_image') && $question->image_path) {
            Storage::disk('public')->delete($question->image_path);
            $question->image_path = null;
        }

        if ($request->hasFile('image')) {
            if ($question->image_path) {
                Storage::disk('public')->delete($question->image_path);
            }

            $question->image_path = $request->file('image')->store(self::PICTURES, 'public');
        }

        $question->save();
    }

    /**
     * Questions from a file saved out of Excel as CSV, one question a row:
     * question, answer A, B, C, D, the right one (A to D, or 1 to 4), then
     * optionally seconds and points. A first row of headings is skipped.
     */
    public function import(Request $request, QuizSet $set): RedirectResponse
    {
        $this->need($request, 'games.challenges.update');

        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:1024']]);

        $handle = fopen($request->file('file')->getRealPath(), 'r');
        $position = (int) $set->questions()->max('position');
        $added = 0;
        $skipped = [];
        $line = 0;

        while ($handle !== false && ($row = fgetcsv($handle, 0, ',', '"', '')) !== false && $added < self::MOST_IMPORTED) {
            $line++;
            $row = array_map(fn ($cell) => trim((string) $cell), $row);

            // The byte-order mark Excel puts at the start of a file.
            if ($line === 1) {
                $row[0] = str_starts_with($row[0], "\u{FEFF}") ? substr($row[0], 3) : $row[0];
            }

            if ($row === [''] || ($line === 1 && strcasecmp($row[0], 'question') === 0)) {
                continue;
            }

            $correct = array_search(strtoupper($row[5] ?? ''), QuizQuestion::LETTERS, true);
            $correct = $correct === false ? ((int) ($row[5] ?? 0)) - 1 : $correct;
            $answers = array_slice($row, 1, 4);

            if ($row[0] === '' || count(array_filter($answers, fn ($answer) => $answer !== '')) !== 4 || $correct < 0 || $correct > 3
                || mb_strlen($row[0]) > 300 || max(array_map('mb_strlen', $answers)) > 80) {
                $skipped[] = $line;

                continue;
            }

            $set->questions()->create([
                'position' => ++$position,
                'text' => $row[0],
                'answers' => $answers,
                'correct' => $correct,
                'seconds' => in_array((int) ($row[6] ?? 0), QuizQuestion::TIMES, true) ? (int) $row[6] : 20,
                'points' => array_key_exists(strtolower($row[7] ?? ''), QuizQuestion::POINTS) ? strtolower($row[7]) : 'standard',
            ]);

            $added++;
        }

        if ($handle !== false) {
            fclose($handle);
        }

        $said = sprintf('%d %s added.', $added, $added === 1 ? 'question' : 'questions');

        if ($skipped !== []) {
            $said .= sprintf(' Skipped %s %s: each needs a question, four answers and the right one as A, B, C or D.',
                count($skipped) === 1 ? 'row' : 'rows', implode(', ', array_slice($skipped, 0, 12)));
        }

        return back()->with('status', $said);
    }
}
