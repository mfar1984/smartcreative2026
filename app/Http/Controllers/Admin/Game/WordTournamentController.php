<?php

namespace App\Http\Controllers\Admin\Game;

use App\Http\Controllers\Admin\Game\Concerns\ChecksGamePermission;
use App\Http\Controllers\Controller;
use App\Models\WordMatch;
use App\Models\WordPairing;
use App\Models\WordTournament;
use App\Games\Words\WordsRules;
use App\Models\GamePlayer;
use App\Services\AdminLogger;
use App\Support\Words\WordTournamentDirector;
use App\Support\Games\GameSettings;
use App\Support\Words\WordList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Smart Words tournaments, from the staff side: setting one up, opening it for
 * players, starting it, and stepping in when a player does not turn up.
 *
 * A tournament is not a challenge. A challenge is rounds of timed runs with a
 * leaderboard; a tournament is players paired against each other. It uses the
 * challenge permissions all the same: whoever may prepare and run a challenge
 * may prepare and run a tournament.
 *
 * Once a tournament has started it runs itself (WordTournamentDirector): a result
 * arriving makes the next round or fills the next seat of the bracket.
 */
class WordTournamentController extends Controller
{
    use ChecksGamePermission;

    private const PICTURES = 'words/tournaments';
    private const MOST_SPONSORS = 8;

    public function index(Request $request)
    {
        $this->need($request, 'games.challenges.view');

        return view('admin.game.words.index', [
            'tournaments' => WordTournament::query()->withCount('entries')->latest('id')->paginate(20),
            'counts' => collect(WordsRules::LANGUAGES)->map(fn ($name, $language) => WordList::count($language))->all(),
            'canCreate' => $request->user()->hasPermission('games.challenges.create'),
            'enabled' => GameSettings::enabled(),
            'canSeeSettings' => $request->user()->hasPermission('games.settings.view'),
        ]);
    }

    public function create(Request $request)
    {
        $this->need($request, 'games.challenges.create');

        return view('admin.game.words.form', [
            'tournament' => new WordTournament,
            'locked' => false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->need($request, 'games.challenges.create');

        $tournament = new WordTournament;

        $this->save($request, $tournament);

        AdminLogger::activity('games.challenges.create', sprintf('Created the Smart Words tournament "%s".', $tournament->name));

        return redirect()->route('admin.games.words.show', $tournament)
            ->with('status', 'The tournament is saved as a draft. Open it for players when it is ready.');
    }

    public function show(Request $request, WordTournament $words, WordTournamentDirector $director)
    {
        $this->need($request, 'games.challenges.view');

        $pairings = $words->pairings()->with(['a', 'b', 'winner', 'matches'])->orderBy('id')->get();

        return view('admin.game.words.show', [
            'tournament' => $words,
            'entries' => $words->entries()->with('player')->orderBy('id')->get(),
            'standings' => $words->hasLeague() && $words->started_at ? $director->standings($words) : [],
            'league' => $pairings->where('stage', 'league')->groupBy('round'),
            'bracket' => $pairings->where('stage', '!=', 'league'),
            'labels' => $pairings->pluck('label', 'key')->all(),
            'canRun' => $request->user()->hasPermission('games.challenges.run'),
            'canUpdate' => $request->user()->hasPermission('games.challenges.update'),
            'canDelete' => $request->user()->hasPermission('games.challenges.delete'),
            'enabled' => GameSettings::enabled(),
            'canSeeSettings' => $request->user()->hasPermission('games.settings.view'),
        ]);
    }

    public function edit(Request $request, WordTournament $words)
    {
        $this->need($request, 'games.challenges.update');

        return view('admin.game.words.form', ['tournament' => $words, 'locked' => $words->started_at !== null]);
    }

    public function update(Request $request, WordTournament $words): RedirectResponse
    {
        $this->need($request, 'games.challenges.update');

        $this->save($request, $words);

        AdminLogger::activity('games.challenges.update', sprintf('Edited the Smart Words tournament "%s".', $words->name));

        return redirect()->route('admin.games.words.show', $words)->with('status', 'The tournament is saved.');
    }

    public function destroy(Request $request, WordTournament $words): RedirectResponse
    {
        $this->need($request, 'games.challenges.delete');

        if ($words->isRunning()) {
            return back()->withErrors(['tournament' => 'A tournament that is being played cannot be deleted.']);
        }

        foreach (array_column($words->sponsors ?? [], 'path') as $path) {
            if ($path) {
                Storage::disk('public')->delete($path);
            }
        }

        // Its games go with it. Left behind, they would have no tournament and
        // turn up among their players' Open Play games.
        WordMatch::query()->whereIn('word_pairing_id', $words->pairings()->select('id'))->delete();

        $name = $words->name;
        $words->delete();

        AdminLogger::activity('games.challenges.delete', sprintf('Deleted the Smart Words tournament "%s".', $name));

        return redirect()->route('admin.games.words.index')->with('status', sprintf('"%s" is deleted.', $name));
    }

    /* ---------------------------------------------------------------------
     | Running it
     * ------------------------------------------------------------------ */

    public function open(Request $request, WordTournament $words): RedirectResponse
    {
        $this->need($request, 'games.challenges.run');

        if ($words->status !== WordTournament::DRAFT) {
            return back()->withErrors(['tournament' => 'Only a draft can be opened for players.']);
        }

        $words->update(['status' => WordTournament::REGISTRATION]);

        AdminLogger::activity('games.challenges.run', sprintf('Opened the Smart Words tournament "%s" for players.', $words->name));

        return back()->with('status', 'Players can now join.');
    }

    public function start(Request $request, WordTournament $words, WordTournamentDirector $director): RedirectResponse
    {
        $this->need($request, 'games.challenges.run');

        $refusal = $director->start($words);

        if ($refusal !== null) {
            return back()->withErrors(['tournament' => $refusal]);
        }

        AdminLogger::activity('games.challenges.run', sprintf('Started the Smart Words tournament "%s".', $words->name));

        return back()->with('status', 'The tournament has started. The first games are waiting for their players.');
    }

    /** Put a player in by the name they play under, for somebody at the desk without a phone to hand. */
    public function addPlayer(Request $request, WordTournament $words, WordTournamentDirector $director): RedirectResponse
    {
        $this->need($request, 'games.challenges.run');

        $name = GamePlayer::normaliseName((string) $request->input('name'));
        $player = $name === '' ? null : GamePlayer::query()->named($name)->whereNull('banned_at')->whereNull('anonymised_at')->first();

        if ($player === null) {
            return back()->withErrors(['name' => 'Nobody plays under that name.'])->withInput();
        }

        $refusal = $director->join($words, $player);

        return $refusal === null
            ? back()->with('status', sprintf('%s is in.', $player->label()))
            : back()->withErrors(['name' => $refusal]);
    }

    public function removePlayer(Request $request, WordTournament $words, GamePlayer $player, WordTournamentDirector $director): RedirectResponse
    {
        $this->need($request, 'games.challenges.run');

        return $director->leave($words, $player)
            ? back()->with('status', sprintf('%s is taken out.', $player->label()))
            : back()->withErrors(['tournament' => 'A player can only be taken out before the tournament starts.']);
    }

    /** Give a game to one of its two players: the other did not turn up, or left. */
    public function walkover(Request $request, WordTournament $words, WordPairing $wordPairing, WordTournamentDirector $director): RedirectResponse
    {
        $this->need($request, 'games.challenges.run');

        $pairing = $wordPairing;

        abort_unless((int) $pairing->word_tournament_id === (int) $words->getKey(), 404);

        $refusal = $director->walkover($pairing, (string) $request->input('seat'));

        if ($refusal !== null) {
            return back()->withErrors(['tournament' => $refusal]);
        }

        $pairing->refresh();

        AdminLogger::activity('games.challenges.run', sprintf(
            'Gave "%s" of the Smart Words tournament "%s" to %s.', $pairing->label, $words->name, $pairing->winner?->label() ?? 'a player',
        ));

        return back()->with('status', sprintf('%s is given to %s.', $pairing->label, $pairing->winner?->label() ?? 'that player'));
    }

    public function removeSponsor(Request $request, WordTournament $words, int $index): RedirectResponse
    {
        $this->need($request, 'games.challenges.update');

        $sponsors = array_values($words->sponsors ?? []);

        if (isset($sponsors[$index])) {
            Storage::disk('public')->delete($sponsors[$index]['path']);
            unset($sponsors[$index]);
            $words->update(['sponsors' => array_values($sponsors)]);
        }

        return back()->with('status', 'The logo is removed.');
    }

    /* ---------------------------------------------------------------------
     | Saving the form
     * ------------------------------------------------------------------ */

    private function save(Request $request, WordTournament $tournament): void
    {
        // What decides who plays whom cannot change once the first game is paired.
        $locked = $tournament->started_at !== null;

        $request->merge(['slug' => Str::slug((string) ($request->input('slug') ?: $request->input('name')))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => [
                'required', 'string', 'max:120',
                Rule::notIn(WordTournament::RESERVED_SLUGS),
                Rule::unique('word_tournaments', 'slug')->ignore($tournament->getKey()),
            ],
            'format' => [$locked ? 'nullable' : 'required', Rule::in(array_keys(WordTournament::FORMATS))],
            'league_rounds' => [$locked ? 'nullable' : 'required', 'integer', 'min:1', 'max:15'],
            'upper_size' => [$locked ? 'nullable' : 'required', Rule::in([2, 4, 8])],
            'lower_bracket' => ['nullable', 'boolean'],
            'max_players' => [$locked ? 'nullable' : 'required', 'integer', 'min:2', 'max:64'],
            'language' => [$locked ? 'nullable' : 'required', Rule::in(array_keys(WordsRules::LANGUAGES))],
            'wrong_word' => [$locked ? 'nullable' : 'required', Rule::in(array_keys(WordMatch::WRONG_WORD))],
            'size' => [$locked ? 'nullable' : 'required', Rule::in(WordsRules::SIZES)],
            'minutes' => [$locked ? 'nullable' : 'required', Rule::in(array_filter(array_keys(WordMatch::TIMES)))],
            'replay_minutes' => [$locked ? 'nullable' : 'required', 'integer', 'min:1', 'max:30'],
            'bonus' => [$locked ? 'nullable' : 'required', 'integer', 'min:0', 'max:100'],
            'look' => ['required', Rule::in(array_keys(WordMatch::LOOKS))],
            'prize_places' => ['required', 'integer', 'min:1', 'max:8'],
            'hall_of_fame' => ['nullable', 'boolean'],
            'rules_note' => ['nullable', 'string', 'max:2000'],
            'sponsor_logos' => ['nullable', 'array'],
            'sponsor_logos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:1024'],
        ], [
            'slug.not_in' => 'That address is a page of its own. Choose another.',
            'sponsor_logos.*.max' => 'A sponsor logo can be 1 MB at most.',
        ]);

        // A tournament in a language with no words would be one where no word is ever right.
        if (! $locked && WordList::count($data['language']) === 0) {
            throw ValidationException::withMessages([
                'language' => sprintf('The %s word list is empty. Load it on the Word List page first.', WordsRules::LANGUAGES[$data['language']]),
            ]);
        }

        $tournament->fill([
            'name' => $data['name'],
            'slug' => $data['slug'],
            'look' => $data['look'],
            'prize_places' => (int) $data['prize_places'],
            'hall_of_fame' => $request->boolean('hall_of_fame'),
            'rules_note' => $data['rules_note'] ?? null,
        ]);

        if (! $locked) {
            $tournament->fill([
                'format' => $data['format'],
                'league_rounds' => (int) $data['league_rounds'],
                'upper_size' => (int) $data['upper_size'],
                'lower_size' => $request->boolean('lower_bracket') ? (int) $data['upper_size'] : 0,
                'max_players' => (int) $data['max_players'],
                'language' => $data['language'],
                'wrong_word' => $data['wrong_word'],
                'size' => (int) $data['size'],
                'minutes' => (int) $data['minutes'],
                'replay_minutes' => (int) $data['replay_minutes'],
                'bonus' => (int) $data['bonus'],
            ]);
        }

        $sponsors = array_values($tournament->sponsors ?? []);

        foreach ($request->file('sponsor_logos', []) as $file) {
            if (count($sponsors) >= self::MOST_SPONSORS) {
                break;
            }

            $sponsors[] = [
                // The file's own name, tidied, is what the logo is called on the form.
                'name' => Str::limit(Str::headline(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)), 40, ''),
                'path' => $file->store(self::PICTURES, 'public'),
            ];
        }

        $tournament->sponsors = $sponsors;
        $tournament->save();
    }
}
