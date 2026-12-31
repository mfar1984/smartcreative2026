<?php

namespace App\Http\Controllers\Admin\Game;

use App\Games\Words\WordsRules;
use App\Http\Controllers\Admin\Game\Concerns\ChecksGamePermission;
use App\Http\Controllers\Controller;
use App\Models\WordChange;
use App\Models\WordEntry;
use App\Services\AdminLogger;
use App\Support\Words\WordList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The word lists of Smart Words: which words may be played, in each language.
 *
 * A language has a base list, loaded from a file, and on top of it what staff
 * changed by hand: a word added that the list lacks, or a word blocked that
 * should not be on a board at an event. A change is kept apart from the base
 * list, so loading a newer file does not undo it.
 *
 * It uses the challenge permissions, like the rest of the game.
 */
class WordListController extends Controller
{
    use ChecksGamePermission;

    /** A file of words can be this big, in kilobytes. A full list is about 3 MB. */
    private const MOST_KB = 8192;

    public function index(Request $request)
    {
        $this->need($request, 'games.challenges.view');

        $language = WordsRules::language((string) $request->query('language'));
        $asked = trim((string) $request->query('word'));
        $word = WordList::clean($asked);

        $check = null;

        if ($asked !== '') {
            $change = $word === '' ? null : WordChange::query()->where('language', $language)->where('word', $word)->first();

            $check = [
                'asked' => $asked,
                'word' => $word,
                'playable' => $word !== '' && WordList::has($language, $word),
                'inBase' => $word !== '' && WordEntry::query()->where('language', $language)->where('word', $word)->exists(),
                'change' => $change,
                'worth' => $word === '' ? 0 : WordsRules::worth($word, $language),
            ];
        }

        return view('admin.game.words.list', [
            'language' => $language,
            'check' => $check,
            'base' => WordEntry::query()->where('language', $language)->count(),
            'playable' => WordList::count($language),
            'added' => WordChange::query()->where('language', $language)->where('change', WordChange::ADDED)->count(),
            'blocked' => WordChange::query()->where('language', $language)->where('change', WordChange::BLOCKED)->count(),
            'changes' => WordChange::query()->with('user')->where('language', $language)->latest('id')->paginate(25)->withQueryString(),
            'canChange' => $request->user()->hasPermission('games.challenges.update'),
        ]);
    }

    /** Add a word the list lacks, or block one that should not be played. */
    public function store(Request $request): RedirectResponse
    {
        $this->need($request, 'games.challenges.update');

        $data = $request->validate([
            'language' => ['required', Rule::in(array_keys(WordsRules::LANGUAGES))],
            'change' => ['required', Rule::in(array_keys(WordChange::NAMES))],
            'word' => ['required', 'string', 'max:40'],
            'note' => ['nullable', 'string', 'max:160'],
        ]);

        $word = WordList::clean($data['word']);

        if ($word === '') {
            return back()->withErrors(['word' => sprintf(
                'A word is %d to %d letters, A to Z only, with no spaces or hyphens.', WordList::SHORTEST, WordList::LONGEST,
            )])->withInput();
        }

        $inBase = WordEntry::query()->where('language', $data['language'])->where('word', $word)->exists();

        // Adding a word the list already has, or blocking one it never had, would change nothing.
        if ($data['change'] === WordChange::ADDED && $inBase) {
            WordChange::query()->where('language', $data['language'])->where('word', $word)->delete();
            WordList::touched($data['language']);

            return back()->with('status', sprintf('%s is already in the list, and can be played.', $word));
        }

        if ($data['change'] === WordChange::BLOCKED && ! $inBase) {
            WordChange::query()->where('language', $data['language'])->where('word', $word)->delete();
            WordList::touched($data['language']);

            return back()->with('status', sprintf('%s is not in the list, so it cannot be played as it is.', $word));
        }

        WordChange::updateOrCreate(
            ['language' => $data['language'], 'word' => $word],
            ['change' => $data['change'], 'note' => $data['note'] ?? null, 'user_id' => $request->user()->getKey()],
        );

        WordList::touched($data['language']);

        AdminLogger::activity('games.challenges.update', sprintf(
            '%s the word %s in the %s Smart Words list.', WordChange::NAMES[$data['change']], $word, WordsRules::LANGUAGES[$data['language']],
        ));

        return back()->with('status', $data['change'] === WordChange::ADDED
            ? sprintf('%s can now be played.', $word)
            : sprintf('%s can no longer be played.', $word));
    }

    /** Take a change back: the word is again whatever the base list says. */
    public function destroy(Request $request, WordChange $change): RedirectResponse
    {
        $this->need($request, 'games.challenges.update');

        $change->delete();
        WordList::touched($change->language);

        AdminLogger::activity('games.challenges.update', sprintf(
            'Took back the change to %s in the %s Smart Words list.', $change->word, WordsRules::LANGUAGES[$change->language] ?? $change->language,
        ));

        return back()->with('status', sprintf('The change to %s is taken back.', $change->word));
    }

    /** Load a base list from a file: one word a line. */
    public function import(Request $request): RedirectResponse
    {
        $this->need($request, 'games.challenges.update');

        $data = $request->validate([
            'language' => ['required', Rule::in(array_keys(WordsRules::LANGUAGES))],
            'file' => ['required', 'file', 'mimes:txt,csv', 'max:' . self::MOST_KB],
            'replace' => ['nullable', 'boolean'],
        ], [
            'file.mimes' => 'Choose a text file with one word on each line (.txt or .csv).',
            'file.max' => 'The file can be 8 MB at most.',
        ]);

        $before = WordEntry::query()->where('language', $data['language'])->count();
        $file = new \SplFileObject($request->file('file')->getRealPath());
        $file->setFlags(\SplFileObject::DROP_NEW_LINE);

        // From a spreadsheet the word is the first column; the byte-order mark Excel writes is dropped.
        $lines = (function () use ($file) {
            foreach ($file as $line) {
                $line = (string) $line;
                $line = str_starts_with($line, "\u{FEFF}") ? substr($line, 3) : $line;

                yield trim(explode(',', $line)[0], " \t\"'");
            }
        })();

        $after = WordList::load($data['language'], $lines, $request->boolean('replace'));

        AdminLogger::activity('games.challenges.update', sprintf(
            'Loaded a word list for %s in Smart Words: %d words before, %d after.', WordsRules::LANGUAGES[$data['language']], $before, $after,
        ));

        return redirect()->route('admin.games.words.list', ['language' => $data['language']])->with('status', sprintf(
            'The %s list now has %s words (it had %s). Words with a hyphen, a digit or more than %d letters were left out.',
            WordsRules::LANGUAGES[$data['language']], number_format($after), number_format($before), WordList::LONGEST,
        ));
    }
}
