<?php

namespace App\Http\Controllers\Admin\Tournament;

use App\Http\Controllers\Controller;
use App\Models\Tournament;
use App\Models\TournamentStage;
use App\Services\AdminLogger;
use App\Models\TournamentMatch;
use App\Models\TournamentMatchEntrant;
use App\Support\Tournament\Draw\DrawFactory;
use App\Support\Tournament\StageAdvancer;
use App\Support\Tournament\StandingsCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Stages and the draw.
 *
 * Generating is behind its own permission because one press writes every fixture in
 * a bracket, which is a very different act from creating the tournament.
 */
class StageController extends Controller
{
    public function store(Request $request, Tournament $tournament)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(array_keys(TournamentStage::TYPES))],
            'advance_count' => ['nullable', 'integer', 'min:0', 'max:512'],
            'match_count' => ['nullable', 'integer', 'min:1', 'max:32'],

            // Only a lobby reads this. Left null the generator uses sixteen, which is
            // what every stage drawn before this field existed was drawn with.
            'lobby_capacity' => ['nullable', 'integer', 'min:2', 'max:128'],
            'best_of' => ['array'],
            'best_of.*' => ['nullable', 'integer', 'min:1', 'max:9'],
        ], [
            'name.required' => 'Name the stage, so the Matches screen can say which one a fixture belongs to.',
        ]);

        $bestOf = collect($data['best_of'] ?? [])
            ->filter(fn ($value) => $value !== null && $value !== '')
            ->mapWithKeys(fn ($value, $round) => [(string) (int) $round => (int) $value])
            ->all();

        $stage = $tournament->stages()->create([
            'name' => $data['name'],
            'type' => $data['type'],
            'sequence' => (int) $tournament->stages()->max('sequence') + 1,
            'advance_count' => $data['advance_count'] ?? 0,
            'match_count' => $data['match_count'] ?? 1,
            'lobby_capacity' => $data['lobby_capacity'] ?? null,
            'best_of' => $bestOf === [] ? ['1' => 1] : $bestOf,
            'status' => TournamentStage::STATUS_PENDING,
        ]);

        AdminLogger::activity('tournaments.update', sprintf(
            'Added stage %s to tournament %s.',
            $stage->name,
            $tournament->name,
        ));

        return back()->with('status', sprintf('Stage %s added. Generate its draw when the seeds are ready.', $stage->name));
    }

    /**
     * Correct a stage after it was added.
     *
     * How many go through can be put right at any time, even with every match
     * played: it decides nothing about the fixtures, only where the line is drawn
     * under the table. The size of a lobby and the number of matches are what the
     * fixtures were written from, so those are open only until the draw is made.
     */
    public function update(
        Request $request,
        Tournament $tournament,
        TournamentStage $stage,
        StandingsCalculator $calculator,
        StageAdvancer $advancer,
    ) {
        $this->assertOwnership($tournament, $stage);

        if ($tournament->isPublished()) {
            return back()->withErrors(['stage' => 'The results are published, so its stages can no longer be changed.']);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'advance_count' => ['required', 'integer', 'min:0', 'max:512'],
            'match_count' => ['nullable', 'integer', 'min:1', 'max:32'],
            'lobby_capacity' => ['nullable', 'integer', 'min:2', 'max:128'],
        ]);

        $before = $stage->only(['name', 'advance_count', 'match_count', 'lobby_capacity']);
        $cutMoved = (int) $data['advance_count'] !== (int) $stage->advance_count;

        $next = $tournament->stages()
            ->where('sequence', '>', $stage->sequence)
            ->orderBy('sequence')
            ->first();

        // Results in the next stage were earned by the field the old cut sent there.
        if ($cutMoved && $next !== null && $next->matches()
            ->whereIn('status', [TournamentMatch::STATUS_COMPLETED, TournamentMatch::STATUS_WALKOVER])
            ->whereNotNull('scored_at')
            ->exists()) {
            return back()->withErrors(['stage' => sprintf(
                '%s already has results, so how many advance from %s cannot be changed.',
                $next->name,
                $stage->name,
            )]);
        }

        $changes = ['name' => $data['name'], 'advance_count' => (int) $data['advance_count']];

        if (! $stage->hasDraw()) {
            $changes['match_count'] = $data['match_count'] ?? $stage->match_count;
            $changes['lobby_capacity'] = $data['lobby_capacity'] ?? null;
        }

        $stage->update($changes);

        $notice = sprintf('Stage %s saved.', $stage->name);

        if ($cutMoved && $stage->hasDraw()) {
            $calculator->recalculate($tournament->fresh());

            if ($next?->hasDraw()) {
                // Its fixtures name the old field. Generating again reads the new one.
                $notice .= sprintf(' %s was drawn before this change: discard its draw and generate it again.', $next->name);
            } elseif ($next !== null && $stage->isPlayedOut()) {
                $advancer->syncQualifiers($stage->fresh());
            }

            if ($stage->advance_count > 0) {
                $through = $tournament->standings()
                    ->where('tournament_stage_id', $stage->id)
                    ->where('advances', true)
                    ->count();

                $notice .= sprintf(
                    ' On the table as it stands, %d %s through.',
                    $through,
                    $through === 1 ? 'team goes' : 'teams go',
                );
            }
        }

        AdminLogger::activity('tournaments.update', sprintf(
            'Edited stage %s of tournament %s.',
            $stage->name,
            $tournament->name,
        ));

        AdminLogger::audit($tournament, 'tournament.stage_updated', $before, $stage->only(array_keys($before)));

        return back()->with('status', $notice);
    }

    public function destroy(Tournament $tournament, TournamentStage $stage)
    {
        $this->assertOwnership($tournament, $stage);

        if ($stage->hasDraw()) {
            return back()->withErrors([
                'stage' => 'This stage has a draw. Discard the draw before removing the stage.',
            ]);
        }

        $name = $stage->name;
        $stage->delete();

        AdminLogger::activity('tournaments.update', sprintf(
            'Removed stage %s from tournament %s.',
            $name,
            $tournament->name,
        ));

        return back()->with('status', sprintf('Stage %s removed.', $name));
    }

    /**
     * Write every fixture for a stage.
     */
    public function generate(
        Request $request,
        Tournament $tournament,
        TournamentStage $stage,
        DrawFactory $factory,
        StandingsCalculator $calculator,
        StageAdvancer $advancer,
    ) {
        $this->assertOwnership($tournament, $stage);

        /*
         | A draw takes whoever is active, so who is active is checked against the
         | stage before this one right now, not trusted from whenever it last closed.
         | A correction saved after it closed can change who qualified.
         */
        $previous = $tournament->stages()
            ->where('sequence', '<', $stage->sequence)
            ->orderByDesc('sequence')
            ->first();

        if ($previous !== null && $previous->hasDraw() && $previous->isPlayedOut()) {
            $calculator->recalculate($tournament->fresh());
            $advancer->syncQualifiers($previous);
        }

        try {
            $count = $factory->generate($stage, $request->user()->id);
        } catch (RuntimeException $e) {
            return back()->withErrors(['stage' => $e->getMessage()]);
        }

        /*
         | The new stage's table, built now rather than on the first score.
         |
         | Standings were only worked out when a result was saved, so a freshly drawn
         | Final showed "No table for this stage yet" on the public page until the first
         | match was in. The table lists everybody drawn, on nil, from the moment of the
         | draw.
         */
        $calculator->recalculate($tournament->fresh());

        AdminLogger::activity('tournaments.matches.generate', sprintf(
            'Generated %d fixtures for stage %s of tournament %s.',
            $count,
            $stage->name,
            $tournament->name,
        ));

        AdminLogger::audit($tournament, 'tournament.draw_generated', null, [
            'stage' => $stage->name,
            'type' => $stage->type,
            'matches' => $count,
        ]);

        // How many were drawn in, so the operator can check it against the cut
        // before anybody plays.
        $drawnIn = TournamentMatchEntrant::query()
            ->whereHas('match', fn ($query) => $query->where('tournament_stage_id', $stage->id))
            ->whereNotNull('tournament_entrant_id')
            ->distinct()
            ->count('tournament_entrant_id');

        return back()->with('status', sprintf(
            '%d %s written for %s with %d %s. Times are spaced by %d minutes and can be changed.',
            $count,
            Str::plural('fixture', $count),
            $stage->name,
            $drawnIn,
            Str::plural('team', $drawnIn),
            (int) $tournament->setting('buffer_minutes', 15),
        ));
    }

    /**
     * Throw a draw away so the stage can be drawn again.
     */
    public function discard(
        Tournament $tournament,
        TournamentStage $stage,
        DrawFactory $factory,
        StandingsCalculator $calculator,
    ) {
        $this->assertOwnership($tournament, $stage);

        try {
            $factory->discard($stage);
        } catch (RuntimeException $e) {
            return back()->withErrors(['stage' => $e->getMessage()]);
        }

        // The discarded stage's table goes with its draw.
        $calculator->recalculate($tournament->fresh());

        AdminLogger::activity('tournaments.matches.generate', sprintf(
            'Discarded the draw for stage %s of tournament %s.',
            $stage->name,
            $tournament->name,
        ));

        AdminLogger::audit($tournament, 'tournament.draw_discarded', null, ['stage' => $stage->name]);

        return back()->with('status', sprintf('The draw for %s was discarded.', $stage->name));
    }

    private function assertOwnership(Tournament $tournament, TournamentStage $stage): void
    {
        if ($stage->tournament_id !== $tournament->id) {
            abort(404);
        }
    }
}
