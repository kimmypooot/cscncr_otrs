<?php

namespace Tests\Feature;

use App\Models\StaffUser;
use App\Services\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

/**
 * A signed-in member of staff changing their own password.
 *
 * Port of admin/hrd/change_pw.php. This is one of only two routes in otrs_v2
 * permitted to write to the legacy `users_cscncr` table, and the tests below
 * are as much about what it must NOT write as about what it does.
 */
class PasswordChangeTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use RefreshDatabase;

    private const CURRENT = 'a-sufficiently-long-password';

    private const NEW = 'a-brand-new-long-passphrase';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createAuditLogTable();
    }

    /** @param array<string,string> $overrides */
    private function change(StaffUser $staff, array $overrides = []): TestResponse
    {
        return $this->actingAs($staff)->put('/admin/settings/password', array_merge([
            'current_password'      => self::CURRENT,
            'password'              => self::NEW,
            'password_confirmation' => self::NEW,
        ], $overrides));
    }

    private function lastAudit(?string $action = null): ?object
    {
        $query = DB::table('audit_log')->latest('id');

        if ($action !== null) {
            $query->where('action', $action);
        }

        return $query->first();
    }

    // =====================================================================
    // THE SCREEN
    // =====================================================================

    public function test_a_signed_in_member_of_staff_can_open_the_form(): void
    {
        $this->actingAs($this->makeStaff())->get('/admin/settings/password')->assertOk();
    }

    public function test_an_anonymous_visitor_cannot_open_the_form(): void
    {
        $this->get('/admin/settings/password')->assertRedirect('/login');
        $this->put('/admin/settings/password')->assertRedirect('/login');
    }

    // =====================================================================
    // THE WRITE
    // =====================================================================

    public function test_a_password_is_changed(): void
    {
        $staff = $this->makeStaff();
        $before = (string) $staff->password;

        $this->change($staff)->assertSessionHasNoErrors();

        $after = (string) $staff->fresh()->password;

        $this->assertNotSame($before, $after);
        $this->assertTrue(password_verify(self::NEW, $after));
        $this->assertFalse(password_verify(self::CURRENT, $after));
    }

    public function test_the_stored_hash_is_still_bcrypt_and_the_legacy_app_can_verify_it(): void
    {
        // All 25 live rows are $2y$ bcrypt at 60 characters. The legacy app
        // reads them with password_verify(), so a hash written here has to be
        // something PHP's bcrypt still recognises — an argon2 hash would lock
        // staff out of the legacy admin, silently and only for the accounts that
        // had changed their password.
        $staff = $this->makeStaff();

        $this->change($staff);

        $hash = (string) $staff->fresh()->password;

        $this->assertStringStartsWith('$2y$', $hash);
        $this->assertSame(60, strlen($hash));
        $this->assertTrue(password_verify(self::NEW, $hash), 'The legacy password_verify() must accept this hash.');
        $this->assertSame('bcrypt', password_get_info($hash)['algoName']);
    }

    public function test_the_password_epoch_is_stamped(): void
    {
        // password_changed_at is what the legacy Security::enforcePasswordEpoch()
        // compares against each session's stored epoch, so stamping it is what
        // logs out every OTHER session already open on this account.
        $staff = $this->makeStaff(['password_changed_at' => null]);

        $this->change($staff);

        $this->assertNotNull($staff->fresh()->password_changed_at);
    }

    public function test_nothing_but_the_password_and_its_epoch_is_written(): void
    {
        // The grant is passwords only. Name, username, email, office and role
        // all stay with the legacy admin.
        $staff = $this->makeStaff();

        $this->change($staff);

        $row = $staff->fresh();

        $this->assertSame('CSC NCR - Human Resource Division', $row->name);
        $this->assertSame('cscncr.hrd', $row->username);
        $this->assertSame('ncr.hrd@csc.gov.ph', $row->email);
        $this->assertSame('hrd', $row->fo_rsu);
        $this->assertSame('hrd', $row->type);
        $this->assertSame('admin', $row->role);
        $this->assertSame(1, StaffUser::query()->count());
    }

    public function test_the_session_stays_signed_in(): void
    {
        // Only OTHER sessions should be forced to re-authenticate; being logged
        // out of the one you just used is a bug, not a precaution.
        $staff = $this->makeStaff();

        $this->change($staff);

        $this->assertAuthenticated();
    }

    // =====================================================================
    // THE POLICY — one policy, and it is not Laravel's default
    // =====================================================================

    public function test_a_password_under_twelve_characters_is_refused(): void
    {
        // Laravel's Password::default() would accept this at 8 characters, which
        // is exactly the gap this policy closes.
        $staff = $this->makeStaff();
        $before = (string) $staff->password;

        $this->change($staff, ['password' => 'elevenchars', 'password_confirmation' => 'elevenchars'])
            ->assertSessionHasErrors('password');

        $this->assertSame($before, $staff->fresh()->password);
    }

    public function test_a_password_containing_the_username_is_refused(): void
    {
        $staff = $this->makeStaff();
        $before = (string) $staff->password;

        $this->change($staff, [
            'password'              => 'my-cscncr.hrd-password',
            'password_confirmation' => 'my-cscncr.hrd-password',
        ])->assertSessionHasErrors('password');

        $this->assertSame($before, $staff->fresh()->password);
    }

    public function test_an_obvious_password_is_refused(): void
    {
        $staff = $this->makeStaff();
        $before = (string) $staff->password;

        $this->change($staff, ['password' => 'password123!', 'password_confirmation' => 'password123!'])
            ->assertSessionHasErrors('password');

        $this->assertSame($before, $staff->fresh()->password);
    }

    public function test_a_mismatched_confirmation_is_refused(): void
    {
        $staff = $this->makeStaff();
        $before = (string) $staff->password;

        $this->change($staff, ['password_confirmation' => 'something-else-entirely'])
            ->assertSessionHasErrors('password');

        $this->assertSame($before, $staff->fresh()->password);
    }

    // =====================================================================
    // THE CURRENT PASSWORD
    // =====================================================================

    public function test_a_wrong_current_password_is_refused(): void
    {
        $staff = $this->makeStaff();
        $before = (string) $staff->password;

        $this->change($staff, ['current_password' => 'not-the-current-password'])
            ->assertSessionHasErrors('current_password');

        $this->assertSame($before, $staff->fresh()->password);
    }

    public function test_a_wrong_current_password_is_audited(): void
    {
        // Repeated failures here are the signature of someone poking at an
        // already-hijacked session, so the attempt itself is the record worth
        // keeping. The legacy form logs this; so must this one.
        $staff = $this->makeStaff();

        $this->change($staff, ['current_password' => 'not-the-current-password']);

        $entry = $this->lastAudit('PASSWORD_CHANGE_FAILED');

        $this->assertNotNull($entry, 'A failed change must leave an audit entry.');
        $this->assertSame('user', $entry->entity_type);
        $this->assertSame((string) $staff->id, $entry->entity_id);
        $this->assertSame('cscncr.hrd', $entry->actor);
    }

    // =====================================================================
    // AUDIT
    // =====================================================================

    public function test_a_successful_change_is_audited(): void
    {
        $staff = $this->makeStaff();

        $this->change($staff);

        $entry = $this->lastAudit('PASSWORD_CHANGED');

        $this->assertNotNull($entry);
        $this->assertSame('user', $entry->entity_type);
        $this->assertSame((string) $staff->id, $entry->entity_id);
        $this->assertSame('cscncr.hrd', $entry->actor);
        $this->assertSame('admin/hrd', $entry->actor_role);
    }

    public function test_the_audit_entry_never_contains_the_password(): void
    {
        $staff = $this->makeStaff();

        $this->change($staff);

        $row = (array) $this->lastAudit('PASSWORD_CHANGED');
        $serialised = implode('|', array_map(fn ($v) => (string) $v, $row));

        $this->assertStringNotContainsString(self::NEW, $serialised, 'The new password leaked into the audit trail.');
        $this->assertStringNotContainsString(self::CURRENT, $serialised, 'The old password leaked into the audit trail.');
        $this->assertStringNotContainsString('$2y$', $serialised, 'A password hash leaked into the audit trail.');
    }

    public function test_the_audit_log_redacts_the_key_names_this_module_uses(): void
    {
        // The service does not pass a password to AuditLog at all, but the
        // request field names are the ones a future caller would most likely
        // hand it by accident, so confirm they are covered by the redaction
        // list rather than assuming.
        $redacted = (new \ReflectionClass(AuditLog::class))
            ->getConstant('REDACTED_KEYS');

        foreach (['password', 'current_password', 'new_password', 'confirm_password', 'token', 'token_hash'] as $key) {
            $this->assertContains($key, $redacted, "AuditLog does not redact '{$key}'.");
        }
    }

    // =====================================================================
    // RATE LIMITING
    // =====================================================================

    public function test_repeated_attempts_are_throttled(): void
    {
        // Mirrors the legacy Security::rateLimit('change_pw', 10, 300) — and
        // keys on the AUTHENTICATED USER, not the IP, so one member of staff
        // guessing cannot lock out everyone else behind the same office NAT.
        $staff = $this->makeStaff();

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->change($staff, ['current_password' => 'wrong'])->assertStatus(302);
        }

        $this->change($staff, ['current_password' => 'wrong'])->assertTooManyRequests();
    }

    // =====================================================================
    // SIGNING IN MUST STILL NOT WRITE
    // =====================================================================

    public function test_signing_in_does_not_rewrite_the_stored_hash(): void
    {
        // config/hashing.php sets rehash_on_login => false. With the framework
        // default of true, SessionGuard calls
        // EloquentUserProvider::rehashPasswordIfRequired(), which does
        // forceFill(['password' => ...])->save() whenever needsRehash() is true
        // — and it is true for every legacy row, because they were written at
        // bcrypt cost 10 while this app's hasher is configured for cost 12. Every
        // successful login was therefore an unaudited write to the credentials
        // table.
        $hash = password_hash(self::CURRENT, PASSWORD_BCRYPT, ['cost' => 10]);

        $staff = $this->makeStaff(['password' => $hash]);

        $this->post('/login', [
            'username' => 'cscncr.hrd',
            'password' => self::CURRENT,
        ]);

        $this->assertAuthenticated();
        $this->assertSame($hash, (string) $staff->fresh()->password, 'Signing in rewrote the stored hash.');
    }

    // =====================================================================
    // THE REST OF THE GRANT IS STILL CLOSED
    // =====================================================================

    /**
     * The scope of the owner's decision, asserted from inside this module.
     *
     * StaffAuthTest checks these too. They are repeated here on purpose: the
     * password module is what opened the write path to `users_cscncr`, so it is
     * the module most likely to be where the next route onto that table gets
     * added. If one of these starts returning anything but 404, it was added
     * here.
     */
    public function test_registration_account_deletion_and_profile_rewriting_are_all_still_absent(): void
    {
        $staff = $this->makeStaff();

        // Self-service registration — would let anyone on the internet create a
        // staff login.
        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name'                  => 'Intruder',
            'username'              => 'intruder',
            'email'                 => 'intruder@example.com',
            'password'              => 'a-sufficiently-long-password',
            'password_confirmation' => 'a-sufficiently-long-password',
        ])->assertNotFound();

        // Account deletion — would remove a staff row outright, and was
        // reachable by any signed-in user for their own account.
        $this->actingAs($staff)->delete('/admin/settings/profile')->assertNotFound();

        // Profile rewriting — would let this app rewrite name and email on a row
        // the legacy admin owns.
        $this->actingAs($staff)
            ->patch('/admin/settings/profile', ['name' => 'Changed', 'email' => 'x@example.com'])
            ->assertNotFound();

        $row = $staff->fresh();

        $this->assertSame(1, StaffUser::query()->count());
        $this->assertSame('CSC NCR - Human Resource Division', $row->name);
        $this->assertSame('ncr.hrd@csc.gov.ph', $row->email);
    }
}
