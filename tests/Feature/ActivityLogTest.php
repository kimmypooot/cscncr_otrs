<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createAuditLogTable();
    }

    private function entry(array $row): void
    {
        DB::table('audit_log')->insert($row + [
            'action' => 'PAYMENT_STATUS_CHANGED', 'entity_type' => 'participant', 'entity_id' => '7', 'actor' => 'doh',
            'actor_role' => 'user/doh', 'detail' => 'Payment record updated for SANTOS, Juan D', 'created_at' => '2026-03-02 03:00:00',
        ]);
    }

    /** @param array<string,string> $query */
    private function ids(array $query): array
    {
        return array_column($this->get(route('activity-log', $query))->assertOk()->inertiaProps('entries.data'), 'id');
    }

    public function test_it_shows_who_changed_what_from_and_to(): void
    {
        $this->entry(['before_json' => '{"status":"Pending","orno":""}', 'after_json' => '{"status":"Paid","orno":"4821"}']);

        $this->actingAs($this->hrdAdmin())->get(route('activity-log'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('ActivityLog')
            ->where('entries.data.0.action', 'Payment status changed')
            ->where('entries.data.0.actor', 'doh')
            ->where('entries.data.0.at', '2 Mar 2026, 11:00 AM')
            ->where('entries.data.0.changes.0', ['field' => 'Status', 'from' => 'Pending', 'to' => 'Paid'])
            ->where('entries.data.0.changes.1', ['field' => 'Orno', 'from' => '', 'to' => '4821']));
    }

    public function test_personal_details_never_reach_the_page(): void
    {
        $this->entry(['action' => 'PARTICIPANT_DELETED', 'before_json' => '{"fname":"Juan","home_address":"12 Secret St","mobileno":"0917","remarks":""}']);
        $this->entry(['action' => 'PARTICIPANT_UPDATED', 'before_json' => '{"home_address":"12 Secret St"}', 'after_json' => '{"home_address":"99 Hidden Ave"}']);

        $response = $this->actingAs($this->hrdAdmin())->get(route('activity-log'))->assertOk();

        $response->assertDontSee('Secret St')->assertDontSee('Hidden Ave')->assertDontSee('0917');
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->where('entries.data.0.changes', [['field' => 'Home address', 'from' => null, 'to' => null]])
            ->where('entries.data.1.changes', [])
            ->where('entries.data.1.recorded', ['Fname', 'Home address', 'Mobileno']));
    }

    public function test_search_and_filters(): void
    {
        $this->entry([]);
        // 11:30 at night in Manila on 2 March.
        $this->entry(['action' => 'LOGIN_FAILED', 'actor' => 'hrd', 'entity_id' => null, 'detail' => null, 'created_at' => '2026-03-02 15:30:00']);
        $this->entry(['actor' => 'manila', 'entity_id' => '88', 'detail' => 'CRUZ, Ana', 'created_at' => '2026-03-02 16:30:00']);
        $this->actingAs($this->hrdAdmin());

        $this->assertSame([3, 2, 1], $this->ids([]));
        $this->assertSame([3], $this->ids(['q' => 'cruz']));
        $this->assertSame([3], $this->ids(['q' => '88']));
        $this->assertSame([2], $this->ids(['action' => 'LOGIN_FAILED']));
        $this->assertSame([1], $this->ids(['actor' => 'doh']));
        $this->assertSame([2, 1], $this->ids(['from' => '2026-03-02', 'to' => '2026-03-02']));
        $this->assertSame([3, 2, 1], $this->ids(['from' => 'not a date']));
    }

    /** Some servers run the database on Manila time, others on UTC. */
    public function test_times_are_right_whatever_the_databases_time_zone(): void
    {
        // The application's clock eight hours behind the database's is a database on Manila time.
        $this->travel(-8)->hours();
        $this->entry(['created_at' => '2026-03-02 23:30:00']);
        $this->actingAs($this->hrdAdmin());

        $this->get(route('activity-log'))->assertInertia(fn (AssertableInertia $page) => $page->where('entries.data.0.at', '2 Mar 2026, 11:30 PM'));
        $this->assertSame([1], $this->ids(['from' => '2026-03-02', 'to' => '2026-03-02']));
    }

    public function test_hrd_only(): void
    {
        $this->actingAs($this->fieldOffice('DOH'))->get(route('activity-log'))->assertForbidden();
    }
}
