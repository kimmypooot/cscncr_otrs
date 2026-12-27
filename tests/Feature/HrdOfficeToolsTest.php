<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\HrdCalendarEvent;
use App\Models\StaffUser;
use App\Services\MaintenanceMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

/**
 * Report of Collections, field-office passwords, the maintenance switch and the
 * HRD calendar. That field offices cannot open the pages is asserted in
 * HrdOnlyAccessTest; the writes are asserted here.
 */
final class HrdOfficeToolsTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use RefreshDatabase;

    private const NEW = 'a-brand-new-long-passphrase';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createAuditLogTable();
        $this->createPasswordResetsTable();
        $this->createSystemSettingsTable();
        $this->createHrdCalendarTable();
        MaintenanceMode::flush();
    }

    protected function tearDown(): void
    {
        MaintenanceMode::flush();
        parent::tearDown();
    }

    public function test_a_field_office_can_make_none_of_these_changes(): void
    {
        $office = $this->fieldOffice('DOH');
        $hash = $office->password;
        $event = $this->event();

        foreach ([
            ['put', "admin/staff-passwords/{$office->id}", ['password' => self::NEW, 'password_confirmation' => self::NEW]],
            ['put', 'admin/site-maintenance', ['enabled' => true]],
            ['post', 'admin/hrd-calendar', $this->entry()],
            ['put', "admin/hrd-calendar/{$event->id}", $this->entry()],
            ['delete', "admin/hrd-calendar/{$event->id}", []],
        ] as [$method, $uri, $data]) {
            $this->actingAs($office)->$method($uri, $data)->assertForbidden();
        }

        $this->assertSame($hash, $office->fresh()->password);
        $this->assertSame(0, DB::table('system_settings')->count());
        $this->assertSame(['Planning'], DB::table('hrd_calendar')->pluck('title')->all());
    }

    // ------------------------------------------------------------ collections

    private function training(string $name, string $start, string $end, string $fee): void
    {
        DB::table('trainings')->insert(['name' => $name, 'start_date' => $start, 'end_date' => $end, 'fee' => $fee]);
    }

    private function participant(string $training, string $start, string $end, string $status, string $discount = 'No'): void
    {
        DB::table('participants')->insert(array_merge(array_fill_keys([
            'fname', 'mname', 'lname', 'email', 'pwd', 'civilstatus', 'mobileno', 'salary_grade',
            'positiontitle', 'position_level', 'employment_status', 'agency_unit', 'agency_name',
            'sector', 'location', 'food_restrictions', 'agency_address', 'home_address',
            'radioPersonal', 'radioCharge', 'radioCert', 'civil_servant', 'date_training',
            'status_training', 'orno', 'ordate', 'collecting_officer', 'remarks', 'proof_file',
            'day1_status', 'day2_status', 'day3_status', 'day4_status', 'day5_status',
            'day1_file', 'day2_file', 'day3_file', 'day4_file', 'day5_file', 'cert_file', 'timereg',
        ], ''), [
            'training' => $training, 'training_start_date' => $start, 'training_end_date' => $end,
            'status' => $status, 'age' => 30, 'prime_hrm_discount' => $discount,
        ]));
    }

    private function seedCollections(): void
    {
        $this->training('Ethics', '2026-03-02', '2026-03-03', '3,200');
        $this->training('Writing', '2026-05-04', '2026-05-04', '400');
        // Same name and dates twice: a join would double Writing's head count.
        $this->training('Writing', '2026-05-04', '2026-05-04', '400');

        $this->participant('Ethics', '2026-03-02', '2026-03-03', 'Paid');
        $this->participant('Ethics', '2026-03-02', '2026-03-03', 'Paid', 'Yes');
        $this->participant('Ethics', '2026-03-02', '2026-03-03', 'Pending');
        $this->participant('Ethics', '2026-03-02', '2026-03-03', 'Promissory Note');
        $this->participant('Ethics', '2026-03-02', '2026-03-03', 'Cancelled');
        $this->participant('Writing', '2026-05-04', '2026-05-04', 'Paid');
        $this->participant('Renamed since', '2026-05-06', '2026-05-06', 'Pending');
        $this->participant('Ethics', '2025-03-02', '2025-03-03', 'Paid');
    }

    public function test_the_report_multiplies_fees_by_head_count_and_says_what_it_leaves_out(): void
    {
        $this->seedCollections();

        $this->actingAs($this->hrdAdmin())->get('admin/collections?year=2026')->assertInertia(
            fn (AssertableInertia $page) => $page
                ->component('collections/Index')
                ->has('rows', 3)
                ->where('rows.2.training', 'Ethics')
                ->where('rows.2.dates', '03/02/2026 - 03/03/2026')
                ->where('rows.2.paidAmount', 5760)
                ->where('rows.2.pendingAmount', 3200)
                ->where('rows.1.paid', 1)
                ->where('rows.1.paidAmount', 400)
                ->where('rows.0.feeKnown', false)
                ->where('totals', ['pending' => 2, 'pendingAmount' => 3200, 'paid' => 3, 'paidAmount' => 6160])
                ->where('notes', ['promissory' => 1, 'discounted' => 1, 'discountAmount' => 640, 'withoutFee' => 1])
        );
    }

    public function test_the_report_filters_by_month_and_by_all_years(): void
    {
        $this->seedCollections();
        $hrd = $this->hrdAdmin();

        $this->actingAs($hrd)->get('admin/collections?year=2026&month=3')
            ->assertInertia(fn (AssertableInertia $page) => $page->has('rows', 1));
        $this->actingAs($hrd)->get('admin/collections?year=&month=3')
            ->assertInertia(fn (AssertableInertia $page) => $page->has('rows', 2)->where('filters.year', null));
    }

    public function test_the_export_carries_the_same_figures(): void
    {
        $this->seedCollections();

        $csv = $this->actingAs($this->hrdAdmin())->get('admin/collections/export?year=2026')
            ->assertDownload('report-of-collections-2026.csv')
            ->streamedContent();

        $this->assertStringContainsString('Ethics,"03/02/2026 - 03/03/2026",1,3200.00,2,5760.00', $csv);
        $this->assertStringContainsString('TOTAL,,2,3200.00,3,6160.00', $csv);
    }

    // -------------------------------------------------------------- passwords

    private function setPassword(StaffUser $by, StaffUser $for, string $password = self::NEW): TestResponse
    {
        return $this->actingAs($by)->put("admin/staff-passwords/{$for->id}", [
            'password' => $password, 'password_confirmation' => $password,
        ]);
    }

    public function test_hrd_sets_an_office_password_and_nothing_else_on_the_row(): void
    {
        $office = $this->fieldOffice('DOH');
        DB::table('password_resets')->insert([
            'user_id' => $office->id, 'token_hash' => str_repeat('a', 64), 'expires_at' => '2099-01-01 00:00:00',
        ]);

        $this->setPassword($this->hrdAdmin(), $office)->assertSessionHasNoErrors();

        $after = $office->fresh();
        $this->assertTrue(password_verify(self::NEW, $after->password));
        $this->assertStringStartsWith('$2y$', $after->password);
        $this->assertNotNull($after->password_changed_at);
        $this->assertSame(
            $office->only('name', 'username', 'email', 'fo_rsu', 'type', 'role'),
            $after->only('name', 'username', 'email', 'fo_rsu', 'type', 'role'),
        );
        $this->assertNotNull(DB::table('password_resets')->value('used_at'));

        $audit = DB::table('audit_log')->where('action', 'PASSWORD_RESET')->first();
        $this->assertSame((string) $office->id, (string) $audit->entity_id);
        $this->assertStringNotContainsString(self::NEW, json_encode($audit));
        $this->assertStringNotContainsString('$2y$', json_encode($audit));
    }

    public function test_the_policy_is_applied_with_the_office_username(): void
    {
        $office = $this->fieldOffice('MANILA');
        $hash = $office->password;

        $this->setPassword($this->hrdAdmin(), $office, 'short')->assertSessionHasErrors('password');
        $this->setPassword($this->hrdAdmin(), $office, 'hello-manila-office')->assertSessionHasErrors('password');

        $this->assertSame($hash, $office->fresh()->password);
    }

    public function test_an_hrd_account_cannot_be_reset_without_its_current_password(): void
    {
        $hrd = $this->hrdAdmin();
        $hash = $hrd->password;

        $this->setPassword($hrd, $hrd)->assertNotFound();
        $this->assertSame($hash, $hrd->fresh()->password);
    }

    public function test_the_list_never_carries_a_hash(): void
    {
        $this->fieldOffice('DOH');

        $this->assertStringNotContainsString(
            '$2y$',
            $this->actingAs($this->hrdAdmin())->get('admin/staff-passwords')->assertOk()->getContent(),
        );
    }

    public function test_a_password_set_elsewhere_ends_an_open_session(): void
    {
        $office = $this->fieldOffice('DOH');

        // Real sign-in: actingAs() would pin the user object and hide the change.
        $this->post('login', ['username' => $office->username, 'password' => 'a-sufficiently-long-password']);
        $this->get('admin/dashboard')->assertOk();

        DB::table('users_cscncr')->where('id', $office->id)->update(['password' => bcrypt(self::NEW)]);
        $this->app['auth']->forgetGuards();

        $this->get('admin/dashboard')->assertRedirect(route('login', absolute: false));
    }

    public function test_changing_your_own_password_keeps_you_signed_in(): void
    {
        $office = $this->fieldOffice('DOH');

        $this->post('login', ['username' => $office->username, 'password' => 'a-sufficiently-long-password']);
        $this->get('admin/dashboard')->assertOk();
        $this->app['auth']->forgetGuards();

        $this->put('admin/settings/password', [
            'current_password' => 'a-sufficiently-long-password',
            'password' => self::NEW, 'password_confirmation' => self::NEW,
        ])->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();

        $this->get('admin/dashboard')->assertOk();
    }

    // ------------------------------------------------------------ maintenance

    public function test_the_switch_closes_and_reopens_the_public_site_and_is_audited(): void
    {
        $hrd = $this->hrdAdmin();

        $this->actingAs($hrd)->put('admin/site-maintenance', ['enabled' => true, 'title' => 'Back soon'])->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
        $this->get('/')->assertStatus(503)->assertSee('Back soon');

        $this->actingAs($hrd)->put('admin/site-maintenance', ['enabled' => false])->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
        $this->get('/')->assertOk();

        $this->assertSame(
            ['MAINTENANCE_ENABLED', 'MAINTENANCE_DISABLED'],
            DB::table('audit_log')->where('action', 'like', 'MAINTENANCE%')->orderBy('id')->pluck('action')->all(),
        );
        $this->assertSame('cscncr.hrd', DB::table('system_settings')->where('setting_key', 'maintenance_mode')->value('updated_by'));
    }

    /** The legacy public page echoes these columns raw. */
    public function test_the_copy_is_stored_encoded_and_shown_decoded(): void
    {
        $this->actingAs($this->hrdAdmin())->put('admin/site-maintenance', [
            'enabled' => true,
            'title'   => 'We\'ll be back <script>alert(1)</script>',
            'eta'     => '" onmouseover="x',
        ]);

        $stored = DB::table('system_settings')->pluck('setting_value', 'setting_key');
        $this->assertSame('We&#039;ll be back alert(1)', $stored['maintenance_title']);
        $this->assertSame('&quot; onmouseover=&quot;x', $stored['maintenance_eta']);
        $this->assertSame('We\'ll be back alert(1)', MaintenanceMode::settings()['title']);
    }

    // --------------------------------------------------------------- calendar

    /** @return array<string, string> */
    private function entry(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Planning', 'start' => '2026-01-31T08:00', 'end' => '2026-01-31T17:00', 'color' => '#2196F3',
        ], $overrides);
    }

    private function event(): HrdCalendarEvent
    {
        return HrdCalendarEvent::forceCreate([
            'title' => 'Planning', 'start' => '2026-01-31 08:00:00', 'end' => '2026-01-31 17:00:00', 'color' => '#2196F3',
        ]);
    }

    public function test_the_month_shows_trainings_and_entries_that_overlap_it(): void
    {
        $this->training('Spans the edge', '2026-02-27', '2026-03-02', '400');
        $this->training('Long gone', '2026-01-05', '2026-01-06', '400');
        $this->event();

        $this->actingAs($this->hrdAdmin())->get('admin/hrd-calendar?month=2026-03')->assertInertia(
            fn (AssertableInertia $page) => $page
                ->component('hrd-calendar/Index')
                ->where('from', '2026-03-01')
                ->where('to', '2026-04-04')
                ->has('trainings', 1)
                ->has('events', 0)
        );
        $this->actingAs($this->hrdAdmin())->get('admin/hrd-calendar?month=2026-01')
            ->assertInertia(fn (AssertableInertia $page) => $page->has('events', 1)->has('trainings', 1));
    }

    public function test_a_monthly_entry_on_the_31st_stays_at_the_end_of_the_month(): void
    {
        $this->actingAs($this->hrdAdmin())->post('admin/hrd-calendar', $this->entry(['recurrence' => 'monthly']))
            ->assertSessionHasNoErrors();

        $starts = DB::table('hrd_calendar')->orderBy('start')->pluck('start');
        $this->assertCount(49, $starts);
        $this->assertSame(
            ['2026-01-31 08:00:00', '2026-02-28 08:00:00', '2026-03-31 08:00:00'],
            $starts->take(3)->all(),
        );
    }

    public function test_an_entry_can_be_edited_and_later_copies_deleted(): void
    {
        $hrd = $this->hrdAdmin();
        $this->actingAs($hrd)->post('admin/hrd-calendar', $this->entry(['recurrence' => 'annually']));
        $this->actingAs($hrd)->post('admin/hrd-calendar', $this->entry(['title' => 'Unrelated']));

        $third = HrdCalendarEvent::query()->where('title', 'Planning')->orderBy('start')->skip(2)->first();
        $this->actingAs($hrd)->delete("admin/hrd-calendar/{$third->id}?future=1");
        $this->assertSame(2, HrdCalendarEvent::query()->where('title', 'Planning')->count());
        $this->assertSame(1, HrdCalendarEvent::query()->where('title', 'Unrelated')->count());

        $first = HrdCalendarEvent::query()->where('title', 'Planning')->orderBy('start')->first();
        $this->actingAs($hrd)->put("admin/hrd-calendar/{$first->id}", $this->entry(['title' => 'Moved']))->assertSessionHasNoErrors();
        $this->assertSame('Moved', $first->fresh()->title);

        $this->actingAs($hrd)->put("admin/hrd-calendar/{$first->id}", $this->entry(['end' => '2026-01-30T08:00']))
            ->assertSessionHasErrors('end');
    }
}
