<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

class ErrorPageTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use RefreshDatabase;

    public function test_a_missing_page_is_drawn_in_the_site_look(): void
    {
        $this->get('/no-such-page')->assertNotFound()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Error')->where('status', 404));
    }

    public function test_a_field_office_sees_no_access(): void
    {
        $this->actingAs($this->fieldOffice())->get(route('activity-log'))->assertForbidden()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Error')->where('status', 403));
    }

    /** Laravel's own message for a missing record names the model and the id. */
    public function test_a_missing_record_does_not_name_the_model(): void
    {
        $this->createTrainingsTable();

        $this->actingAs($this->hrdAdmin())->get(route('participants.index', 999))->assertNotFound()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Error'))
            ->assertDontSee('App\\\\Models', false)->assertDontSee('No query results');
    }

    public function test_json_requests_still_get_json(): void
    {
        $this->getJson('/no-such-page')->assertNotFound()->assertJsonStructure(['message']);
    }

    public function test_a_failure_does_not_show_its_message(): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->get('/breaks', fn () => throw new RuntimeException('secret detail'));

        $this->get('/breaks')->assertStatus(500)->assertDontSee('secret detail')
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Error')->where('status', 500));
    }

    /** A page in reply to a save would replace the form and what was typed in it. */
    public function test_a_failed_save_does_not_replace_the_form(): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->post('/breaks', fn () => throw new RuntimeException('secret detail'));

        $this->post('/breaks', [], ['X-Inertia' => 'true', 'Accept' => 'text/html, application/xhtml+xml'])->assertStatus(500)
            ->assertHeaderMissing('X-Inertia')->assertDontSee('secret detail');
    }

    /** As when the database is down: what every page shares cannot be read either. */
    public function test_a_failure_while_drawing_the_error_page_falls_back_to_the_plain_one(): void
    {
        config(['app.debug' => false]);
        $this->app->bind(HandleInertiaRequests::class, fn () => new class extends HandleInertiaRequests
        {
            public function share($request): array
            {
                return ['broken' => fn () => throw new RuntimeException('no database')];
            }
        });
        Route::middleware('web')->get('/breaks', fn () => throw new RuntimeException('secret detail'));

        $this->get('/breaks')->assertStatus(500)->assertSee('Server Error')
            ->assertDontSee('no database')->assertDontSee('secret detail');
    }
}
