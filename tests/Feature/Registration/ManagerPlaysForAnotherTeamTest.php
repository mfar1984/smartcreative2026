<?php

namespace Tests\Feature\Registration;

use App\Models\Event;
use App\Models\EventAttendance;
use App\Models\EventParticipant;
use App\Models\EventParticipantChange;
use App\Models\EventRegistration;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\ParticipantOptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A squad's player does not turn up and another squad's manager takes the place.
 *
 * Managing is not playing, so the manager keeps their own entry and is checked in
 * separately on each one.
 */
class ManagerPlaysForAnotherTeamTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    private EventParticipant $absent;

    private EventParticipant $manager;

    private User $counter;

    protected function setUp(): void
    {
        parent::setUp();

        $this->event = Event::create([
            'slug' => 'event-' . uniqid(),
            'title' => 'Kejohanan Sibu',
            'category' => 'Community',
            'starts_at' => now()->addWeek()->toDateString(),
            'ends_at' => now()->addWeek()->toDateString(),
            'status' => Event::STATUS_OPEN,
            'registration_mode' => Event::MODE_MANAGER,
            'fee' => null,
            'seats_total' => 100,
            'min_players' => 1,
            'max_players' => 5,
        ]);

        $a = $this->entry('Pasukan A');
        $this->person($a, ParticipantOptions::ROLE_MANAGER, 'Manager A', '800101010001');
        $this->absent = $this->person($a, ParticipantOptions::ROLE_PLAYER, 'Tidak Hadir', '900101010001');

        $b = $this->entry('Pasukan B');
        $this->manager = $this->person($b, ParticipantOptions::ROLE_MANAGER, 'Manager B', '800202020002');
        $this->person($b, ParticipantOptions::ROLE_PLAYER, 'Pemain B', '900202020002');

        $this->counter = $this->counterStaff();
    }

    private function entry(string $team): EventRegistration
    {
        return EventRegistration::create([
            'event_id' => $this->event->id,
            'reference' => EventRegistration::nextReference(),
            'team_name' => $team,
            'mode' => $this->event->registration_mode,
            'status' => EventRegistration::STATUS_PENDING,
            'payment_status' => EventRegistration::PAYMENT_UNPAID,
            'registration_fee' => 0,
            'addons_total' => 0,
            'amount' => 0,
            'amount_paid' => 0,
        ]);
    }

    private function person(EventRegistration $entry, string $role, string $name, string $card): EventParticipant
    {
        return EventParticipant::create([
            'event_registration_id' => $entry->id,
            'role' => $role,
            'full_name' => $name,
            'ic_number' => $card,
            'address_line_1' => '2 Jalan Lama',
            'city' => 'Sibu',
            'state' => 'Sarawak',
            'country' => 'Malaysia',
            'phone' => '0145550001',
            'email' => uniqid() . '@example.test',
            'gender' => 'male',
            'race' => 'malay',
        ]);
    }

    private function counterStaff(): User
    {
        $role = Role::create(['name' => 'Kaunter', 'slug' => 'kaunter-' . uniqid(), 'is_active' => true]);

        foreach (['admin.access', 'attendance.view', 'attendance.update', 'participants.view', 'participants.update'] as $slug) {
            $role->permissions()->attach(
                Permission::firstOrCreate(['slug' => $slug], ['name' => $slug, 'group' => 'Event', 'module' => 'Participants', 'action' => 'view', 'sort_order' => 1])->id
            );
        }

        return User::create([
            'name' => 'Kaunter',
            'username' => 'kaunter-' . uniqid(),
            'email' => uniqid() . '@example.test',
            'password' => 'secret-password',
            'role_id' => $role->id,
            'is_active' => true,
        ]);
    }

    private function checkIn(EventParticipant $person): void
    {
        $this->actingAs($this->counter)
            ->post(route('admin.event.attendance.check-in', $person), ['ic_verified' => 1])
            ->assertSessionHasNoErrors();
    }

    private function handOver(EventParticipant $place, EventParticipant $to, bool $confirm = true)
    {
        return $this->actingAs($this->counter)
            ->put(route('admin.event.attendance.swap', $place), array_filter([
                '_swap_for' => $place->id,
                'full_name' => $to->full_name,
                'ic_number' => $to->ic_number,
                'phone' => '0145550003',
                'confirm_transfer' => $confirm ? 1 : null,
            ]));
    }

    public function test_the_counter_is_asked_before_a_manager_is_put_on_another_team(): void
    {
        $this->handOver($this->absent, $this->manager, confirm: false)
            ->assertSessionHasErrors('confirm_transfer')
            ->assertSessionDoesntHaveErrors('ic_number');

        $this->assertSame('Tidak Hadir', $this->absent->fresh()->full_name);

        $this->get(route('admin.event.attendance', ['registration' => $this->absent->event_registration_id]))
            ->assertOk()
            ->assertSee('Yes, have them play here.')
            ->assertSee('it loses no player');
    }

    public function test_a_manager_already_checked_in_can_play_for_another_team_and_be_checked_in_there(): void
    {
        $this->checkIn($this->manager);

        $this->handOver($this->absent, $this->manager)->assertSessionHasNoErrors();

        $place = $this->absent->fresh();
        $this->assertSame('Manager B', $place->full_name);
        $this->assertSame(ParticipantOptions::ROLE_PLAYER, $place->role);

        // Still managing their own team, with that arrival intact.
        $manager = $this->manager->fresh();
        $this->assertTrue($manager->isManager());
        $this->assertNotNull($manager->attendance);

        $this->checkIn($place);
        $this->assertSame(2, EventAttendance::count());

        $change = EventParticipantChange::sole();
        $this->assertTrue($change->isTransfer());
        $this->assertSame('Pasukan B', $change->fromLabel());
        $this->assertSame('Tidak Hadir', $change->previous_name);
    }

    public function test_a_manager_who_plays_stops_playing_for_their_own_team(): void
    {
        $this->manager->update(['also_plays' => true]);

        $this->handOver($this->absent, $this->manager)->assertSessionHasNoErrors();

        $this->assertTrue($this->manager->fresh()->isManager());
        $this->assertFalse($this->manager->fresh()->isPlaying());
        $this->assertSame('Manager B', $this->absent->fresh()->full_name);
    }

    public function test_a_manager_who_plays_and_has_checked_in_is_refused(): void
    {
        $this->manager->update(['also_plays' => true]);
        $this->checkIn($this->manager);

        $this->handOver($this->absent, $this->manager)->assertSessionHasErrors('ic_number');

        $this->assertSame('Tidak Hadir', $this->absent->fresh()->full_name);
    }

    public function test_a_manager_cannot_be_put_on_their_own_entry_twice(): void
    {
        $own = $this->absent->registration->participants()->where('role', ParticipantOptions::ROLE_MANAGER)->sole();

        $this->handOver($this->absent, $own)->assertSessionHasErrors('ic_number');
    }

    public function test_a_lent_manager_cannot_play_for_two_teams(): void
    {
        $this->handOver($this->absent, $this->manager)->assertSessionHasNoErrors();

        $c = $this->entry('Pasukan C');
        $place = $this->person($c, ParticipantOptions::ROLE_PLAYER, 'Pemain C', '900303030003');

        $this->handOver($place, $this->manager)->assertSessionHasNoErrors();

        // Moved out of team A rather than copied from team B again.
        $this->assertNull($this->absent->fresh());
        $this->assertSame(
            1,
            EventParticipant::where('ic_number', $this->manager->ic_number)->playing()->count(),
        );
    }

    public function test_an_ordinary_player_still_moves_and_leaves_their_team(): void
    {
        $player = EventParticipant::where('full_name', 'Pemain B')->sole();

        $this->handOver($this->absent, $player)->assertSessionHasNoErrors();

        $this->assertNull($player->fresh());
        $this->assertSame('Pemain B', $this->absent->fresh()->full_name);
    }

    public function test_the_managers_details_can_still_be_corrected_afterwards(): void
    {
        $this->handOver($this->absent, $this->manager)->assertSessionHasNoErrors();

        $this->put(route('admin.event.participants.person.update', [$this->manager->event_registration_id, $this->manager]), [
            'full_name' => 'Manager B Betul',
            'ic_number' => $this->manager->ic_number,
            'address_line_1' => '2 Jalan Lama',
            'city' => 'Sibu',
            'state' => 'Sarawak',
            'country' => 'Malaysia',
            'phone' => '0145550001',
            'email' => 'betul@example.test',
            'gender' => 'male',
            'race' => 'malay',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Manager B Betul', $this->manager->fresh()->full_name);
    }
}
