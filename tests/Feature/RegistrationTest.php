<?php

namespace Tests\Feature;

use App\Mail\RegistrationReceived;
use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Models\Training;
use App\Services\RegistrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesLegacyTables;
use Tests\TestCase;

/**
 * Public training registration.
 *
 * This is the first write path in otrs_v2 that touches production-shaped
 * participant data, so the tests concentrate on the things that would be
 * expensive to get wrong: that a slot cannot be oversold, that the programme
 * written is the one in the URL rather than one named in the body, that
 * consent is genuinely required, and that a failed confirmation email never
 * undoes a registration.
 */
class RegistrationTest extends TestCase
{
    use CreatesLegacyTables;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createAuditLogTable();
    }

    /** Registering needs an account, so each payload is posted from the account of its email address. */
    public function post($uri, array $data = [], array $headers = [])
    {
        if (isset($data['email'])) {
            $this->signIn(mb_strtolower($data['email']));
        }

        return parent::post($uri, $data, $headers);
    }

    private function signIn(string $email): void
    {
        if (ParticipantProfile::valuesFor($email) === []) {
            ParticipantProfile::store($email, ['pwd' => 'No']);
        }
        $this->withSession(['participant_email' => $email]);
    }

    public function test_registering_needs_an_account_and_uses_its_name_and_email(): void
    {
        $training = $this->makeTraining();
        $url = "/trainings/{$training->id}/register";

        $this->get($url)->assertRedirect(route('my-trainings.index'));
        $this->get(route('my-trainings.login'))->assertInertia(fn ($page) => $page->where('registeringFor', $training->name));
        parent::post($url, $this->validPayload())->assertRedirect($url);
        $this->assertSame(0, Participant::query()->count());

        // Confirming an email address is not yet an account.
        $this->withSession(['participant_email' => 'ana@example.ph']);
        parent::post($url, $this->validPayload())->assertRedirect($url);
        $this->assertSame(0, Participant::query()->count());

        ParticipantProfile::store('ana@example.ph', ['fname' => 'ANA', 'lname' => 'REYES']);
        parent::post($url, $this->validPayload())->assertRedirect('/registration/confirmed');
        $p = Participant::query()->sole();
        $this->assertSame(['ANA', 'REYES', 'ana@example.ph'], [$p->fname, $p->lname, $p->email]);
        $this->get('/registration/confirmed')->assertInertia(fn ($page) => $page
            ->where('registration.id', $p->id)
            ->where('registration.googleCalendar', fn (string $link): bool => str_contains($link, $training->start_date->format('Ymd') . '%2F')));
    }

    public function test_the_limit_is_for_each_account_not_for_everyone_in_the_office(): void
    {
        $training = $this->makeTraining(['slots' => 50]);
        $url = "/trainings/{$training->id}/register";

        foreach (range(1, 12) as $i) {
            $this->post($url, $this->validPayload(['email' => "person{$i}@example.ph", 'lname' => 'Santos' . chr(96 + $i)]))->assertRedirect('/registration/confirmed');
        }
        $this->assertSame(12, Participant::query()->count());

        foreach (range(1, 9) as $i) {
            $this->post($url, $this->validPayload(['email' => 'person1@example.ph']));
        }
        $this->post($url, $this->validPayload(['email' => 'person1@example.ph']))
            ->assertSessionHasErrors(['training_id' => 'Too many registration attempts. Try again in a few minutes.']);
        $this->post($url, $this->validPayload(['email' => 'person13@example.ph', 'lname' => 'Reyes']))->assertRedirect('/registration/confirmed');
    }

    private function makeTraining(array $overrides = []): Training
    {
        return Training::forceCreate(array_merge([
            'name'        => 'Records Management Course',
            'start_date'  => now()->addMonth()->toDateString(),
            'end_date'    => now()->addMonth()->addDays(2)->toDateString(),
            'deadline'    => now()->addWeeks(2)->toDateString(),
            'location'    => 'Webinar Format',
            'fee'         => '3,200',
            'mode'        => 'Online',
            'status_trng' => Training::CYCLE_ONGOING_REGISTRATION,
            'target'      => 'Records officers',
            'level'       => 'Technical',
            'slots'       => 5,
            'description' => 'Managing public records.',
            'status'      => 'Active',
        ], $overrides));
    }

    /** @return array<string,mixed> */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'fname'             => 'Juan',
            'mname'             => 'Dela',
            'lname'             => 'Santos',
            'email'             => 'JUAN.SANTOS@example.gov.ph',
            'gender'            => 'Male',
            'pwd'               => 'No',
            'birthdate'         => now('Asia/Manila')->subYears(34)->toDateString(),
            'civilstatus'       => 'Single',
            'mobileno'          => '09171234567',
            'salary_grade'      => '18',
            'positiontitle'     => 'Administrative Officer',
            'position_level'    => 'Second Level (Rank-and-File)',
            'employment_status' => 'Permanent',
            'agency_name'       => 'Department of Health',
            'agency_unit'       => 'Records Section',
            'sector'            => 'NGA',
            'location'          => 'DOH',
            'civil_servant'     => 'CS',
            'radioPersonal'     => 'Yes',
            'radioCharge'       => 'Yes',
            'radioCert'         => 'Yes',
            'signature'         => ($overrides['fname'] ?? 'Juan') . ' ' . ($overrides['lname'] ?? 'Santos'),
        ], $overrides);
    }

    // =====================================================================
    // THE HAPPY PATH, AND HOW THE ROW IS SHAPED
    // =====================================================================

    public function test_a_registration_is_recorded_and_the_slot_reserved(): void
    {
        $training = $this->makeTraining(['slots' => 5]);

        $this->post("/trainings/{$training->id}/register", $this->validPayload())
            ->assertRedirect('/registration/confirmed');

        $this->assertSame(1, Participant::query()->count());
        $this->assertSame(4, $training->fresh()->slots);
    }

    /** A free training must not be told to pay. */
    public function test_the_confirmation_knows_a_free_training(): void
    {
        $training = $this->makeTraining(['fee' => '0']);

        $this->post("/trainings/{$training->id}/register", $this->validPayload())->assertSessionHas('registration.free', true);
    }

    public function test_the_registration_time_is_manila_time(): void
    {
        $training = $this->makeTraining(['start_date' => '2027-03-01', 'end_date' => '2027-03-03', 'deadline' => '2027-02-20']);
        $this->travelTo('2027-01-31 23:30:00'); // UTC: already February 1 in Manila.

        $this->post("/trainings/{$training->id}/register", $this->validPayload());

        $this->assertSame('2027-02-01 07:30:00', Participant::query()->sole()->timereg);
    }

    public function test_names_are_stored_uppercase_and_the_email_lowercase(): void
    {
        $training = $this->makeTraining();

        $this->post("/trainings/{$training->id}/register", $this->validPayload());

        $p = Participant::query()->sole();
        $this->assertSame('JUAN', $p->fname);
        $this->assertSame('SANTOS', $p->lname);
        $this->assertSame('juan.santos@example.gov.ph', $p->email);
    }

    public function test_the_middle_name_is_stored_as_a_single_initial(): void
    {
        $training = $this->makeTraining();

        $this->post("/trainings/{$training->id}/register", $this->validPayload(['mname' => 'dela cruz']));

        $this->assertSame('D.', Participant::query()->sole()->mname);
    }

    public function test_a_new_registration_starts_pending_and_not_completed(): void
    {
        $training = $this->makeTraining();

        $this->post("/trainings/{$training->id}/register", $this->validPayload());

        $p = Participant::query()->sole();
        $this->assertSame('Pending', $p->status);
        $this->assertSame('Not Completed', $p->status_training);
    }

    public function test_the_columns_with_no_database_default_are_written(): void
    {
        // Under Laravel's strict session these would otherwise fail the insert,
        // because the server's own sql_mode is not strict but Laravel's is.
        $training = $this->makeTraining();

        $this->post("/trainings/{$training->id}/register", $this->validPayload());

        $p = Participant::query()->sole();
        foreach (['orno', 'ordate', 'collecting_officer', 'remarks', 'proof_file',
            'day1_status', 'day5_status', 'day1_file', 'day5_file', 'cert_file'] as $column) {
            $this->assertSame('', $p->{$column}, "{$column} should be written as an empty string");
        }
    }

    public function test_the_stored_date_string_matches_the_legacy_format(): void
    {
        $training = $this->makeTraining([
            'start_date' => '2026-08-26',
            'end_date'   => '2026-08-28',
        ]);

        $this->post("/trainings/{$training->id}/register", $this->validPayload());

        $this->assertSame('August 26-28, 2026', Participant::query()->sole()->date_training);
    }

    public function test_the_legacy_date_format_covers_its_three_shapes(): void
    {
        $this->assertSame('August 26, 2026', RegistrationService::formatTrainingDate('2026-08-26', '2026-08-26'));
        $this->assertSame('August 26-28, 2026', RegistrationService::formatTrainingDate('2026-08-26', '2026-08-28'));
        $this->assertSame(
            'August 26, 2026 - September 02, 2026',
            RegistrationService::formatTrainingDate('2026-08-26', '2026-09-02'),
        );
        $this->assertSame('TBA', RegistrationService::formatTrainingDate(null, null));
    }

    // =====================================================================
    // CAPACITY
    // =====================================================================

    public function test_a_programme_with_no_slots_refuses_registration(): void
    {
        $training = $this->makeTraining(['slots' => 0]);

        $this->post("/trainings/{$training->id}/register", $this->validPayload())
            ->assertSessionHasErrors('training_id');

        $this->assertSame(0, Participant::query()->count());
        $this->assertSame(0, $training->fresh()->slots);
    }

    /** Management's override: open past the deadline, through the start date, then closed. */
    public function test_late_registration_is_accepted_until_the_start_date_when_allowed(): void
    {
        $training = $this->makeTraining(['deadline' => '2027-02-22', 'start_date' => '2027-03-01', 'end_date' => '2027-03-02', 'slots' => 5, 'allow_late_registration' => true]);
        $url = "/trainings/{$training->id}/register";

        $this->travelTo('2027-02-20 04:00:00');
        $this->assertFalse($training->acceptsLateRegistration());

        $this->travelTo('2027-03-01 15:59:00');
        $this->assertTrue($training->acceptsLateRegistration());
        $this->assertSame([], $training->publishingBlockers());
        $this->post($url, $this->validPayload())->assertSessionHasNoErrors();

        $this->travelTo('2027-03-01 16:00:00');
        $this->assertTrue($training->registrationClosed());
        $this->post($url, $this->validPayload(['fname' => 'Late', 'email' => 'late@example.ph']))->assertSessionHasErrors('training_id');

        $this->assertSame(1, Participant::query()->count());
        $this->assertSame(4, $training->fresh()->slots);
    }

    /** Open through the deadline date in Manila (UTC+8), refused from the next midnight there. */
    public function test_registration_closes_after_the_deadline_day_not_on_it(): void
    {
        $training = $this->makeTraining(['deadline' => '2027-02-20', 'start_date' => '2027-03-01', 'end_date' => '2027-03-02', 'slots' => 5]);
        $url = "/trainings/{$training->id}/register";

        $this->travelTo('2027-02-20 15:59:00');
        $this->assertSame(0, $training->daysUntilDeadline());
        $this->assertSame([], $training->publishingBlockers());
        $this->post($url, $this->validPayload())->assertSessionHasNoErrors();

        $this->travelTo('2027-02-20 16:00:00');
        $this->assertNull($training->daysUntilDeadline());
        $this->post($url, $this->validPayload(['fname' => 'Late', 'email' => 'late@example.ph']))->assertSessionHasErrors('training_id');

        $this->assertSame(1, Participant::query()->count());
        $this->assertSame(4, $training->fresh()->slots);
    }

    public function test_slots_can_never_be_driven_below_zero(): void
    {
        $training = $this->makeTraining(['slots' => 1]);

        // Same programme, two different people, one slot.
        $this->post("/trainings/{$training->id}/register", $this->validPayload());
        $this->post("/trainings/{$training->id}/register", $this->validPayload([
            'fname' => 'Maria', 'lname' => 'Reyes', 'email' => 'maria@example.gov.ph',
        ]));

        $this->assertSame(1, Participant::query()->count());
        $this->assertSame(0, $training->fresh()->slots);
    }

    public function test_a_refused_registration_does_not_consume_a_slot(): void
    {
        $training = $this->makeTraining(['slots' => 3]);

        // Rejected on consent, after the programme is resolved.
        $this->post("/trainings/{$training->id}/register", $this->validPayload(['radioCert' => '']));

        $this->assertSame(3, $training->fresh()->slots);
        $this->assertSame(0, Participant::query()->count());
    }

    // =====================================================================
    // DUPLICATES
    // =====================================================================

    public function test_the_same_person_cannot_register_twice_for_one_programme(): void
    {
        $training = $this->makeTraining(['slots' => 5]);

        $this->post("/trainings/{$training->id}/register", $this->validPayload());
        $this->post("/trainings/{$training->id}/register", $this->validPayload())
            ->assertSessionHasErrors('training_id');

        $this->assertSame(1, Participant::query()->count());
        // The refused attempt must not have taken a second slot.
        $this->assertSame(4, $training->fresh()->slots);
    }

    public function test_the_same_person_may_register_for_a_different_programme(): void
    {
        $first  = $this->makeTraining(['name' => 'Records Management Course']);
        $second = $this->makeTraining(['name' => 'Basic Leadership Course']);

        $this->post("/trainings/{$first->id}/register", $this->validPayload());
        $this->post("/trainings/{$second->id}/register", $this->validPayload());

        $this->assertSame(2, Participant::query()->count());
    }

    // =====================================================================
    // WHICH PROGRAMME GETS WRITTEN
    // =====================================================================

    public function test_the_programme_comes_from_the_url_not_the_body(): void
    {
        // The load-bearing property of the legacy service: a tampered body must
        // not be able to redirect a registration to another programme.
        $target = $this->makeTraining(['name' => 'Records Management Course']);
        $other  = $this->makeTraining(['name' => 'Executive Leadership Programme']);

        $this->post("/trainings/{$target->id}/register", $this->validPayload([
            'training_id' => $other->id,
            'training'    => $other->name,
        ]));

        $this->assertSame('Records Management Course', Participant::query()->sole()->training);
        $this->assertSame(4, $target->fresh()->slots);
        $this->assertSame(5, $other->fresh()->slots);
    }

    public function test_an_unpublished_programme_cannot_be_registered_for(): void
    {
        $training = $this->makeTraining(['status' => 'Inactive']);

        $this->post("/trainings/{$training->id}/register", $this->validPayload())
            ->assertSessionHasErrors('training_id');

        $this->assertSame(0, Participant::query()->count());
    }

    public function test_the_form_for_an_unpublished_programme_is_not_served(): void
    {
        $training = $this->makeTraining(['status' => 'Inactive']);

        $this->get("/trainings/{$training->id}/register")->assertNotFound();
    }

    public function test_the_form_is_served_for_a_published_programme(): void
    {
        $training = $this->makeTraining();
        $this->signIn('juan@example.ph');

        $this->get("/trainings/{$training->id}/register")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('participant/Register')
                ->where('training.id', $training->id)
                ->has('options.locations'));
    }

    // =====================================================================
    // VALIDATION
    // =====================================================================

    public function test_all_three_consents_are_required(): void
    {
        $training = $this->makeTraining();

        foreach (['radioPersonal', 'radioCharge', 'radioCert'] as $consent) {
            $this->post("/trainings/{$training->id}/register", $this->validPayload([$consent => '']))
                ->assertSessionHasErrors($consent);
        }

        $this->assertSame(0, Participant::query()->count());
    }

    public function test_the_participant_signs_with_their_own_full_name(): void
    {
        $url = "/trainings/{$this->makeTraining()->id}/register";

        foreach (['', 'x', 'Juan', 'Maria Santos', ['Juan Santos']] as $bad) {
            $this->post($url, $this->validPayload(['signature' => $bad]))->assertSessionHasErrors('signature');
        }
        $this->assertSame(0, Participant::query()->count());

        $this->post($url, $this->validPayload(['signature' => ' juan  dela cruz SANTOS ']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('audit_log', ['action' => 'REGISTRATION_SIGNED', 'detail' => 'Read and agreed, signed as: JUAN  DELA CRUZ SANTOS']);
        $this->assertSame(1, Participant::query()->count());
    }

    public function test_position_and_agency_may_be_left_blank(): void
    {
        $training = $this->makeTraining();

        $this->post("/trainings/{$training->id}/register", $this->validPayload(['positiontitle' => '', 'agency_name' => '', 'employment_status' => 'Others']))
            ->assertSessionHasNoErrors();
        $this->assertSame(['', ''], array_values(Participant::query()->sole()->only(['positiontitle', 'agency_name'])));
    }

    public function test_the_mobile_number_must_be_eleven_digits_from_09(): void
    {
        $training = $this->makeTraining();

        foreach (['12345', '0917123456', '+639171234567', '08171234567'] as $bad) {
            $this->post("/trainings/{$training->id}/register", $this->validPayload(['mobileno' => $bad]))
                ->assertSessionHasErrors('mobileno');
        }
    }

    public function test_the_salary_grade_accepts_one_to_thirty_three_or_na(): void
    {
        $training = $this->makeTraining();

        $this->post("/trainings/{$training->id}/register", $this->validPayload(['salary_grade' => '34']))
            ->assertSessionHasErrors('salary_grade');
        $this->post("/trainings/{$training->id}/register", $this->validPayload(['salary_grade' => '0']))
            ->assertSessionHasErrors('salary_grade');
        $this->post("/trainings/{$training->id}/register", $this->validPayload([
            'salary_grade' => 'N/A', 'sector' => 'Non-Civil Servants',
            'position_level' => 'Others', 'civil_servant' => 'Non-CS',
        ]))->assertSessionHasNoErrors();
    }

    public function test_the_date_of_birth_gives_the_age_and_must_be_eighteen_to_ninety_nine(): void
    {
        $training = $this->makeTraining();

        $today = now('Asia/Manila')->startOfDay();
        $bad = [$today->copy()->subYears(18)->addDay()->toDateString(), $today->copy()->subYears(100)->toDateString(), '', '1990-02-30', 'x'];

        foreach ($bad as $date) {
            $this->post("/trainings/{$training->id}/register", $this->validPayload(['birthdate' => $date]))
                ->assertSessionHasErrors('birthdate');
        }

        // The day before a 35th birthday is still 34, and a submitted age is ignored.
        $this->post("/trainings/{$training->id}/register", $this->validPayload([
            'birthdate' => $today->copy()->subYears(35)->addDay()->toDateString(), 'age' => 99,
        ]))->assertSessionHasNoErrors();
        $this->assertSame(34, Participant::query()->sole()->age);
    }

    public function test_closed_vocabularies_are_enforced(): void
    {
        $training = $this->makeTraining();

        $this->post("/trainings/{$training->id}/register", $this->validPayload(['sector' => 'Martian']))
            ->assertSessionHasErrors('sector');
        $this->post("/trainings/{$training->id}/register", $this->validPayload(['location' => 'ATLANTIS']))
            ->assertSessionHasErrors('location');
        $this->post("/trainings/{$training->id}/register", $this->validPayload(['gender' => 'Unspecified']))
            ->assertSessionHasErrors('gender');
    }

    public function test_an_over_long_name_is_a_field_error_not_a_database_error(): void
    {
        // The column is varchar(64) and Laravel runs strict, so without this
        // rule the insert would raise a 500 instead of a form message.
        $training = $this->makeTraining();

        $this->post("/trainings/{$training->id}/register", $this->validPayload([
            'fname' => str_repeat('A', 65),
        ]))->assertSessionHasErrors('fname');
    }

    // =====================================================================
    // LATIN1 HANDLING
    // =====================================================================

    public function test_typographic_characters_are_folded_rather_than_rejected(): void
    {
        $training = $this->makeTraining();

        $this->post("/trainings/{$training->id}/register", $this->validPayload([
            'positiontitle' => "Director\u{2019}s Aide \u{2013} Records",
        ]))->assertSessionHasNoErrors();

        $this->assertSame("DIRECTOR'S AIDE - RECORDS", Participant::query()->sole()->positiontitle);
    }

    public function test_a_name_with_enye_is_accepted(): void
    {
        // Representable in latin1, and common in Filipino names.
        $training = $this->makeTraining();

        $this->post("/trainings/{$training->id}/register", $this->validPayload(['lname' => 'Niño']))
            ->assertSessionHasNoErrors();

        $this->assertSame('NIÑO', Participant::query()->sole()->lname);
    }

    public function test_a_character_that_cannot_be_stored_is_rejected_with_a_message(): void
    {
        $training = $this->makeTraining();

        $this->post("/trainings/{$training->id}/register", $this->validPayload([
            'agency_name' => "Department of \u{4E2D}\u{6587}",
        ]))->assertSessionHasErrors('agency_name');
    }

    // =====================================================================
    // EMAIL
    // =====================================================================

    public function test_the_confirmation_is_sent_to_the_registrant(): void
    {
        $training = $this->makeTraining();

        $this->post("/trainings/{$training->id}/register", $this->validPayload());

        Mail::assertSent(RegistrationReceived::class, fn ($mail) => $mail->hasTo('juan.santos@example.gov.ph'));
    }

    public function test_a_failed_confirmation_email_does_not_undo_the_registration(): void
    {
        $training = $this->makeTraining(['slots' => 5]);

        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP unavailable'));

        $this->post("/trainings/{$training->id}/register", $this->validPayload())
            ->assertRedirect('/registration/confirmed');

        // The row and the reserved slot must both survive.
        $this->assertSame(1, Participant::query()->count());
        $this->assertSame(4, $training->fresh()->slots);
    }

    // =====================================================================
    // CONFIRMATION PAGE
    // =====================================================================

    public function test_the_confirmation_email_renders(): void
    {
        // Mail::fake() never renders the template, so without this a broken
        // Blade or a missing config key would only surface on a real send —
        // i.e. in front of a participant.
        $training = $this->makeTraining();
        $this->post("/trainings/{$training->id}/register", $this->validPayload());

        $mailable = new RegistrationReceived(Participant::query()->sole());
        $rendered = $mailable->render();

        $this->assertStringContainsString('Registration received', $rendered);
        $this->assertStringContainsString('Records Management Course', $rendered);
        $this->assertStringContainsString('0662 1002 18', $rendered);
        $this->assertStringContainsString('SANTOS', $rendered);
    }

    public function test_the_confirmation_email_subject_names_the_programme(): void
    {
        $training = $this->makeTraining();
        $this->post("/trainings/{$training->id}/register", $this->validPayload());

        $mailable = new RegistrationReceived(Participant::query()->sole());

        $this->assertSame(
            'Records Management Course — registration received',
            $mailable->envelope()->subject,
        );
    }

    public function test_the_confirmation_page_discloses_nothing_without_its_flash(): void
    {
        $this->get('/registration/confirmed')->assertRedirect(route('my-trainings.index'));
        $this->signIn('juan@example.ph');
        $this->get('/registration/confirmed')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('participant/RegistrationConfirmed')
                ->where('registration', null));
    }
}
