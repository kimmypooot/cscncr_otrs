<?php

namespace Tests\Feature;

use App\Models\Participant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createHrdDocumentsTable();
        $this->createAuditLogTable();
        $this->createSystemSettingsTable();
    }

    private function participant(string $office, string $status, string $start, string $proof = ''): void
    {
        DB::table('participants')->insert(array_merge(array_fill_keys([
            'fname', 'mname', 'lname', 'email', 'pwd', 'civilstatus', 'mobileno', 'salary_grade',
            'positiontitle', 'position_level', 'employment_status', 'agency_unit', 'agency_name',
            'sector', 'food_restrictions', 'agency_address', 'home_address', 'radioPersonal',
            'radioCharge', 'radioCert', 'civil_servant', 'date_training', 'status_training', 'orno',
            'ordate', 'collecting_officer', 'remarks', 'day1_status', 'day2_status', 'day3_status',
            'day4_status', 'day5_status', 'day1_file', 'day2_file', 'day3_file', 'day4_file',
            'day5_file', 'cert_file',
        ], ''), [
            'training' => 'Ethics', 'training_start_date' => $start, 'training_end_date' => $start,
            'location' => $office, 'status' => $status, 'proof_file' => $proof, 'age' => 30,
            'timereg' => now()->format('Y-m-d H:i:s'),
        ]));
    }

    private function seedTwoRunsOfOneProgramme(): void
    {
        foreach (['2026-03-02' => '3,200', '2026-06-01' => '400'] as $start => $fee) {
            DB::table('trainings')->insert([
                'name' => 'Ethics', 'start_date' => $start, 'end_date' => $start, 'fee' => $fee,
                'status_trng' => 'Ongoing Registration', 'status' => 'Inactive',
            ]);
        }

        $this->participant('DOH', Participant::STATUS_PAID, '2026-03-02');
        $this->participant('DOH', Participant::STATUS_PENDING, '2026-06-01', 'proof.pdf');
        $this->participant('MANILA', Participant::STATUS_PENDING, '2026-06-01');
        $this->participant('MANILA', Participant::STATUS_CANCELLED, '2026-06-01');
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_each_run_of_a_programme_is_counted_separately(): void
    {
        $this->seedTwoRunsOfOneProgramme();

        $this->actingAs($this->hrdAdmin())->get(route('dashboard'))->assertInertia(
            fn (AssertableInertia $page) => $page
                ->has('programmes', 2)
                ->where('programmes.0.registered', 3)
                ->where('programmes.1.registered', 1)
                ->where('totals', [
                    'registered' => 4, 'paid' => 1, 'pending' => 2, 'promissory' => 0, 'closed' => 1,
                    'toReview' => 1, 'paidAmount' => 3200, 'pendingAmount' => 800,
                ])
                ->has('trend', 12)
                ->where('trend.11.count', 4)
                ->has('hrd.offices', 2)
        );
    }

    /** The page must not tell one office anything about another, or about the system. */
    public function test_a_field_office_sees_only_its_own_figures(): void
    {
        $this->seedTwoRunsOfOneProgramme();

        $this->actingAs($this->fieldOffice('DOH'))->get(route('dashboard'))->assertInertia(
            fn (AssertableInertia $page) => $page
                ->where('totals.registered', 2)
                ->where('totals.closed', 0)
                ->where('trend.11.count', 2)
                ->where('hrd', null)
        );
    }
}
