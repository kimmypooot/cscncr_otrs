<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

/** Addresses in emails already sent, bookmarks and printed codes must keep working. */
class MovedAddressTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use RefreshDatabase;

    public function test_an_earlier_address_goes_to_the_new_one(): void
    {
        foreach ([
            '/dashboard'                        => '/admin/dashboard',
            '/documents/5/edit?from=list&x=1'   => '/admin/documents/5/edit?from=list&x=1',
            '/trainings/7/participants?page=2'  => '/admin/trainings/7/participants?page=2',
            '/participants'                     => '/admin/all-participants',
            '/participants/9'                   => '/admin/participants/9',
            '/my-trainings'                     => '/participant/my-trainings',
            '/my-trainings/register'            => '/participant/my-trainings/register',
            '/my-trainings/9/files/certificate' => '/participant/my-trainings/9/files/certificate',
            '/admin'                            => '/admin/dashboard',
            '/participant'                      => '/participant/my-trainings',
        ] as $old => $new) {
            $response = $this->get($old)->assertStatus(307);
            $this->assertSame(url($new), $response->headers->get('Location'), $old);
        }
    }

    public function test_a_form_opened_before_the_move_is_still_sent(): void
    {
        $this->post('/my-trainings/sign-out')->assertStatus(307)->assertRedirect('/participant/my-trainings/sign-out');
        $this->put('/settings/password')->assertStatus(307)->assertRedirect('/admin/settings/password');
    }

    public function test_an_address_that_never_existed_is_not_found(): void
    {
        foreach (['/no-such-page', '/admin/no-such-page', '/participant/no-such-page', '/admin/admin/dashboard', '//example.com'] as $address) {
            $this->get($address)->assertNotFound();
        }
    }

    public function test_a_visitor_is_still_asked_to_log_in(): void
    {
        $this->followingRedirects()->get('/dashboard')->assertInertia(fn ($page) => $page->component('auth/Login'));
    }

    /** The old OTRS answers for its own files under /admin, before a page of this site is looked for. */
    public function test_no_staff_page_has_the_address_of_a_page_of_the_old_otrs(): void
    {
        $pages = ['add_participant', 'change_pw', 'connect', 'forgot_pw', 'hrd', 'index', 'login', 'participants', 'proof_payment', 'reset_password', 'serve_output'];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $this->assertNotContains($route->uri(), array_map(fn (string $page): string => 'admin/' . $page, $pages));
        }
    }

    public function test_every_page_behind_the_staff_login_is_under_admin(): void
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (in_array('auth', $route->gatherMiddleware(), true)) {
                $this->assertStringStartsWith('admin/', $route->uri());
            }
        }
    }
}
