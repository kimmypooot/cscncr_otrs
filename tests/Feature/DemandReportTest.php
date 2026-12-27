<?php

namespace Tests\Feature;

use App\Models\AgencyRequest;
use App\Models\SlotRequest;
use App\Models\Training;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\MakesRegistrations;
use Tests\TestCase;

class DemandReportTest extends TestCase
{
    use CreatesLegacyTables, CreatesStaffUsers, MakesRegistrations, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createAuditLogTable();
        $this->travelTo('2026-06-01 08:00:00');
        $this->actingAs($this->hrdAdmin());
    }

    private function request(Training $training, string $status, ?string $invitedBy = null): void
    {
        static $n = 0;
        SlotRequest::query()->create(['training_id' => $training->id, 'email' => 'w' . ++$n . '@example.ph', 'name' => 'W', 'status' => $status, 'invited_by' => $invitedBy]);
    }

    public function test_it_adds_up_the_runs_of_a_course_and_puts_unmet_demand_first(): void
    {
        $empty = $this->training(['name' => 'Quiet Course', 'slots' => 10]);
        $this->register($empty);
        $first = $this->training(['slots' => 0]);
        $second = $this->training(['slots' => 1, 'start_date' => '2026-09-01', 'end_date' => '2026-09-02']);
        $this->training(['name' => 'Next year', 'start_date' => '2027-01-01', 'end_date' => '2027-01-02']);

        foreach (range(1, 3) as $ignored) {
            $this->register($first);
        }
        $this->register($second, ['status' => 'Pending']);
        $this->register($second, ['status' => 'Cancelled']);
        $this->request($first, SlotRequest::ENDED);
        $this->request($second, SlotRequest::WAITING);
        $this->request($second, SlotRequest::REGISTERED);
        $this->request($second, SlotRequest::OFFERED, 'officer@example.ph');

        $this->get(route('demand.index', ['year' => 2026]))->assertOk()->assertInertia(fn ($page) => $page
            ->component('reports/Demand')
            ->has('report.trainings', 2)
            ->where('report.trainings.0', [
                'training' => 'Records Management Course', 'runs' => 2, 'registered' => 4, 'cancelled' => 1,
                'offered'  => 6, 'filled' => 66, 'waited' => 3, 'missed' => 2, 'high' => true,
            ])
            ->where('report.trainings.1.high', false)
            ->where('report.totals', ['registered' => 5, 'waited' => 3, 'missed' => 2, 'requests' => 0]));
    }

    public function test_requests_from_agencies_are_grouped_and_the_download_holds_the_same(): void
    {
        foreach ([['Ethics  Course', 'DOH', 20], ['ethics course', 'DILG', 15]] as [$title, $agency, $people]) {
            AgencyRequest::query()->forceCreate(['email' => 'a@example.ph', 'requester_name' => 'Ana', 'agency' => $agency, 'title' => $title,
                'start_date' => '2026-08-01', 'end_date' => '2026-08-02', 'venue' => 'X', 'people' => $people, 'status' => 'pending']);
        }

        $this->get(route('demand.index'))->assertInertia(fn ($page) => $page
            ->where('report.year', 2026)
            ->where('report.asked', [['title' => 'Ethics  Course', 'requests' => 2, 'people' => 35, 'agencies' => 'DOH; DILG']]));
        $this->assertStringContainsString('"Ethics  Course",2,35,"DOH; DILG"', $this->get(route('demand.export'))->streamedContent());
    }
}
