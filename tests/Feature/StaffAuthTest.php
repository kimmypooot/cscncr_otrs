<?php

namespace Tests\Feature;

use App\Models\StaffUser;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Features;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

/**
 * Staff sign-in against the legacy `users_cscncr` table.
 *
 * Two things are being pinned here. The first is that login works at all by
 * USERNAME against the bcrypt hashes already in that table. The second matters
 * more: that otrs_v2 writes NOTHING to it except a password.
 *
 * The starter kit shipped routes that would have rewritten a staff row's name
 * and email, set a password outside the legacy password policy, and — via
 * DELETE settings/profile — deleted a staff account outright. The first and
 * third are still gone and these tests fail if either returns. The second has
 * been replaced, deliberately and narrowly: the password module (see
 * routes/passwords.php, PasswordChangeTest and PasswordResetTest) may write
 * `password` and `password_changed_at`, enforcing the legacy policy and writing
 * an audit entry. The starter kit's own route did neither and is not what came
 * back.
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
        $this->createHrdDocumentsTable();
        $this->createAuditLogTable();
        $this->createSystemSettingsTable();
        $this->createExclusiveRegistrationsTable();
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
        $this->actingAs($this->makeStaff())->get('/admin/dashboard')->assertOk();
    }

    public function test_an_anonymous_visitor_is_sent_to_sign_in(): void
    {
        $this->get('/admin/dashboard')->assertRedirect('/login');
        $this->get('/admin/documents')->assertRedirect('/login');
    }

    public function test_signing_out_works(): void
    {
        $this->actingAs($this->makeStaff())->post('/logout');

        $this->assertGuest();
    }

    /** On a shared computer, Back after Log out must not show participants again. */
    public function test_signing_out_makes_earlier_pages_unreadable(): void
    {
        $this->actingAs($this->makeStaff())->post('/logout')->assertRedirect('/');

        $this->assertTrue($this->get('/')->inertiaPage()['clearHistory'] ?? false);
    }

    // =====================================================================
    // THE TABLE MUST NEVER BE WRITTEN TO
    // =====================================================================

    public function test_there_is_no_route_to_delete_a_staff_account(): void
    {
        // The starter kit's DELETE settings/profile would have removed the
        // signed-in user's row from the legacy credentials table.
        $this->actingAs($this->makeStaff())
            ->delete('/admin/settings/profile')
            ->assertNotFound();

        $this->assertSame(1, StaffUser::query()->count());
    }

    public function test_there_is_no_route_to_rewrite_a_staff_profile(): void
    {
        $this->actingAs($this->makeStaff())
            ->patch('/admin/settings/profile', ['name' => 'Changed', 'email' => 'x@example.com'])
            ->assertNotFound();

        $this->assertSame('CSC NCR - Human Resource Division', StaffUser::query()->sole()->name);
    }

    public function test_a_password_change_goes_through_the_ported_policy(): void
    {
        // Changing a password IS now permitted — it is the one sanctioned write
        // to this table. What is pinned here is that it is the PORTED route and
        // not the starter kit's: the starter kit applied Laravel's 8-character
        // default and wrote no audit entry, so a password the legacy app would
        // have refused was settable. PasswordChangeTest covers the rest.
        $staff = $this->makeStaff();
        $before = $staff->password;

        $this->actingAs($staff)
            ->put('/admin/settings/password', [
                'current_password' => 'a-sufficiently-long-password',
                'password' => 'elevenchars',
                'password_confirmation' => 'elevenchars',
            ])
            ->assertSessionHasErrors('password');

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

    public function test_fortifys_own_password_reset_feature_stays_disabled(): void
    {
        // Password reset exists, but as the ported flow in routes/passwords.php
        // — NOT as Fortify's feature, which keys its tokens on the email column
        // and applies Password::default() at 8 characters. Enabling it would
        // register a second, weaker path at these same URLs.
        $this->assertFalse(Features::enabled(Features::resetPasswords()));

        // Fortify's handler expects an 'email' field and no username; the ported
        // form requires both, so a Fortify-shaped request is refused outright.
        $this->post('/forgot-password', ['email' => 'ncr.hrd@csc.gov.ph'])
            ->assertSessionHasErrors('username');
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
            ['get', '/admin/documents'],
            ['get', '/admin/documents/create'],
            ['get', '/admin/documents/1'],
            ['get', '/admin/documents/1/edit'],
            ['post', '/admin/documents'],
            ['put', '/admin/documents/1'],
            ['delete', '/admin/documents/1'],
            ['post', '/admin/documents/1/activate'],
            ['post', '/admin/documents/1/archive'],
            ['post', '/admin/documents/1/revoke'],
            ['post', '/admin/documents/1/restore'],
        ] as [$method, $uri]) {
            $this->actingAs($fieldOffice)
                ->{$method}($uri)
                ->assertForbidden();
        }
    }

    public function test_an_anonymous_visitor_cannot_reach_the_document_module(): void
    {
        $this->get('/admin/documents')->assertRedirect('/login');
    }

    public function test_a_field_office_account_can_still_sign_in_and_use_the_dashboard(): void
    {
        // The gate is on documents, not on signing in — field offices have their
        // own work in the legacy app.
        $fieldOffice = $this->fieldOffice();

        $this->actingAs($fieldOffice)->get('/admin/dashboard')->assertOk();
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

    public function test_sign_ins_failures_and_sign_outs_are_audited(): void
    {
        $staff = $this->hrdAdmin();

        $this->post('/login', ['username' => $staff->username, 'password' => 'not-the-password']);
        event(new Login('web', $staff, false));
        $this->actingAs($staff)->post('/logout');

        $rows = DB::table('audit_log')->orderBy('id')->get();
        $this->assertSame(['LOGIN_FAILED', 'LOGIN_SUCCESS', 'LOGOUT'], $rows->pluck('action')->all());
        $this->assertSame([$staff->username], $rows->pluck('actor')->unique()->values()->all());
        $this->assertStringNotContainsString('not-the-password', $rows->toJson());
    }

    public function test_an_idle_or_day_long_session_is_ended(): void
    {
        $this->actingAs($this->hrdAdmin());
        $this->get('/admin/dashboard')->assertOk();
        $this->travel(29)->minutes();
        $this->get('/admin/dashboard')->assertOk();
        $this->travel(31)->minutes();
        $this->get('/admin/dashboard')->assertRedirect('/login')->assertSessionHas('status');

        $this->actingAs($this->hrdAdmin());
        $this->withSession(['staff_started' => now()->subHours(13)->getTimestamp(), 'staff_last_seen' => now()->getTimestamp()])
            ->get('/admin/dashboard')->assertRedirect('/login');
    }
}
