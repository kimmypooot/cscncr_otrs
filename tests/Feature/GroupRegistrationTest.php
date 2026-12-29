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

/** An agency reserving slots for its people, who then register themselves. */
class GroupRegistrationTest extends TestCase
{
    use CreatesLegacyTables, CreatesStaffUsers, MakesRegistrations, RefreshDatabase;

    private Training $course;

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
        $this->course = $this->training(['slots' => 5]);
        $this->as('officer@example.ph', 'MARIA');
    }

    private function as(string $email, string $first): void
    {
        ParticipantProfile::store($email, ['fname' => $first, 'lname' => 'CRUZ', 'agency_name' => 'CITY OF [EVIL](HTTP://EVIL.PH)']);
        ParticipantProfile::setPassword($email, 'Long-enough-1');
        $this->withSession(['participant_email' => $email, 'participant_key' => ParticipantProfile::sessionKey($email)]);
    }

    /** @return array{fname: string, lname: string, email: string} */
    private function person(string $first, ?string $email = null): array
    {
        return ['fname' => $first, 'lname' => 'Peña', 'email' => $email ?? mb_strtolower($first) . '@example.ph'];
    }

    /** @param  array<int, mixed>  $people */
    private function reserve(array $people)
    {
        return $this->post(route('my-trainings.group.store', $this->course), ['people' => $people]);
    }

    public function test_slots_are_held_and_each_person_is_emailed_but_nobody_is_registered(): void
    {
        $this->reserve([$this->person('Ana'), ['fname' => '', 'lname' => '', 'email' => ''], $this->person('Ben')])->assertSessionHasNoErrors();

        $this->assertSame(3, $this->course->fresh()->slots);
        $this->assertSame(0, Participant::query()->count());
        $this->assertSame(['ANA PEÑA', 'BEN PEÑA'], SlotRequest::query()->orderBy('id')->pluck('name')->all());
        Mail::assertSent(SlotHeld::class, 2);
        Mail::assertSent(SlotHeld::class, function (SlotHeld $mail): bool {
            $html = $mail->render();

            // What the officer typed cannot become a link in somebody else's inbox.
            return str_contains($html, 'MARIA CRUZ of CITY OF') && ! str_contains(mb_strtolower($html), 'evil.ph') && str_contains($html, 'held=1');
        });

        $this->get(route('my-trainings.group.create', $this->course))->assertInertia(fn ($page) => $page
            ->component('participant/Group')->where('free', 3)->has('people', 2)
            ->where('people.0.until', 'February 4, 2026, 4:00 PM'));
    }

    public function test_the_person_registers_in_the_held_slot_with_their_own_consent(): void
    {
        $this->course->forceFill(['slots' => 1])->save();
        $this->reserve([$this->person('Ana')]);
        $this->assertSame(0, $this->course->fresh()->slots);

        // From the email, before logging in.
        $this->flushSession();
        $this->get(route('registration.create', ['training' => $this->course, 'held' => 1]))->assertRedirect(route('my-trainings.index'));

        $this->as('ana@example.ph', 'ANA');
        $this->get(route('my-trainings.index'))->assertInertia(fn ($page) => $page->where('slots.0.by', 'MARIA CRUZ'));
        $form = [
            'fname' => 'Ana', 'lname' => 'Cruz', 'email' => 'ana@example.ph', 'gender' => 'Female', 'pwd' => 'No',
            'birthdate' => '1990-01-01', 'civilstatus' => 'Single', 'mobileno' => '09171234567', 'salary_grade' => '18',
            'positiontitle' => 'Officer', 'position_level' => 'Second Level (Rank-and-File)', 'employment_status' => 'Permanent',
            'agency_name' => 'DOH', 'sector' => 'NGA', 'location' => 'DOH', 'civil_servant' => 'CS',
            'radioPersonal' => 'Yes', 'radioCharge' => 'Yes', 'signature' => 'Ana Cruz',
        ];
        $this->post(route('registration.store', $this->course), $form)->assertSessionHasErrors('radioCert');
        $this->post(route('registration.store', $this->course), $form + ['radioCert' => 'Yes'])->assertRedirect(route('registration.confirmed'));
        $this->assertSame('ana@example.ph', Participant::query()->sole()->email);
        $this->assertSame(0, $this->course->fresh()->slots);

        $this->as('officer@example.ph', 'MARIA');
        $this->get(route('my-trainings.group.create', $this->course))->assertInertia(fn ($page) => $page->where('people.0.status', 'registered'));
    }

    public function test_slots_not_used_in_time_are_released_and_never_held_past_the_closing_date(): void
    {
        $this->travelTo('2026-02-19 08:00:00');
        $this->reserve([$this->person('Ana')]);
        $this->assertSame('February 20, 2026, 11:59 PM', SlotRequest::query()->sole()->until());

        $this->travelTo('2026-02-20 16:00:00');
        app(SlotService::class)->move();
        $this->assertSame(['ended', 5], [SlotRequest::query()->sole()->status, $this->course->fresh()->slots]);
    }

    public function test_all_or_none_are_reserved(): void
    {
        $this->reserve([])->assertSessionHasErrors('people');
        $this->reserve([$this->person('Ana'), $this->person('Ben', 'ana@example.ph')])->assertSessionHasErrors('people.0.email');
        $this->reserve([$this->person('Ana'), $this->person('http://evil.ph')])->assertSessionHasErrors('people.1.fname');
        $this->reserve(array_map(fn (int $i): array => $this->person('Ana', "a{$i}@example.ph"), range(1, 6)))->assertSessionHasErrors('people');

        $this->register($this->course, ['fname' => 'BEN', 'lname' => 'PEÑA']);
        $this->reserve([$this->person('Ana'), $this->person('Ben')])->assertSessionHasErrors('people.1.email');

        $this->assertSame([0, 5], [SlotRequest::query()->count(), $this->course->fresh()->slots]);
        Mail::assertNothingSent();
    }

    public function test_one_account_cannot_hold_more_than_twenty(): void
    {
        $this->course->forceFill(['slots' => 100])->save();
        $people = fn (int $from, int $to): array => array_map(fn (int $i): array => ['fname' => 'Ana', 'lname' => str_repeat('A', $i), 'email' => "a{$i}@example.ph"], range($from, $to));

        $this->reserve($people(1, 21))->assertSessionHasErrors('people');
        $this->reserve($people(1, 15))->assertSessionHasNoErrors();
        $this->reserve($people(16, 21))->assertSessionHasErrors('people');
        $this->assertSame(85, $this->course->fresh()->slots);
    }

    public function test_a_group_cannot_go_ahead_of_the_waitlist(): void
    {
        SlotRequest::query()->create(['training_id' => $this->course->id, 'email' => 'x@example.ph', 'name' => 'X', 'status' => 'waiting', 'queued_at' => now()]);
        $this->reserve([$this->person('Ana')])->assertSessionHasErrors('people');
    }

    public function test_only_whoever_reserved_a_slot_or_the_person_can_release_it(): void
    {
        $this->reserve([$this->person('Ana')]);
        $slot = SlotRequest::query()->sole();

        $this->as('other@example.ph', 'OTHER');
        $this->delete(route('my-trainings.group.destroy', $slot->id))->assertNotFound();
        $this->get(route('my-trainings.group.create', $this->course))->assertInertia(fn ($page) => $page->has('people', 0));

        $this->as('officer@example.ph', 'MARIA');
        $this->delete(route('my-trainings.group.destroy', $slot->id))->assertRedirect();
        $this->assertSame(['left', 5], [$slot->fresh()->status, $this->course->fresh()->slots]);
    }

    public function test_it_needs_an_account(): void
    {
        $this->flushSession();
        $this->get(route('my-trainings.group.create', $this->course))->assertRedirect(route('my-trainings.index'));
        $this->reserve([$this->person('Ana')])->assertRedirect(route('my-trainings.index'));
        $this->assertSame(0, SlotRequest::query()->count());
    }
}
