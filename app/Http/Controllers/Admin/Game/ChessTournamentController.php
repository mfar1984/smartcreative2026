<?php

namespace App\Http\Controllers\Admin\Game;

use App\Http\Controllers\Admin\Game\Concerns\ChecksGamePermission;
use App\Http\Controllers\Controller;
use App\Models\ChessMatch;
use App\Models\ChessPairing;
use App\Models\ChessTournament;
use App\Models\GameChallenge;
use App\Models\GamePlayer;
use App\Services\AdminLogger;
use App\Support\Chess\TournamentDirector;
use App\Support\Games\GameSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Chess tournaments, from the staff side: setting one up, opening it for
 * players, starting it, and stepping in when a player does not turn up.
 *
 * A tournament is not a challenge. A challenge is rounds of timed runs with a
 * leaderboard; a tournament is players paired against each other. It uses the
 * challenge permissions all the same: whoever may prepare and run a challenge
 * may prepare and run a tournament.
 *
 * Once a tournament has started it runs itself (TournamentDirector): a result
 * arriving makes the next round or fills the next seat of the bracket.
 */
class ChessTournamentController extends Controller
{
    use ChecksGamePermission;

    private const PICTURES = 'chess/tournaments';
    private const MOST_SPONSORS = 8;

    public function index(Request $request)
    {
        $this->need($request, 'games.challenges.view');

        return view('admin.game.chess.index', [
            'tournaments' => ChessTournament::query()->withCount('entries')->latest('id')->paginate(20),
            'canCreate' => $request->user()->hasPermission('games.challenges.create'),
            'enabled' => GameSettings::enabled(),
            'canSeeSettings' => $request->user()->hasPermission('games.settings.view'),
        ]);
    }

    public function create(Request $request)
    {
        $this->need($request, 'games.challenges.create');

        return view('admin.game.chess.form', [
            'tournament' => new ChessTournament([
                'light_pieces' => array_keys(ChessTournament::LIGHT_PIECES),
                'dark_pieces' => array_keys(ChessTournament::DARK_PIECES),
            ]),
            'locked' => false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->need($request, 'games.challenges.create');

        $tournament = new ChessTournament;

        $this->save($request, $tournament);

        AdminLogger::activity('games.challenges.create', sprintf('Created the chess tournament "%s".', $tournament->name));

        return redirect()->route('admin.games.chess.show', $tournament)
            ->with('status', 'The tournament is saved as a draft. Open it for players when it is ready.');
    }

    public function show(Request $request, ChessTournament $chess, TournamentDirector $director)
    {
        $this->need($request, 'games.challenges.view');

        $pairings = $chess->pairings()->with(['a', 'b', 'winner', 'matches'])->orderBy('id')->get();

        return view('admin.game.chess.show', [
            'tournament' => $chess,
            'entries' => $chess->entries()->with('player')->orderBy('id')->get(),
            'standings' => $chess->hasLeague() && $chess->started_at ? $director->standings($chess) : [],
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

    public function edit(Request $request, ChessTournament $chess)
    {
        $this->need($request, 'games.challenges.update');

        return view('admin.game.chess.form', ['tournament' => $chess, 'locked' => $chess->started_at !== null]);
    }

    public function update(Request $request, ChessTournament $chess): RedirectResponse
    {
        $this->need($request, 'games.challenges.update');

        $this->save($request, $chess);

        AdminLogger::activity('games.challenges.update', sprintf('Edited the chess tournament "%s".', $chess->name));

        return redirect()->route('admin.games.chess.show', $chess)->with('status', 'The tournament is saved.');
    }

    public function destroy(Request $request, ChessTournament $chess): RedirectResponse
    {
        $this->need($request, 'games.challenges.delete');

        if ($chess->isRunning()) {
            return back()->withErrors(['tournament' => 'A tournament that is being played cannot be deleted.']);
        }

        foreach (array_merge([$chess->background_path], array_column($chess->sponsors ?? [], 'path')) as $path) {
            if ($path) {
                Storage::disk('public')->delete($path);
            }
        }

        // Its games go with it. Left behind, they would have no tournament and
        // turn up among their players' Open Play games.
        ChessMatch::query()->whereIn('chess_pairing_id', $chess->pairings()->select('id'))->delete();

        $name = $chess->name;
        $chess->delete();

        AdminLogger::activity('games.challenges.delete', sprintf('Deleted the chess tournament "%s".', $name));

        return redirect()->route('admin.games.chess.index')->with('status', sprintf('"%s" is deleted.', $name));
    }

    /* ---------------------------------------------------------------------
     | Running it
     * ------------------------------------------------------------------ */

    public function open(Request $request, ChessTournament $chess): RedirectResponse
    {
        $this->need($request, 'games.challenges.run');

        if ($chess->status !== ChessTournament::DRAFT) {
            return back()->withErrors(['tournament' => 'Only a draft can be opened for players.']);
        }

        $chess->update(['status' => ChessTournament::REGISTRATION]);

        AdminLogger::activity('games.challenges.run', sprintf('Opened the chess tournament "%s" for players.', $chess->name));

        return back()->with('status', 'Players can now join.');
    }

    public function start(Request $request, ChessTournament $chess, TournamentDirector $director): RedirectResponse
    {
        $this->need($request, 'games.challenges.run');

        $refusal = $director->start($chess);

        if ($refusal !== null) {
            return back()->withErrors(['tournament' => $refusal]);
        }

        AdminLogger::activity('games.challenges.run', sprintf('Started the chess tournament "%s".', $chess->name));

        return back()->with('status', 'The tournament has started. The first games are waiting for their players.');
    }

    /** Put a player in by the name they play under, for somebody at the desk without a phone to hand. */
    public function addPlayer(Request $request, ChessTournament $chess, TournamentDirector $director): RedirectResponse
    {
        $this->need($request, 'games.challenges.run');

        $name = GamePlayer::normaliseName((string) $request->input('name'));
        $player = $name === '' ? null : GamePlayer::query()->named($name)->whereNull('banned_at')->whereNull('anonymised_at')->first();

        if ($player === null) {
            return back()->withErrors(['name' => 'Nobody plays under that name.'])->withInput();
        }

        $refusal = $director->join($chess, $player);

        return $refusal === null
            ? back()->with('status', sprintf('%s is in.', $player->label()))
            : back()->withErrors(['name' => $refusal]);
    }

    public function removePlayer(Request $request, ChessTournament $chess, GamePlayer $player, TournamentDirector $director): RedirectResponse
    {
        $this->need($request, 'games.challenges.run');

        return $director->leave($chess, $player)
            ? back()->with('status', sprintf('%s is taken out.', $player->label()))
            : back()->withErrors(['tournament' => 'A player can only be taken out before the tournament starts.']);
    }

    /** Give a game to one of its two players: the other did not turn up, or left. */
    public function walkover(Request $request, ChessTournament $chess, ChessPairing $pairing, TournamentDirector $director): RedirectResponse
    {
        $this->need($request, 'games.challenges.run');

        abort_unless((int) $pairing->chess_tournament_id === (int) $chess->getKey(), 404);

        $refusal = $director->walkover($pairing, (string) $request->input('seat'));

        if ($refusal !== null) {
            return back()->withErrors(['tournament' => $refusal]);
        }

        $pairing->refresh();

        AdminLogger::activity('games.challenges.run', sprintf(
            'Gave "%s" of the chess tournament "%s" to %s.', $pairing->label, $chess->name, $pairing->winner?->label() ?? 'a player',
        ));

        return back()->with('status', sprintf('%s is given to %s.', $pairing->label, $pairing->winner?->label() ?? 'that player'));
    }

    public function removeSponsor(Request $request, ChessTournament $chess, int $index): RedirectResponse
    {
        $this->need($request, 'games.challenges.update');

        $sponsors = array_values($chess->sponsors ?? []);

        if (isset($sponsors[$index])) {
            Storage::disk('public')->delete($sponsors[$index]['path']);
            unset($sponsors[$index]);
            $chess->update(['sponsors' => array_values($sponsors)]);
        }

        return back()->with('status', 'The logo is removed.');
    }

    /* ---------------------------------------------------------------------
     | Saving the form
     * ------------------------------------------------------------------ */

    private function save(Request $request, ChessTournament $tournament): void
    {
        // What decides who plays whom cannot change once the first game is paired.
        $locked = $tournament->started_at !== null;

        $request->merge(['slug' => Str::slug((string) ($request->input('slug') ?: $request->input('name')))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => [
                'required', 'string', 'max:120',
                Rule::notIn(ChessTournament::RESERVED_SLUGS),
                Rule::unique('chess_tournaments', 'slug')->ignore($tournament->getKey()),
            ],
            'format' => [$locked ? 'nullable' : 'required', Rule::in(array_keys(ChessTournament::FORMATS))],
            'league_rounds' => [$locked ? 'nullable' : 'required', 'integer', 'min:1', 'max:15'],
            'upper_size' => [$locked ? 'nullable' : 'required', Rule::in([2, 4, 8])],
            'lower_bracket' => ['nullable', 'boolean'],
            'max_players' => [$locked ? 'nullable' : 'required', 'integer', 'min:2', 'max:64'],
            'minutes' => [$locked ? 'nullable' : 'required', 'integer', 'min:1', 'max:180'],
            'increment' => [$locked ? 'nullable' : 'required', 'integer', 'min:0', 'max:60'],
            'replay_minutes' => [$locked ? 'nullable' : 'required', 'integer', 'min:1', 'max:30'],
            'prize_places' => ['required', 'integer', 'min:1', 'max:8'],
            'rules_note' => ['nullable', 'string', 'max:2000'],
            'board' => ['required', Rule::in(array_keys(ChessTournament::BOARDS))],
            'light_pieces' => ['required', 'array', 'min:1'],
            'light_pieces.*' => [Rule::in(array_keys(ChessTournament::LIGHT_PIECES))],
            'dark_pieces' => ['required', 'array', 'min:1'],
            'dark_pieces.*' => [Rule::in(array_keys(ChessTournament::DARK_PIECES))],
            'background' => ['required', Rule::in(array_keys(ChessTournament::BACKGROUNDS))],
            'background_picture' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'remove_background' => ['nullable', 'boolean'],
            'sponsor_logos' => ['nullable', 'array'],
            'sponsor_logos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:1024'],
        ], [
            'slug.not_in' => 'That address is a page of its own. Choose another.',
            'light_pieces.required' => 'Let players pick at least one light colour.',
            'dark_pieces.required' => 'Let players pick at least one dark colour.',
            'background_picture.max' => 'The background picture can be 4 MB at most.',
            'sponsor_logos.*.max' => 'A sponsor logo can be 1 MB at most.',
        ]);

        $tournament->fill([
            'name' => $data['name'],
            'slug' => $data['slug'],
            'prize_places' => (int) $data['prize_places'],
            'rules_note' => $data['rules_note'] ?? null,
            'board' => $data['board'],
            'light_pieces' => array_values($data['light_pieces']),
            'dark_pieces' => array_values($data['dark_pieces']),
            'background' => $data['background'],
        ]);

        if (! $locked) {
            $tournament->fill([
                'format' => $data['format'],
                'league_rounds' => (int) $data['league_rounds'],
                'upper_size' => (int) $data['upper_size'],
                'lower_size' => $request->boolean('lower_bracket') ? (int) $data['upper_size'] : 0,
                'max_players' => (int) $data['max_players'],
                'minutes' => (int) $data['minutes'],
                'increment' => (int) $data['increment'],
                'replay_minutes' => (int) $data['replay_minutes'],
            ]);
        }

        if ($request->boolean('remove_background') && $tournament->background_path) {
            Storage::disk('public')->delete($tournament->background_path);
            $tournament->background_path = null;
        }

        if ($request->hasFile('background_picture')) {
            if ($tournament->background_path) {
                Storage::disk('public')->delete($tournament->background_path);
            }

            $tournament->background_path = $request->file('background_picture')->store(self::PICTURES, 'public');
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
