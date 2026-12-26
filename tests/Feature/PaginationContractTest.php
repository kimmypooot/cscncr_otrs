<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\Training;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

/**
 * Guards the contract between the paginator and DataPagination.vue.
 *
 * The component drives paging from current_page / last_page / per_page rather
 * than Laravel's `links` array. Those keys come free from a LengthAwarePaginator
 * — and vanish silently the moment a controller is changed to ->get(), ->take()
 * or simplePaginate(). Nothing in the type system connects the two: the Vue prop
 * is typed from a hand-written interface, so a drifted payload shows up as a
 * pager stuck on page 1, not as an error.
 *
 * This is the server half of the check that the pages crashing on load taught me
 * to write. The type checker now covers the client half.
 */
final class PaginationContractTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use RefreshDatabase;

    /** Keys DataPagination.vue reads off the `meta` prop. */
    private const REQUIRED_KEYS = [
        'data', 'current_page', 'last_page', 'per_page', 'from', 'to', 'total',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createCollectingOfficerTable();
        $this->createExclusiveRegistrationsTable();
        $this->createAuditLogTable();
    }

    public function test_participant_roster_sends_every_key_the_pager_reads(): void
    {
        $training = $this->trainingWithParticipants(3);

        $page = $this->actingAs($this->hrdAdmin())
            ->get(route('participants.index', $training))
            ->assertOk();

        $paginator = $page->inertiaProps('participants');

        foreach (self::REQUIRED_KEYS as $key) {
            $this->assertArrayHasKey(
                $key,
                $paginator,
                "DataPagination.vue reads `{$key}`; the roster payload does not send it. "
                . 'A simplePaginate() or ->get() here leaves the pager stuck on page 1 with no error.'
            );
        }

        $this->assertSame(1, $paginator['current_page']);
        $this->assertSame(3, $paginator['total']);
        $this->assertSame(1, $paginator['from']);
        $this->assertSame(3, $paginator['to']);
    }

    public function test_pager_reports_a_second_page_when_one_exists(): void
    {
        // per_page is 50, so 51 rows is the smallest roster that pages.
        $training = $this->trainingWithParticipants(51);

        $paginator = $this->actingAs($this->hrdAdmin())
            ->get(route('participants.index', $training))
            ->assertOk()
            ->inertiaProps('participants');

        $this->assertSame(2, $paginator['last_page'], 'A 51-row roster must report two pages.');
        $this->assertSame(50, $paginator['per_page']);
        $this->assertCount(50, $paginator['data'], 'The first page must hold exactly per_page rows.');

        $second = $this->actingAs($this->hrdAdmin())
            ->get(route('participants.index', ['training' => $training->id, 'page' => 2]))
            ->assertOk()
            ->inertiaProps('participants');

        $this->assertSame(2, $second['current_page']);
        $this->assertCount(1, $second['data'], 'The second page holds the remaining row.');
        $this->assertSame(51, $second['from']);
    }

    /**
     * The empty state is the case most likely to divide by zero or render
     * "Showing 1-0 of 0" in a pager, so it is asserted explicitly.
     */
    public function test_an_empty_roster_reports_zero_rather_than_null_totals(): void
    {
        $training = $this->trainingWithParticipants(0);

        $paginator = $this->actingAs($this->hrdAdmin())
            ->get(route('participants.index', $training))
            ->assertOk()
            ->inertiaProps('participants');

        $this->assertSame(0, $paginator['total']);
        $this->assertSame(1, $paginator['current_page']);
        $this->assertNull($paginator['from']);
        $this->assertNull($paginator['to']);
        $this->assertSame([], $paginator['data']);
    }

    private function trainingWithParticipants(int $count): Training
    {
        // forceCreate, because Training stays fully guarded on purpose: this
        // application does not write trainings outside tests.
        $training = Training::forceCreate([
            'name'        => 'Records Management Course',
            'start_date'  => '2026-03-01',
            'end_date'    => '2026-03-02',
            'deadline'    => '2026-02-20',
            'location'    => 'Webinar Format',
            'fee'         => '1,500',
            'mode'        => 'Online',
            'target'      => 'Records Officers',
            'level'       => 'Foundation',
            'slots'       => 100,
            'description' => 'Records management for government offices.',
            'status'      => 'Inactive',
        ]);

        // Every NOT NULL column filled, the convention ParticipantManagementTest
        // established: this host's MySQL is not in strict mode but Laravel sets
        // strict => true, so a column without a default must be named explicitly.
        $blank = array_fill_keys([
            'fname', 'mname', 'lname', 'email', 'pwd', 'civilstatus', 'mobileno',
            'salary_grade', 'positiontitle', 'position_level', 'employment_status',
            'agency_unit', 'agency_name', 'sector', 'location', 'food_restrictions',
            'agency_address', 'home_address', 'radioPersonal', 'radioCharge',
            'radioCert', 'civil_servant', 'training', 'date_training',
            'status_training', 'status', 'orno', 'ordate', 'collecting_officer',
            'remarks', 'proof_file', 'day1_status', 'day2_status', 'day3_status',
            'day4_status', 'day5_status', 'day1_file', 'day2_file', 'day3_file',
            'day4_file', 'day5_file', 'cert_file', 'timereg',
        ], '');

        for ($i = 0; $i < $count; $i++) {
            Participant::forceCreate(array_merge($blank, [
                'training'        => $training->name,
                'date_training'   => 'March 01-02, 2026',
                'lname'           => sprintf('DELA CRUZ %02d', $i),
                'fname'           => 'JUAN',
                'mname'           => 'P',
                'email'           => "juan{$i}@example.gov.ph",
                // A deliberately long agency name: this is the kind of value
                // that used to force the roster table into horizontal scroll.
                'agency_name'     => 'Department of the Interior and Local Government',
                'location'        => 'HRD',
                'status'          => 'Paid',
                'status_training' => 'Not Completed',
                'age'             => 34,
                'gender'          => 'Male',
            ]));
        }

        return $training;
    }
}
