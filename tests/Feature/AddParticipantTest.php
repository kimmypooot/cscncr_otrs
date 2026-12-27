<?php

namespace Tests\Feature;

use App\Mail\ParticipantUpdate;
use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Models\Training;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

/** Staff adding a participant by hand. */
class AddParticipantTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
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
            'age'               => 34,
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
        ], $overrides);
    }

    public function test_an_anonymous_visitor_cannot_add_anyone(): void
    {
        $training = $this->makeTraining();

        $this->get("/admin/trainings/{$training->id}/participants/create")->assertRedirect('/login');
        $this->post("/admin/trainings/{$training->id}/participants", $this->validPayload())->assertRedirect('/login');
        $this->assertSame(0, Participant::query()->count());
    }

    public function test_staff_can_add_to_an_unpublished_training_after_its_deadline(): void
    {
        $training = $this->makeTraining(['status' => 'Inactive', 'deadline' => now()->subWeek()->toDateString()]);

        $this->actingAs($this->hrdAdmin())
            ->post("/admin/trainings/{$training->id}/participants", $this->validPayload([
                'salary_grade' => '', 'position_level' => '', 'employment_status' => '',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect("/admin/trainings/{$training->id}/participants");

        $p = Participant::query()->sole();
        $this->assertSame(['DOH', 'Pending', ''], [$p->location, $p->status, $p->position_level]);
        $this->assertSame(4, $training->fresh()->slots);
        $this->assertSame('PARTICIPANT_ADDED', DB::table('audit_log')->value('action'));
        Mail::assertSentCount(1);
        Mail::assertSent(ParticipantUpdate::class, function (ParticipantUpdate $mail): bool {
            $mail->assertSeeInHtml('Records Management Course')->assertSeeInHtml('Set your password')->assertSeeInHtml(route('my-trainings.forgot'));

            return $mail->hasTo('juan.santos@example.gov.ph');
        });
    }

    public function test_someone_with_a_password_is_sent_to_my_trainings(): void
    {
        ParticipantProfile::setPassword('juan.santos@example.gov.ph', 'a-sufficiently-long-password');

        $this->actingAs($this->hrdAdmin())
            ->post("/admin/trainings/{$this->makeTraining()->id}/participants", $this->validPayload())
            ->assertSessionHasNoErrors();

        Mail::assertSent(ParticipantUpdate::class, fn (ParticipantUpdate $mail): bool => (bool) $mail
            ->assertSeeInHtml('Open My Trainings')->assertDontSeeInHtml('Set your password'));
    }

    public function test_a_field_office_cannot_add_anyone(): void
    {
        $training = $this->makeTraining();
        $this->actingAs($this->fieldOffice('DOH'));

        $this->get("/admin/trainings/{$training->id}/participants/create")->assertForbidden();
        $this->post("/admin/trainings/{$training->id}/participants", $this->validPayload())->assertForbidden();
        $this->assertSame(0, Participant::query()->count());
    }

    public function test_a_full_training_and_a_duplicate_are_refused(): void
    {
        $this->actingAs($this->hrdAdmin());

        $full = $this->makeTraining(['name' => 'Full', 'slots' => 0]);
        $this->post("/admin/trainings/{$full->id}/participants", $this->validPayload())->assertSessionHasErrors('training_id');

        $open = $this->makeTraining();
        $this->post("/admin/trainings/{$open->id}/participants", $this->validPayload())->assertSessionHasNoErrors();
        $this->post("/admin/trainings/{$open->id}/participants", $this->validPayload())->assertSessionHasErrors('training_id');

        $this->assertSame(1, Participant::query()->count());
        $this->assertSame(4, $open->fresh()->slots);
        Mail::assertSentCount(1);
    }
}
