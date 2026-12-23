<?php

namespace Tests\Feature;

use App\Models\StaffUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

/**
 * Staff sign-in against the legacy `users_cscncr` table.
 *
 * Two things are being pinned here. The first is that login works at all by
 * USERNAME against the bcrypt hashes already in that table. The second matters
 * more: that otrs_v2 never writes to it. The starter kit shipped routes that
 * would have rewritten a staff row's name and email, set a password outside the
 * legacy password policy, and — via DELETE settings/profile — deleted a staff
 * account outright. Those are gone, and these tests fail if any of them returns.
 */
class StaffAuthTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The dashboard counts registrations, so both legacy tables must exist.
        $this->createTrainingsTable();
        $this->createParticipantsTable();
    }


    // =====================================================================
    // SIGNING IN
    // =====================================================================

    public function test_a_staff_member_signs_in_with_their_username(): void
    {
        $staff = $this->makeStaff();

        $this->post('/login', [
            'username' => 'cscncr.hrd',
            'password' => 'a-sufficiently-long-password',
        ])->assertRedirect();

        $this->assertAuthenticatedAs($staff);
    }

    public function test_the_existing_bcrypt_hashes_are_accepted(): void
    {
        // The 25 live rows are $2y$ bcrypt at 60 characters, written by the
        // legacy app. They must verify unchanged.
        $hash = password_hash('a-sufficiently-long-password', PASSWORD_BCRYPT);
        $this->assertStringStartsWith('$2y$', $hash);

        $this->makeStaff(['password' => $hash]);

        $this->post('/login', [
            'username' => 'cscncr.hrd',
            'password' => 'a-sufficiently-long-password',
        ]);

        $this->assertAuthenticated();
    }

    public function test_a_wrong_password_is_refused(): void
    {
        $this->makeStaff();

        $this->post('/login', [
            'username' => 'cscncr.hrd',
            'password' => 'not-the-password',
        ])->assertSessionHasErrors();

        $this->assertGuest();
    }

    public function test_an_unknown_username_is_refused(): void
    {
        $this->makeStaff();

        $this->post('/login', [
            'username' => 'nobody',
            'password' => 'a-sufficiently-long-password',
        ])->assertSessionHasErrors();

        $this->assertGuest();
    }

    public function test_an_email_address_is_not_accepted_as_the_identifier(): void
    {
        // Authentication is by username; the email column exists but is not a
        // credential.
        $this->makeStaff();

        $this->post('/login', [
            'username' => 'ncr.hrd@csc.gov.ph',
            'password' => 'a-sufficiently-long-password',
        ])->assertSessionHasErrors();

        $this->assertGuest();
    }

    public function test_a_signed_in_member_of_staff_reaches_an_authenticated_page(): void
    {
        // /dashboard rather than /documents: both sit behind the same auth
        // middleware, but the document module needs tables this class does not
        // build, which would mask an auth failure as a 500.
        $this->actingAs($this->makeStaff())->get('/dashboard')->assertOk();
    }

    public function test_an_anonymous_visitor_is_sent_to_sign_in(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/documents')->assertRedirect('/login');
    }

    public function test_signing_out_works(): void
    {
        $this->actingAs($this->makeStaff())->post('/logout');

        $this->assertGuest();
    }

    // =====================================================================
    // THE TABLE MUST NEVER BE WRITTEN TO
    // =====================================================================

    public function test_there_is_no_route_to_delete_a_staff_account(): void
    {
        // The starter kit's DELETE settings/profile would have removed the
        // signed-in user's row from the legacy credentials table.
        $this->actingAs($this->makeStaff())
            ->delete('/settings/profile')
            ->assertNotFound();

        $this->assertSame(1, StaffUser::query()->count());
    }

    public function test_there_is_no_route_to_rewrite_a_staff_profile(): void
    {
        $this->actingAs($this->makeStaff())
            ->patch('/settings/profile', ['name' => 'Changed', 'email' => 'x@example.com'])
            ->assertNotFound();

        $this->assertSame('CSC NCR - Human Resource Division', StaffUser::query()->sole()->name);
    }

    public function test_there_is_no_route_to_change_a_password(): void
    {
        // Password changes stay in the legacy admin, which enforces the policy
        // and writes an audit entry.
        $staff = $this->makeStaff();
        $before = $staff->password;

        $this->actingAs($staff)
            ->put('/settings/password', [
                'current_password' => 'a-sufficiently-long-password',
                'password' => 'a-brand-new-long-password',
                'password_confirmation' => 'a-brand-new-long-password',
            ])
            ->assertNotFound();

        $this->assertSame($before, $staff->fresh()->password);
    }

    public function test_self_service_registration_is_disabled(): void
    {
        // Leaving this on would let anyone on the internet create a staff login.
        $this->createStaffTable();

        $this->get('/register')->assertNotFound();

        $this->post('/register', [
            'name' => 'Intruder',
            'username' => 'intruder',
            'email' => 'intruder@example.com',
            'password' => 'a-sufficiently-long-password',
            'password_confirmation' => 'a-sufficiently-long-password',
        ])->assertNotFound();

        $this->assertSame(0, StaffUser::query()->count());
    }

    public function test_password_reset_is_disabled(): void
    {
        $this->get('/forgot-password')->assertNotFound();
        $this->post('/forgot-password', ['email' => 'ncr.hrd@csc.gov.ph'])->assertNotFound();
    }

    public function test_remember_me_is_disabled_so_nothing_is_written_to_the_row(): void
    {
        // The table has no remember_token column; Laravel would otherwise try to
        // write one on login.
        $staff = $this->makeStaff();

        $this->assertNull($staff->getRememberTokenName());

        $this->post('/login', [
            'username' => 'cscncr.hrd',
            'password' => 'a-sufficiently-long-password',
            'remember' => 'on',
        ]);

        $this->assertAuthenticated();
    }

    public function test_repeated_failed_attempts_are_throttled(): void
    {
        // Covered by the starter kit's own AuthenticationTest before it was
        // removed; kept here because brute-forcing a staff login is the one
        // attack this screen is directly exposed to.
        $this->makeStaff();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/login', [
                'username' => 'cscncr.hrd',
                'password' => 'wrong-password',
            ]);
        }

        $this->post('/login', [
            'username' => 'cscncr.hrd',
            'password' => 'wrong-password',
        ])->assertTooManyRequests();

        $this->assertGuest();
    }

    // =====================================================================
    // AUTHORISATION — the Document module is HRD only
    // =====================================================================

    public function test_a_field_office_account_cannot_reach_the_document_module(): void
    {
        // All 25 accounts can sign in. Only the HRD administrator may touch
        // documents, exactly as the legacy admin/hrd/ guard enforces. Without
        // this, signing in as any field office would grant full document access.
        $fieldOffice = $this->fieldOffice();

        foreach ([
            ['get', '/documents'],
            ['get', '/documents/create'],
            ['get', '/documents/1'],
            ['get', '/documents/1/edit'],
            ['post', '/documents'],
            ['put', '/documents/1'],
            ['delete', '/documents/1'],
            ['post', '/documents/1/activate'],
            ['post', '/documents/1/archive'],
            ['post', '/documents/1/revoke'],
            ['post', '/documents/1/restore'],
        ] as [$method, $uri]) {
            $this->actingAs($fieldOffice)
                ->{$method}($uri)
                ->assertForbidden();
        }
    }

    public function test_an_anonymous_visitor_cannot_reach_the_document_module(): void
    {
        $this->get('/documents')->assertRedirect('/login');
    }

    public function test_a_field_office_account_can_still_sign_in_and_use_the_dashboard(): void
    {
        // The gate is on documents, not on signing in — field offices have their
        // own work in the legacy app.
        $fieldOffice = $this->fieldOffice();

        $this->actingAs($fieldOffice)->get('/dashboard')->assertOk();
    }

    // =====================================================================
    // ROLES
    // =====================================================================

    public function test_the_hrd_administrator_is_recognised(): void
    {
        $this->assertTrue($this->makeStaff(['role' => 'admin', 'type' => 'hrd'])->isHrdAdmin());
    }

    public function test_the_role_check_is_case_insensitive(): void
    {
        // The legacy guards compare case-insensitively and redirect to each
        // other, so disagreeing here would cause a redirect loop.
        $this->assertTrue($this->makeStaff(['role' => 'Admin', 'type' => 'HRD'])->isHrdAdmin());
    }

    public function test_a_field_office_account_is_not_an_hrd_administrator(): void
    {
        $staff = $this->makeStaff(['username' => 'doh', 'role' => 'user', 'type' => 'doh']);

        $this->assertFalse($staff->isHrdAdmin());
        $this->assertSame('DOH', $staff->officeCode());
    }
}
