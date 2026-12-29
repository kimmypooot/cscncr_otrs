<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Models\Training;
use App\Support\SupervisoryRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\MakesRegistrations;
use Tests\TestCase;

class SupervisoryTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use MakesRegistrations;
    use RefreshDatabase;

    private Training $course;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createCollectingOfficerTable();
        $this->createSystemSettingsTable();
        $this->createAuditLogTable();
        Mail::fake();
        $this->travelTo('2026-02-01 03:00:00');
        $this->root = storage_path('framework/testing/supervisory_' . getmypid());
        config(['otrs.secure_storage.root' => $this->root]);
        $this->course = $this->training(['name' => 'Supervisory Development Course Track 1']);
        DB::table('supervisory_courses')->insert(['name' => 'SUPERVISORY Development Course Track 1']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function ruleOn(): void
    {
        config(['otrs.supervisory' => ['minimum_grade' => '15', 'assumed_grade' => '18']]);
    }

    /** @param  array<string, mixed>  $more */
    private function registerWith(string $grade, array $more = []): TestResponse
    {
        $data = [
            'fname' => 'ANA', 'mname' => '', 'lname' => 'REYES', 'gender' => 'Female', 'pwd' => 'No', 'birthdate' => '1990-01-01',
            'civilstatus' => 'Single', 'mobileno' => '09171234567', 'salary_grade' => $grade, 'positiontitle' => 'Officer',
            'position_level' => 'Second Level (Supervisory)', 'employment_status' => 'Permanent', 'agency_name' => 'DOH', 'agency_unit' => '',
            'sector' => 'NGA', 'location' => 'DOH', 'civil_servant' => 'CS', 'food_restrictions' => '', 'agency_address' => '',
            'home_address' => '', 'radioPersonal' => 'Yes', 'radioCharge' => 'Yes', 'radioCert' => 'Yes', 'signature' => 'Ana Reyes',
        ];
        ParticipantProfile::store('ana@example.ph', $data);

        return $this->withSession(['participant_email' => 'ana@example.ph'])
            ->post("/trainings/{$this->course->id}/register", $more + $data + ['email' => 'ana@example.ph', 'training_id' => $this->course->id]);
    }

    public function test_the_rule_is_off_until_both_grades_are_set(): void
    {
        config(['otrs.supervisory' => ['minimum_grade' => '15', 'assumed_grade' => null]]);
        $this->assertFalse(SupervisoryRule::refuses('5'));

        $this->registerWith('5')->assertSessionHasNoErrors();
        $this->assertSame(1, Participant::query()->count());
    }

    public function test_the_edges_of_the_rule(): void
    {
        $this->ruleOn();

        $this->assertSame([true, false, false, false, false], array_map(SupervisoryRule::refuses(...), ['14', '15', '17', '18', 'N/A']));
        $this->assertSame([false, true, true, false, false], array_map(SupervisoryRule::needsDocument(...), ['14', '15', '17', '18', 'N/A']));
    }

    public function test_a_low_grade_is_refused_and_an_unmarked_course_asks_nothing(): void
    {
        $this->ruleOn();
        $this->registerWith('14')->assertSessionHasErrors('salary_grade');

        DB::table('supervisory_courses')->delete();
        $this->registerWith('14')->assertSessionHasNoErrors();
    }

    public function test_the_document_is_required_kept_and_opened_only_by_its_office(): void
    {
        $this->ruleOn();
        $this->registerWith('16')->assertSessionHasErrors('supervisory_document');
        $this->assertSame(0, Participant::query()->count());

        $this->registerWith('16', ['supervisory_document' => UploadedFile::fake()->create('order.pdf', 20, 'application/pdf')])
            ->assertSessionHasNoErrors();
        $person = Participant::query()->sole();

        $this->actingAs($this->fieldOffice('DOH'))->get("/admin/participants/{$person->id}/files/supervisory")->assertOk();
        $this->actingAs($this->fieldOffice('MANILA'))->get("/admin/participants/{$person->id}/files/supervisory")->assertForbidden();
    }

    public function test_the_list_shows_who_attended_with_their_whole_history(): void
    {
        // MySQL ignores the case of a name; the test database does not.
        DB::table('supervisory_courses')->update(['name' => $this->course->name]);
        $second = $this->training(['name' => 'SDC Track 2', 'start_date' => '2025-05-05', 'end_date' => '2025-05-06']);
        $hrd = $this->hrdAdmin();
        $this->actingAs($hrd)->put('/admin/supervisory-courses', ['name' => 'SDC Track 2', 'supervisory' => true])->assertSessionHasNoErrors();

        $this->register($this->course, ['email' => 'A@x.ph', 'lname' => 'ABAD', 'day2_status' => 'Present 08:00 AM']);
        $this->register($second, ['email' => 'a@x.ph', 'lname' => 'ABAD', 'status_training' => 'Completed']);
        $this->register($this->course, ['lname' => 'NOSHOW']);
        $this->register($this->course, ['lname' => 'CANCELLED', 'status' => 'Cancelled', 'day1_status' => 'Present 08:00 AM']);
        $this->register($this->training(['name' => 'Records']), ['lname' => 'OTHER', 'status_training' => 'Completed']);

        $this->get('/admin/supervisory-courses?year=2025')->assertInertia(fn ($page) => $page
            ->component('supervisory/Index')
            ->has('people.data', 1)
            ->has('people.data.0.runs', 2)
            ->where('years', [2026, 2025]));

        $this->put('/admin/supervisory-courses', ['name' => 'SDC Track 2', 'supervisory' => false]);
        $this->get('/admin/supervisory-courses?year=2025')->assertInertia(fn ($page) => $page->has('people.data', 0));
    }

    public function test_a_document_nobody_asked_for_is_not_kept(): void
    {
        $this->ruleOn();
        $this->registerWith('18', ['supervisory_document' => UploadedFile::fake()->create('order.pdf', 20, 'application/pdf')])->assertSessionHasNoErrors();

        $this->assertSame(1, Participant::query()->count());
        $this->assertSame(0, DB::table('supervisory_documents')->count());
    }

    public function test_a_course_name_with_an_outer_space_shows_as_ticked(): void
    {
        DB::table('supervisory_courses')->update(['name' => $this->course->name . ' ']);

        $this->actingAs($this->hrdAdmin())->get('/admin/supervisory-courses')->assertInertia(fn ($page) => $page->where('courses.0.marked', true));
    }

    public function test_deleting_a_person_records_where_their_document_is(): void
    {
        $person = $this->register($this->course);
        DB::table('supervisory_documents')->insert(['participant_id' => $person->id, 'file_path' => 'x/order.pdf']);

        $this->actingAs($this->hrdAdmin())->delete("/admin/participants/{$person->id}");

        $this->assertStringContainsString('x/order.pdf', (string) DB::table('audit_log')->where('action', 'PARTICIPANT_DELETED')->value('before_json'));
    }
}
