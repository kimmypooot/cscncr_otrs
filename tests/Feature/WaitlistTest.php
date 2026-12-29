<?php

namespace Tests\Feature;

use App\Mail\SlotHeld;
use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Models\SlotRequest;
use App\Models\Training;
use App\Services\SlotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\MakesRegistrations;
use Tests\TestCase;

/** Waiting for a slot in a full training, and the slot held for whoever is next. */
class WaitlistTest extends TestCase
{
    use CreatesLegacyTables, CreatesStaffUsers, MakesRegistrations, RefreshDatabase;

    private Training $full;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createSystemSettingsTable();
        $this->createAuditLogTable();
        Mail::fake();
        $this->travelTo('2026-02-01 08:00:00');
        $this->full = $this->training(['slots' => 0]);
    }

    private function as(string $first): string
    {
        $email = mb_strtolower($first) . '@example.ph';
        ParticipantProfile::store($email, ['fname' => $first, 'lname' => 'REYES']);
        ParticipantProfile::setPassword($email, 'Long-enough-1');
        $this->withSession(['participant_email' => $email, 'participant_key' => ParticipantProfile::sessionKey($email)]);

        return $email;
    }

    private function join(string $first): SlotRequest
    {
        $email = $this->as($first);
        $this->post(route('my-trainings.waitlist.join', $this->full))->assertSessionHasNoErrors();

        return SlotRequest::query()->where('email', $email)->firstOrFail();
    }

    private function freeSlots(int $count): void
    {
        $this->full->forceFill(['slots' => $count])->save();
        app(SlotService::class)->move();
    }

    private function registerAs(string $first)
    {
        return $this->post(route('registration.store', $this->full), [
            'fname' => $first, 'lname' => 'Reyes', 'email' => mb_strtolower($first) . '@example.ph', 'gender' => 'Female', 'pwd' => 'No',
            'birthdate' => '1990-01-01', 'civilstatus' => 'Single', 'mobileno' => '09171234567', 'salary_grade' => '18',
            'positiontitle' => 'Officer', 'position_level' => 'Second Level (Rank-and-File)', 'employment_status' => 'Permanent',
            'agency_name' => 'DOH', 'sector' => 'NGA', 'location' => 'DOH', 'civil_servant' => 'CS',
            'radioPersonal' => 'Yes', 'radioCharge' => 'Yes', 'radioCert' => 'Yes', 'signature' => "{$first} Reyes",
        ]);
    }

    public function test_a_full_training_offers_its_waitlist(): void
    {
        $this->get(route('registration.create', $this->full))->assertInertia(fn ($page) => $page
            ->component('public/RegistrationClosed')->where('waitlist', true));
        $this->assertSame($this->full->id, session('registering_for'));

        $this->join('ANA');
        $this->get(route('registration.create', $this->full))->assertInertia(fn ($page) => $page
            ->component('participant/Waitlist')->where('mine', SlotRequest::query()->sole()->id));
        $this->get(route('my-trainings.index'))->assertInertia(fn ($page) => $page->has('slots', 1)->where('slots.0.until', null));
    }

    public function test_joining_needs_an_account_and_a_full_training_open_for_registration(): void
    {
        $this->post(route('my-trainings.waitlist.join', $this->full))->assertRedirect(route('registration.create', $this->full));

        $this->as('ANA');
        foreach ([['slots' => 3], ['slots' => 0, 'deadline' => '2026-01-20'], ['deadline' => '2026-02-20', 'status' => 'Inactive']] as $change) {
            $this->full->forceFill($change)->save();
            $this->post(route('my-trainings.waitlist.join', $this->full))->assertSessionHasErrors('waitlist');
        }
        $this->full->forceFill(['status' => 'Active', 'slots' => 0])->save();
        $this->register($this->full, ['fname' => 'ANA', 'lname' => 'REYES']);
        $this->post(route('my-trainings.waitlist.join', $this->full))->assertSessionHasErrors('waitlist');
        $this->assertSame(0, SlotRequest::query()->count());
    }

    public function test_a_free_slot_is_held_for_whoever_joined_first_and_only_they_can_use_it(): void
    {
        $ana = $this->join('ANA');
        $this->travel(1)->minutes();
        $ben = $this->join('BEN');

        // Free, but not yet offered: a visitor cannot jump the queue.
        $this->full->forceFill(['slots' => 1])->save();
        $this->get(route('trainings.index'))->assertInertia(fn ($page) => $page->where('register.0.slots', 0));
        $this->as('CARLO');
        $this->registerAs('Carlo')->assertSessionHasErrors('training_id');

        app(SlotService::class)->move();
        $this->assertTrue($ana->fresh()->isHeld());
        $this->assertSame('waiting', $ben->fresh()->status);
        $this->assertSame(0, $this->full->fresh()->slots);
        Mail::assertSent(SlotHeld::class, 1);
        Mail::assertSent(SlotHeld::class, fn (SlotHeld $mail) => $mail->hasTo('ana@example.ph') && str_contains($mail->render(), 'held=1'));

        $this->as('BEN');
        $this->registerAs('Ben')->assertSessionHasErrors('training_id');

        $this->as('ANA');
        $this->get(route('registration.create', $this->full))->assertInertia(fn ($page) => $page
            ->component('participant/Register')->where('heldUntil', 'February 2, 2026, 4:01 PM'));
        $this->registerAs('Ana')->assertRedirect(route('registration.confirmed'));
        $this->assertSame('ANA', Participant::query()->sole()->fname);
        $this->assertSame([0, 'registered'], [$this->full->fresh()->slots, $ana->fresh()->status]);
    }

    public function test_a_held_slot_not_used_in_time_goes_to_the_next_person_then_back_to_everybody(): void
    {
        $ana = $this->join('ANA');
        $ben = $this->join('BEN');
        $this->freeSlots(1);

        $this->travel(25)->hours();
        $this->as('ANA');
        $this->registerAs('Ana')->assertSessionHasErrors('training_id');

        // The registration page itself moves the list on, after it is sent.
        app(SlotService::class)->move();
        $this->assertSame(['ended', 'offered'], [$ana->fresh()->status, $ben->fresh()->status]);
        $this->assertSame(0, $this->full->fresh()->slots);

        $this->travel(25)->hours();
        app(SlotService::class)->move();
        app(SlotService::class)->move();
        $this->assertSame(['ended', 1], [$ben->fresh()->status, $this->full->fresh()->slots]);
    }

    public function test_opening_a_page_moves_the_list(): void
    {
        $ana = $this->join('ANA');
        $this->full->forceFill(['slots' => 1])->save();
        $this->travel(2)->minutes();

        $this->get(route('home'));
        $this->assertTrue($ana->fresh()->isHeld());
    }

    public function test_giving_up_a_slot_passes_it_on_and_joining_again_starts_at_the_back(): void
    {
        $ana = $this->join('ANA');
        $ben = $this->join('BEN');
        $this->freeSlots(1);

        $this->as('CARLO');
        $this->delete(route('my-trainings.waitlist.leave', $ana->id))->assertNotFound();
        $this->as('ANA');
        $this->delete(route('my-trainings.waitlist.leave', $ana->id))->assertRedirect(route('my-trainings.index'));
        $this->assertTrue($ben->fresh()->isHeld());
        $this->assertSame(0, $this->full->fresh()->slots);

        // Twice does not free two.
        $this->delete(route('my-trainings.waitlist.leave', $ana->id));
        $this->assertSame(0, $this->full->fresh()->slots);

        $this->travel(1)->minutes();
        $this->join('DINA');
        $this->travel(1)->minutes();
        $this->join('ANA');
        $this->assertSame(['DINA REYES', 'ANA REYES'], SlotRequest::query()->queue($this->full->id)->pluck('name')->all());
    }

    public function test_nothing_is_offered_after_the_deadline_and_the_list_ends_when_the_training_begins(): void
    {
        $ana = $this->join('ANA');
        $this->travelTo('2026-02-22 08:00:00');
        $this->freeSlots(1);
        $this->assertSame(['waiting', 1], [$ana->fresh()->status, $this->full->fresh()->slots]);

        $this->travelTo('2026-03-02 08:00:00');
        app(SlotService::class)->move();
        $this->assertSame('ended', $ana->fresh()->status);
    }

    public function test_a_slot_is_never_held_past_the_start_of_the_training(): void
    {
        $this->full->forceFill(['deadline' => '2026-03-01'])->save();
        $ana = $this->join('ANA');
        $this->travelTo('2026-03-01 04:00:00'); // Noon in Manila, the day before.
        $this->freeSlots(1);
        $this->assertSame('March 2, 2026, 12:00 AM', $ana->fresh()->until());
    }

    public function test_somebody_hrd_registered_by_hand_is_not_offered_a_second_slot(): void
    {
        $ana = $this->join('ANA');
        $this->register($this->full, ['fname' => 'ANA', 'lname' => 'REYES']);
        $this->freeSlots(1);
        $this->assertSame(['registered', 1], [$ana->fresh()->status, $this->full->fresh()->slots]);
        Mail::assertNothingSent();
    }

    public function test_hrd_sees_the_list_and_can_remove_somebody(): void
    {
        $ana = $this->join('ANA');
        $this->freeSlots(1);
        $this->flushSession();

        $this->actingAs($this->hrdAdmin())->get(route('waitlist.index'))->assertInertia(fn ($page) => $page
            ->component('waitlist/Index')
            ->where('trainings.0.people.0.name', 'ANA REYES')
            ->where('trainings.0.people.0.held', true));
        $this->delete(route('waitlist.destroy', $ana))->assertRedirect();
        $this->assertSame(['left', 1], [$ana->fresh()->status, $this->full->fresh()->slots]);
        $this->assertDatabaseHas('audit_log', ['action' => 'SLOT_REQUEST_REMOVED']);
    }
}
