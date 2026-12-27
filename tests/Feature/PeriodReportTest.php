<?php

namespace Tests\Feature;

use App\Services\PeriodReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\MakesRegistrations;
use Tests\TestCase;

class PeriodReportTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use MakesRegistrations;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTrainingsTable();
        $this->createParticipantsTable();

        $march = $this->training(['start_date' => '2026-03-31', 'end_date' => '2026-04-02', 'pillar' => 'Leadership']);
        $april = $this->training(['start_date' => '2026-04-01', 'end_date' => '2026-04-01', 'pillar' => 'Leadership', 'fee' => '500']);
        $june = $this->training(['name' => '=Ethics', 'start_date' => '2026-06-30', 'end_date' => '2026-06-30', 'pillar' => '']);

        $this->register($march);
        $done = ['status_training' => 'Completed', 'gender' => 'Female'];
        $this->register($april, $done + ['email' => 'Ana@x.ph']);
        $this->register($june, $done + ['email' => 'ana@x.ph ', 'location' => 'HRep']);
        $this->register($june, ['status' => 'Pending', 'location' => '', 'age' => 0]);
        $this->register($june, ['status' => 'Cancelled', 'status_training' => 'Completed']);
    }

    public function test_a_quarter_takes_only_the_trainings_that_start_in_it(): void
    {
        $r = app(PeriodReport::class)->build('quarter', 2026, 2);

        $this->assertSame([2, 3], [$r['trainings'], $r['participants']]);
        // April is 500 for one paid; June 1,000 for one paid and one pending.
        $this->assertEquals([2, 1500, 1, 1000], [
            $r['revenue']['paid'], $r['revenue']['paidAmount'], $r['revenue']['pending'], $r['revenue']['pendingAmount'],
        ]);
        $this->assertSame(1, $r['trained'], 'one person, two trainings');

        $pillars = array_column($r['pillars'], null, 'pillar');
        $this->assertSame(['pillar' => 'Leadership', 'trainings' => 1, 'completions' => 1, 'persons' => 1], $pillars['Leadership']);
        $this->assertSame(1, $pillars['Not specified']['completions']);
        $this->assertSame(0, $pillars['Public Service Values']['trainings']);

        $this->assertSame(['DOH', 'HREP', 'NONE'], array_column($r['offices']['columns'], 'code'));
        $this->assertSame([1, 2], array_column($r['offices']['rows'], 'total'));
        $this->assertSame('Not recorded', $r['breakdown'][1]['rows'][1]['label']);
    }

    public function test_a_year_agrees_with_collections_and_its_own_quarters(): void
    {
        $hrd = $this->hrdAdmin();
        $year = app(PeriodReport::class)->build('year', 2026, 1);
        $quarters = array_map(fn (int $q) => app(PeriodReport::class)->build('quarter', 2026, $q), [1, 2, 3, 4]);

        $this->assertSame($year['participants'], array_sum(array_column($quarters, 'participants')));
        $this->actingAs($hrd)->get('/admin/collections?year=2026')->assertInertia(fn ($page) => $page
            ->where('totals.paidAmount', fn ($amount) => (float) $amount === (float) $year['revenue']['paidAmount']));
    }

    public function test_the_page_and_the_download_show_it(): void
    {
        $this->actingAs($this->hrdAdmin())->get('/admin/reports?period=month&year=2026&number=6')->assertInertia(fn ($page) => $page
            ->component('reports/Index')->where('report.title', 'June 2026')->where('report.participants', 2));

        $csv = $this->get('/admin/reports/export?period=month&year=2026&number=6')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=Ethics", $csv);
        $this->assertStringContainsString('Paid,1,1000.00', $csv);

        // Nonsense in the address falls back instead of failing.
        $this->get('/admin/reports?period=x&year=9&number=77')->assertOk();
    }

    public function test_people_of_a_cancelled_training_are_not_counted(): void
    {
        $this->register($this->training(['name' => 'Off', 'start_date' => '2026-08-03', 'end_date' => '2026-08-03', 'status_trng' => 'Cancelled']));

        $r = app(PeriodReport::class)->build('month', 2026, 8);
        $this->assertSame([0, 0, []], [$r['trainings'], $r['participants'], $r['offices']['rows']]);
    }
}
