<?php

namespace Tests\Feature\Tournament;

use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\EventRegistration;
use App\Models\Permission;
use App\Models\PointRule;
use App\Models\Role;
use App\Models\Tournament;
use App\Models\TournamentEntrant;
use App\Models\TournamentMatch;
use App\Models\TournamentMatchEntrant;
use App\Models\TournamentStage;
use App\Models\User;
use App\Support\ParticipantOptions;
use App\Support\Tournament\Draw\DrawFactory;
use App\Support\Tournament\ScoringEngine;
use App\Support\Tournament\StandingsCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Support\Tournament\StageAdvancer;
use Tests\TestCase;

/**
 * Putting a stage right after it was added: above all, how many go through.
 */
class StageEditTest extends TestCase
{
    use RefreshDatabase;

    private function event(string $slug): Event
    {
        return Event::create([
            'slug' => $slug,
            'title' => 'Event ' . $slug,
            'category' => 'E-Sport',
            'starts_at' => now()->addWeek()->toDateString(),
            'ends_at' => now()->addWeek()->toDateString(),
            'status' => 'published',
            'registration_mode' => 'manager',
            'seats_total' => 100,
        ]);
    }

    private function battleRoyaleRule(): PointRule
    {
        return PointRule::create([
            'name' => 'BR ' . uniqid(),
            'kind' => PointRule::KIND_BATTLE_ROYALE,
            'squad_size' => 4,
            'components' => [
                ['key' => 'placement', 'label' => 'Placement', 'type' => 'table', 'source' => 'placement',
                    'values' => ['1' => 10, '2' => 6, '3' => 5, '4' => 4]],
                ['key' => 'kills', 'label' => 'Kills', 'type' => 'per_unit', 'source' => 'kills', 'value' => 1],
                ['key' => 'wwcd', 'label' => 'WWCD', 'type' => 'bonus',
                    'when' => ['source' => 'placement', 'equals' => 1], 'value' => 0],
            ],
            'inputs' => [
                ['key' => 'placement', 'label' => 'Placement', 'type' => 'integer', 'min' => 1, 'required' => true],
                ['key' => 'kills', 'label' => 'Kills', 'type' => 'integer', 'min' => 0, 'required' => true],
            ],
            'tiebreak' => ['wwcd', 'placement', 'kills'],
        ]);
    }

    private function build(Event $event, string $name, string $format, PointRule $rule, string $stageType, int $entrants): array
    {
        $tournament = Tournament::create([
            'event_id' => $event->id,
            'name' => $name,
            'format' => $format,
            'point_rule_id' => $rule->id,
            'status' => Tournament::STATUS_SETUP,
            'seeding_method' => Tournament::SEEDING_MANUAL,
            'settings' => ['buffer_minutes' => 15, 'map_rotation' => ['Erangel']],
        ]);

        for ($i = 1; $i <= $entrants; $i++) {
            $registration = EventRegistration::create([
                'event_id' => $event->id,
                'reference' => 'R-' . uniqid() . $i,
                'mode' => 'team',
                'team_name' => $name . ' Team ' . $i,
                'status' => EventRegistration::STATUS_CONFIRMED,
                'payment_status' => EventRegistration::PAYMENT_PAID,
                'amount' => 0,
            ]);

            TournamentEntrant::create([
                'tournament_id' => $tournament->id,
                'event_registration_id' => $registration->id,
                'seed' => $i,
                'status' => TournamentEntrant::STATUS_ACTIVE,
            ]);
        }

        $stage = TournamentStage::create([
            'tournament_id' => $tournament->id,
            'name' => 'Main',
            'type' => $stageType,
            'sequence' => 1,
            'advance_count' => 0,
            'match_count' => 2,
            'best_of' => ['1' => 1, '2' => 3],
        ]);

        app(DrawFactory::class)->generate($stage);

        return [$tournament->fresh(), $stage->fresh()];
    }

    private function score(TournamentMatch $match, array $bySeed): void
    {
        $engine = app(ScoringEngine::class);
        $rule = $match->tournament->pointRule;

        foreach ($match->entrants()->with('entrant')->get() as $line) {
            $inputs = $bySeed[$line->entrant->seed] ?? null;

            if ($inputs === null) {
                continue;
            }

            $result = $engine->score($rule, $inputs);

            $line->update([
                'inputs' => $inputs,
                'points' => $result['points'],
                'component_points' => $result['components'],
                'component_counts' => $result['counts'],
                'is_disqualified' => $result['disqualified'],
            ]);
        }

        $match->update([
            'status' => TournamentMatch::STATUS_COMPLETED,
            'scored_at' => now(),
        ]);
    }

    private function userWith(array $permissions): User
    {
        $role = Role::create([
            'slug' => 'staff-' . uniqid(),
            'name' => 'Staff',
            'is_active' => true,
        ]);

        $ids = [];

        foreach (array_unique(['admin.access', ...$permissions]) as $index => $slug) {
            $ids[] = Permission::firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'group' => 'Tournaments', 'module' => 'Tournaments', 'action' => 'view', 'sort_order' => $index],
            )->id;
        }

        $role->permissions()->sync($ids);

        return User::create([
            'name' => 'Staff',
            'username' => 'staff-' . uniqid(),
            'email' => uniqid() . '@example.com',
            'password' => 'secret-password',
            'role_id' => $role->id,
            'is_active' => true,
        ]);
    }

    /** Twenty squads in one lobby, no cut set, and a Final waiting. */
    private function twentySquads(): array
    {
        [$tournament, $stage] = $this->build($this->event('pubg'), 'PUBG Main', Tournament::FORMAT_BATTLE_ROYALE,
            $this->battleRoyaleRule(), TournamentStage::TYPE_LOBBY, 20);

        app(DrawFactory::class)->discard($stage);
        $stage->refresh()->update(['lobby_capacity' => 20]);
        app(DrawFactory::class)->generate($stage->fresh());

        $final = TournamentStage::create([
            'tournament_id' => $tournament->id, 'name' => 'Final', 'type' => TournamentStage::TYPE_LOBBY,
            'sequence' => 2, 'advance_count' => 0, 'match_count' => 2, 'best_of' => ['1' => 1],
        ]);

        $this->actingAs($this->userWith(['tournaments.view', 'tournaments.update', 'tournaments.matches.generate']));

        return [$tournament->fresh(), $stage->fresh(), $final];
    }

    /** Seed 1 best, seed 20 worst, no two level. */
    private function playOut(TournamentStage $stage): void
    {
        foreach ($stage->matches as $match) {
            $this->score($match, collect(range(1, 20))
                ->mapWithKeys(fn ($seed) => [$seed => ['placement' => $seed, 'kills' => 40 - $seed]])->all());
            app(StandingsCalculator::class)->recalculate($match->tournament->fresh());
            app(StageAdvancer::class)->advance($match->fresh());
        }
    }

    private function save(Tournament $tournament, TournamentStage $stage, array $data)
    {
        return $this->put(route('admin.tournaments.stages.update', [$tournament, $stage]), $data + ['name' => $stage->name]);
    }

    private function active(Tournament $tournament): array
    {
        return $tournament->entrants()->where('status', TournamentEntrant::STATUS_ACTIVE)->orderBy('seed')->pluck('seed')->all();
    }

    public function test_a_cut_set_after_every_match_was_played_sends_sixteen_of_twenty_through(): void
    {
        [$tournament, $stage, $final] = $this->twentySquads();
        $this->playOut($stage);
        $this->assertCount(20, $this->active($tournament));

        $this->get(route('admin.tournaments.show', ['tournament' => $tournament, 'tab' => 'stages']))
            ->assertOk()->assertSee('Edit Stage');

        $this->save($tournament, $stage, ['advance_count' => 16])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn (string $s) => str_contains($s, '16 teams go through'));

        $this->assertSame(range(1, 16), $this->active($tournament));

        $this->post(route('admin.tournaments.stages.generate', [$tournament, $final]))->assertSessionHasNoErrors();
        $this->assertSame([16, 16], $final->matches()->withCount('entrants')->pluck('entrants_count')->all());
    }

    public function test_a_final_already_drawn_with_twenty_is_put_right_by_drawing_it_again(): void
    {
        [$tournament, $stage, $final] = $this->twentySquads();
        $this->playOut($stage);
        $this->post(route('admin.tournaments.stages.generate', [$tournament, $final]))->assertSessionHasNoErrors();

        $this->save($tournament, $stage, ['advance_count' => 16])
            ->assertSessionHas('status', fn (string $s) => str_contains($s, 'discard its draw'));

        $this->delete(route('admin.tournaments.stages.discard', [$tournament, $final]))->assertSessionHasNoErrors();
        $this->post(route('admin.tournaments.stages.generate', [$tournament, $final]))->assertSessionHasNoErrors();

        $this->assertSame([16, 16], $final->matches()->withCount('entrants')->pluck('entrants_count')->all());
    }

    public function test_the_cut_is_fixed_once_the_next_stage_has_results(): void
    {
        [$tournament, $stage, $final] = $this->twentySquads();
        $this->playOut($stage);
        $this->post(route('admin.tournaments.stages.generate', [$tournament, $final]));
        $final->matches()->first()->update(['status' => TournamentMatch::STATUS_COMPLETED, 'scored_at' => now()]);

        $this->save($tournament, $stage, ['advance_count' => 16])->assertSessionHasErrors('stage');
        $this->assertSame(0, $stage->fresh()->advance_count);
    }

    public function test_the_shape_of_a_lobby_changes_before_the_draw_and_not_after(): void
    {
        [$tournament, $stage, $final] = $this->twentySquads();

        $this->save($tournament, $final, ['advance_count' => 0, 'match_count' => 5, 'lobby_capacity' => 16]);
        $this->assertSame([5, 16], [$final->fresh()->match_count, $final->fresh()->lobby_capacity]);

        $this->save($tournament, $stage, ['advance_count' => 16, 'match_count' => 9, 'lobby_capacity' => 10]);
        $this->assertSame([2, 20, 16], [$stage->fresh()->match_count, $stage->fresh()->lobby_capacity, $stage->fresh()->advance_count]);
        $this->assertCount(20, $this->active($tournament));
    }

    public function test_it_needs_the_permission_to_edit_the_tournament(): void
    {
        [$tournament, $stage] = $this->twentySquads();
        $this->actingAs($this->userWith(['tournaments.view']));

        $this->save($tournament, $stage, ['advance_count' => 16])->assertForbidden();
    }
}
