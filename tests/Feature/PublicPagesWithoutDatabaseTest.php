<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Training;
use App\Services\MaintenanceMode;
use App\Support\SiteVisits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

/**
 * Home and Trainings must not open a database connection for each visitor: the
 * host allows 20 new ones a second, and registering and checking in need them.
 */
final class PublicPagesWithoutDatabaseTest extends TestCase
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
        $this->createSystemSettingsTable();
        MaintenanceMode::flush();
    }

    protected function tearDown(): void
    {
        MaintenanceMode::flush();
        parent::tearDown();
    }

    private function training(int $slots = 16): Training
    {
        return Training::forceCreate([
            'name'       => 'Supervisory Development Course',
            'start_date' => now()->addMonth()->toDateString(),
            'end_date'   => now()->addMonth()->toDateString(),
            'slots'      => $slots,
            'status'     => Training::STATUS_PUBLISHED,
        ]);
    }

    /** A different browser, in a new PHP process: only the shared copy is left. */
    private function newVisitor(): void
    {
        $this->flushSession();
        (new \ReflectionProperty(MaintenanceMode::class, 'cache'))->setValue(null, null);
    }

    public function test_new_visitors_do_not_use_the_database(): void
    {
        $this->training();

        foreach (['home', 'trainings.index', 'public.help', 'public.privacy', 'public.terms'] as $page) {
            $this->get(route($page))->assertOk();
        }

        DB::enableQueryLog();

        foreach (['home', 'trainings.index', 'public.help', 'public.privacy', 'public.terms'] as $page) {
            $this->newVisitor();
            $this->get(route($page))->assertOk();
            $this->assertSame([], DB::getQueryLog(), $page);
        }
    }

    public function test_a_change_by_hrd_shows_at_once(): void
    {
        $training = $this->training();
        $register = fn (int $count) => $this->get(route('trainings.index'))->assertInertia(
            fn (AssertableInertia $page) => $page->has('register', $count));

        $register(1);
        $training->forceFill(['status' => Training::STATUS_UNPUBLISHED])->save();
        $register(0);
    }

    public function test_slots_taken_show_after_the_copy_is_too_old(): void
    {
        $training = $this->training(16);
        $slots = fn (int $left) => $this->get(route('trainings.index'))->assertInertia(
            fn (AssertableInertia $page) => $page->where('register.0.slots', $left));

        $slots(16);
        DB::table('trainings')->where('id', $training->id)->update(['slots' => 15]);
        $slots(16);
        $this->travel(80)->seconds();
        $slots(15);
    }

    public function test_closing_the_site_here_closes_it_at_once(): void
    {
        $this->get(route('home'))->assertOk();
        MaintenanceMode::save(true, '', '', '', 'hrd');
        $this->get(route('home'))->assertStatus(503);
        MaintenanceMode::save(false, '', '', '', 'hrd');
        $this->get(route('home'))->assertOk();
    }

    public function test_closing_the_site_in_the_old_otrs_closes_it_within_the_time(): void
    {
        $this->get(route('home'))->assertOk();
        DB::table('system_settings')->upsert([['setting_key' => 'maintenance_mode', 'setting_value' => '1']], ['setting_key'], ['setting_value']);
        $this->newVisitor();
        $this->travel(80)->seconds();
        $this->get(route('home'))->assertStatus(503);
    }

    public function test_every_visit_is_counted_once(): void
    {
        $visits = fn (int $count) => $this->get(route('home'))->assertInertia(
            fn (AssertableInertia $page) => $page->where('visits.today', $count)->where('visits.total', $count));

        $visits(1);
        $visits(1);
        $this->newVisitor();
        $visits(2);
        $this->newVisitor();
        $visits(3);

        SiteVisits::save();
        SiteVisits::save();
        $this->assertSame(3, (int) DB::table('site_visits')->sum('visits'));
        $visits(3);
    }

    public function test_visits_left_by_a_failure_are_added_the_next_time(): void
    {
        $day = now('Asia/Manila')->toDateString();
        $this->get(route('home'))->assertOk();
        SiteVisits::save();
        file_put_contents(config('otrs.visits_dir') . "/{$day}.count-abcd1234", '....');

        SiteVisits::save();

        $this->assertSame(5, (int) DB::table('site_visits')->sum('visits'));
    }
}
