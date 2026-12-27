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
                    'registered' => 4, 'paid' => 1, 'free' => 0, 'pending' => 2, 'promissory' => 0, 'closed' => 1,
                    'toReview' => 1, 'paidAmount' => 3200, 'pendingAmount' => 800,
                ])
                ->has('trend', 12)
                ->where('trend.11.count', 4)
                ->has('hrd.offices', 2)
        );
    }

    public function test_a_free_training_is_not_counted_as_pending(): void
    {
        $this->seedTwoRunsOfOneProgramme();
        DB::table('trainings')->where('start_date', '2026-06-01')->update(['fee' => '0']);

        $this->actingAs($this->hrdAdmin())->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('totals', [
                'registered' => 4, 'paid' => 1, 'free' => 2, 'pending' => 0, 'promissory' => 0, 'closed' => 1,
                'toReview' => 0, 'paidAmount' => 3200, 'pendingAmount' => 0,
            ])
            ->has('hrd.offices', 1)->where('hrd.offices.0.office', 'DOH'));
    }

    /** The same 20% as in Collections, or the two pages would disagree. */
    public function test_the_prime_hrm_discount_is_taken_off_the_amounts(): void
    {
        $this->seedTwoRunsOfOneProgramme();
        DB::table('participants')->where('location', 'DOH')->update(['prime_hrm_discount' => 'Yes']);

        $this->actingAs($this->hrdAdmin())->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('totals.paidAmount', 2560)
            ->where('totals.pendingAmount', 720));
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

    private function completed(string $start, string $status, string $email = 'a@example.ph'): int
    {
        $this->participant('DOH', $status, $start);
        $id = (int) DB::table('participants')->max('id');
        DB::table('participants')->where('id', $id)->update(['status_training' => Participant::TRAINING_COMPLETED, 'email' => $email]);

        return $id;
    }

    public function test_home_counts_certificates_ready_to_issue(): void
    {
        $this->travelTo('2026-06-30 09:00:00');

        foreach (['2026-06-01' => '3,200', '2026-06-08' => '', '2026-03-31' => '3,200'] as $start => $fee) {
            DB::table('trainings')->insert([
                'name' => 'Ethics', 'start_date' => $start, 'end_date' => $start, 'fee' => $fee,
                'mode' => 'Online', 'status_trng' => 'Completed', 'status' => 'Inactive',
            ]);
        }

        $this->completed('2026-06-01', Participant::STATUS_PAID);
        $this->completed('2026-06-01', Participant::STATUS_PROMISSORY_NOTE);
        $issued = $this->completed('2026-06-01', Participant::STATUS_PAID);
        $merged = $this->completed('2026-06-01', Participant::STATUS_PAID);
        $this->completed('2026-06-08', Participant::STATUS_PENDING);
        $this->completed('2026-06-08', Participant::STATUS_CANCELLED);
        $this->completed('2026-03-31', Participant::STATUS_PAID);

        foreach ([$issued => 'completion', $merged => 'merged'] as $id => $type) {
            DB::table('issued_certificates')->insert([
                'type' => $type, 'participant_id' => $id, 'recipient_name' => 'A', 'token' => "t$id",
                'training_name' => 'Ethics', 'date_text' => 'June 1, 2026', 'mode' => 'Online', 'venue' => 'Zoom',
                'issued_by' => 'hrd', 'issued_at' => now(),
            ]);
        }

        $this->actingAs($this->hrdAdmin())->get(route('dashboard'))->assertInertia(
            fn (AssertableInertia $page) => $page
                ->where('programmes.0.certificatesReady', 1) // free: nothing to wait for
                ->where('programmes.1.certificatesReady', 1)
                ->where('programmes.2.certificatesReady', 0) // 91 days ago
                ->has('choices', 2)
                ->where('choices.0.label', 'Ethics, 1 June 2026')
        );

        $this->actingAs($this->fieldOffice('DOH'))->get(route('dashboard'))->assertInertia(
            fn (AssertableInertia $page) => $page
                ->where('programmes.0.certificatesReady', 0)
                ->where('programmes.1.certificatesReady', 0)
        );
    }

    public function test_home_lists_the_online_trainings_held_today(): void
    {
        $this->travelTo('2026-06-30 09:00:00');

        foreach (['Online' => '2026-06-30', 'Hybrid' => '2026-06-30', 'Face to Face' => '2026-06-30', 'Ethics' => '2026-07-01'] as $name => $start) {
            DB::table('trainings')->insert([
                'name' => $name, 'start_date' => $start, 'end_date' => $start, 'fee' => '0',
                'mode' => $name === 'Ethics' ? 'Online' : $name, 'status_trng' => 'Ongoing Registration', 'status' => 'Active',
            ]);
        }

        $this->actingAs($this->fieldOffice('DOH'))->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('onlineToday', 2)
            ->where('onlineToday.0.name', 'Hybrid')
            ->where('onlineToday.1.name', 'Online'));
    }

    public function test_home_opens_with_no_trainings_at_all(): void
    {
        $this->actingAs($this->hrdAdmin())->get(route('dashboard'))->assertInertia(
            fn (AssertableInertia $page) => $page->has('programmes', 0)->has('choices', 0)->where('totals.registered', 0)
        );
    }
}
