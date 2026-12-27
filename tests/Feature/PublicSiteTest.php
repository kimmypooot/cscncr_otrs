<?php

namespace Tests\Feature;

use App\Models\Training;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

/**
 * The public site.
 *
 * The rule that matters here is the publish gate: the legacy site shows
 * `status = 'Active'` and nothing else, and these pages must not widen that.
 * Which programmes the public can see is the office's decision, so a change
 * that leaks an inactive row is a real fault, not a cosmetic one.
 *
 * `trainings` is a legacy table with no Laravel migration, so it is rebuilt
 * here in the in-memory SQLite database phpunit.xml pins tests to.
 */
class PublicSiteTest extends TestCase
{
    use CreatesStaffUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('trainings', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 254);
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('link', 254)->nullable();
            $table->date('deadline')->nullable();
            $table->string('location', 254)->nullable();
            $table->string('fee', 12)->nullable();
            $table->string('mode', 16)->nullable();
            $table->string('special_event', 12)->nullable();
            $table->string('status_trng', 254)->nullable();
            $table->text('target')->nullable();
            $table->string('level', 64)->nullable();
            $table->integer('slots')->nullable();
            $table->text('description')->nullable();
            $table->string('status', 24)->nullable();
            $table->boolean('allow_late_registration')->default(false);
            $table->string('pillar', 64)->default('');
        });
    }

    private function makeTraining(array $overrides = []): Training
    {
        // forceCreate, because the model stays fully guarded on purpose: this
        // app does not write trainings outside tests.
        return Training::forceCreate(array_merge([
            'name'        => 'Supervisory Development Program Course 5',
            'start_date'  => now()->addMonth()->toDateString(),
            'end_date'    => now()->addMonth()->addDay()->toDateString(),
            'deadline'    => now()->addWeeks(3)->toDateString(),
            'location'    => 'Webinar Format',
            'fee'         => '3,200',
            'mode'        => 'Online',
            'status_trng' => Training::CYCLE_ONGOING_REGISTRATION,
            'target'      => 'Line Managers and Supervisors',
            'level'       => 'Leadership and Management',
            'slots'       => 16,
            'description' => 'Elevates supervisors and managers.',
            'status'      => 'Active',
        ], $overrides));
    }

    // =====================================================================
    // THE PUBLISH GATE
    // =====================================================================

    public function test_only_active_trainings_are_published(): void
    {
        $this->makeTraining(['name' => 'Published course', 'status' => 'Active']);
        $this->makeTraining(['name' => 'Hidden course', 'status' => 'Inactive']);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('public/Landing')
                ->has('register', 1)
                ->where('register.0.name', 'Published course'));
    }

    public function test_an_inactive_training_is_invisible_even_mid_registration(): void
    {
        // This is the live production state: rows still marked "Ongoing
        // Registration" whose `status` is Inactive. status_trng must never
        // publish anything by itself.
        $this->makeTraining([
            'status'      => 'Inactive',
            'status_trng' => Training::CYCLE_ONGOING_REGISTRATION,
        ]);

        $this->get('/')->assertInertia(fn ($page) => $page->where('register', []));
        $this->get('/trainings')->assertInertia(fn ($page) => $page->where('register', []));
    }

    public function test_the_publish_gate_is_not_leaked_to_the_client(): void
    {
        // Sending `status` would only invite a client-side filter duplicating a
        // decision the server already made.
        $this->makeTraining();

        $this->get('/')->assertInertia(fn ($page) => $page->missing('register.0.status'));
    }

    public function test_the_public_pages_need_no_authentication(): void
    {
        $this->makeTraining();

        $this->get('/')->assertOk();
        $this->get('/trainings')->assertOk();
    }

    public function test_the_help_page_is_public_and_separate_from_the_staff_guide(): void
    {
        $this->get('/help-and-contact')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('public/Help'));
    }

    // =====================================================================
    // THE EMPTY STATE — the live state as of 2026-12-22
    // =====================================================================

    public function test_the_register_is_empty_when_nothing_is_published(): void
    {
        $this->makeTraining(['status' => 'Inactive']);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('register', []));
    }

    public function test_the_landing_page_renders_with_no_trainings_at_all(): void
    {
        $this->get('/')->assertOk();
        $this->get('/trainings')->assertOk();
    }

    // =====================================================================
    // PRESENTATION
    // =====================================================================

    public function test_a_same_month_range_collapses_the_month(): void
    {
        $this->makeTraining([
            'start_date' => '2026-03-02',
            'end_date'   => '2026-03-05',
        ]);

        $this->get('/')->assertInertia(fn ($page) => $page
            ->where('register.0.date_range', 'March 02-05, 2026'));
    }

    public function test_a_single_day_programme_shows_one_date(): void
    {
        $this->makeTraining([
            'start_date' => '2026-03-02',
            'end_date'   => '2026-03-02',
        ]);

        $this->get('/')->assertInertia(fn ($page) => $page
            ->where('register.0.date_range', 'March 02, 2026'));
    }

    public function test_a_range_crossing_months_keeps_both(): void
    {
        $this->makeTraining([
            'start_date' => '2026-03-30',
            'end_date'   => '2026-04-02',
        ]);

        $this->get('/')->assertInertia(fn ($page) => $page
            ->where('register.0.date_range', 'March 30, 2026 - April 02, 2026'));
    }

    public function test_fee_is_display_text_and_blank_means_no_fee(): void
    {
        // The column is a VARCHAR holding values like "3,200"; it is never
        // arithmetic.
        $this->makeTraining(['fee' => '3,200']);
        $this->get('/')->assertInertia(fn ($page) => $page->where('register.0.fee_label', '₱3,200'));

        // The old OTRS also stored it without the comma.
        Training::query()->update(['fee' => '3200']);
        $this->get('/')->assertInertia(fn ($page) => $page->where('register.0.fee_label', '₱3,200'));

        Training::query()->delete();

        $this->makeTraining(['fee' => '']);
        $this->get('/')->assertInertia(fn ($page) => $page->where('register.0.fee_label', 'Free'));
    }

    public function test_a_past_deadline_reads_as_closed(): void
    {
        $this->makeTraining(['deadline' => now()->subDay()->toDateString()]);

        $this->get('/')->assertInertia(fn ($page) => $page
            ->where('register.0.registration_closed', true)
            ->where('register.0.days_until_deadline', null));
    }

    public function test_a_future_deadline_reports_days_remaining(): void
    {
        $this->makeTraining(['deadline' => now('Asia/Manila')->addDays(5)->toDateString()]);

        $this->get('/')->assertInertia(fn ($page) => $page
            ->where('register.0.registration_closed', false)
            ->where('register.0.days_until_deadline', 5));
    }

    public function test_the_soonest_training_comes_first_and_finished_ones_last(): void
    {
        $on = fn (int $days): array => ['start_date' => now('Asia/Manila')->addDays($days)->toDateString(), 'end_date' => now('Asia/Manila')->addDays($days + 1)->toDateString()];
        $this->makeTraining(['name' => 'No date yet', 'start_date' => null, 'end_date' => null]);
        $this->makeTraining(['name' => 'Finished', ...$on(-30)]);
        $this->makeTraining(['name' => 'Later', 'deadline' => now()->addDay()->toDateString(), ...$on(40)]);
        $this->makeTraining(['name' => 'Soon, closes later', 'deadline' => now()->addDays(9)->toDateString(), ...$on(10)]);
        $this->makeTraining(['name' => 'Soon, closes first', 'deadline' => now()->addDays(5)->toDateString(), ...$on(10)]);
        $this->makeTraining(['name' => 'Ends today', ...$on(-1)]);

        $order = ['Ends today', 'Soon, closes first', 'Soon, closes later', 'Later', 'No date yet', 'Finished'];

        foreach (['/', '/trainings'] as $page) {
            $this->get($page)->assertInertia(fn ($inertia) => $inertia->where('register', fn ($register) => collect($register)->pluck('name')->all() === $order));
        }
        $this->assertSame($order, Training::query()->published()->soonestFirst()->pluck('name')->all());
    }

    public function test_the_register_page_sends_the_filter_vocabulary(): void
    {
        $this->makeTraining();

        $this->get('/trainings')->assertInertia(fn ($page) => $page
            ->component('public/Trainings')
            ->has('filters.levels', 3)
            ->has('filters.modes', 2));
    }

    public function test_a_full_training_is_not_offered_for_registration(): void
    {
        $training = $this->makeTraining(['slots' => 0]);

        $this->get(route('trainings.index'))->assertInertia(fn ($page) => $page->where('register.0.slots', 0));
        $this->get(route('registration.create', $training))->assertInertia(fn ($page) => $page
            ->component('public/RegistrationClosed')
            ->where('reason', 'This training is full. You can join the waitlist, or choose another schedule.'));
    }

    public function test_the_home_page_counts_each_browser_once_a_day(): void
    {
        $this->travelTo('2026-06-30 09:00:00');
        $counts = fn (int $today, int $total) => $this->get(route('home'))->assertInertia(
            fn ($page) => $page->where('visits.today', $today)->where('visits.total', $total)
        );

        $counts(1, 1);
        $counts(1, 1);
        $this->flushSession();
        $counts(2, 2);
        $this->travelTo('2026-07-01 09:00:00');
        $counts(1, 3);

        // Signed-in staff see the figures without adding to them.
        $this->flushSession();
        $this->actingAs($this->hrdAdmin())->get(route('visitors.index'))->assertInertia(
            fn ($page) => $page->component('visitors/Index')->where('visits.total', 3)->where('month', 1)->where('days.0.count', 1)
        );
    }
}
