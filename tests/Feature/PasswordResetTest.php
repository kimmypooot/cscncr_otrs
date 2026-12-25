<?php

namespace Tests\Feature;

use App\Mail\StaffPasswordResetLink;
use App\Models\StaffUser;
use App\Support\PasswordResetTokens;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

/**
 * Self-service password reset for a member of staff who is locked out.
 *
 * Port of admin/forgot_pw.php + admin/reset_password.php. Four defects were
 * fixed in the legacy flow and each has a test here, because each is the kind
 * that comes back:
 *
 *   - the request form used to change the password outright, before any proof
 *     the requester controlled the inbox;
 *   - it used to answer "Invalid Username or Email", turning itself into an
 *     oracle for valid username/email pairs;
 *   - the reset form used to require 8 characters where the policy is 12;
 *   - the raw token must never be stored, only its SHA-256 hash.
 */
class PasswordResetTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use RefreshDatabase;

    private const NEW = 'a-brand-new-long-passphrase';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createPasswordResetsTable();
        $this->createAuditLogTable();

        Mail::fake();
    }

    /** @return array{StaffUser, string} The account and a live raw token. */
    private function staffWithLink(): array
    {
        $staff = $this->makeStaff();

        $this->post('/forgot-password', [
            'username' => 'cscncr.hrd',
            'email'    => 'ncr.hrd@csc.gov.ph',
        ]);

        return [$staff, $this->mailedToken()];
    }

    /** The raw token out of the one message that was sent. */
    private function mailedToken(): string
    {
        $url = null;

        Mail::assertSent(StaffPasswordResetLink::class, function (StaffPasswordResetLink $mail) use (&$url) {
            $url = $mail->resetUrl;

            return true;
        });

        $this->assertIsString($url);

        return (string) substr((string) $url, -64);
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
    // REQUESTING A LINK
    // =====================================================================

    public function test_the_request_form_is_reachable_without_signing_in(): void
    {
        $this->get('/forgot-password')->assertOk();
    }

    public function test_a_signed_in_member_of_staff_is_sent_away_from_it(): void
    {
        // The 'guest' middleware: someone who is already signed in should use
        // the change-password form, which proves knowledge of the current one.
        $this->actingAs($this->makeStaff())->get('/forgot-password')->assertRedirect();
    }

    public function test_a_matching_username_and_email_is_sent_a_link(): void
    {
        $staff = $this->makeStaff();

        $this->post('/forgot-password', [
            'username' => 'cscncr.hrd',
            'email'    => 'ncr.hrd@csc.gov.ph',
        ])->assertSessionHas('status');

        Mail::assertSent(StaffPasswordResetLink::class, fn (StaffPasswordResetLink $mail) => $mail->hasTo('ncr.hrd@csc.gov.ph'));

        $this->assertSame(1, DB::table('password_resets')->where('user_id', $staff->id)->count());
    }

    public function test_the_request_alone_never_changes_the_password(): void
    {
        // The whole point of the token flow. An earlier revision of
        // forgot_pw.php reset the password as soon as a username+email pair
        // matched, so anyone who guessed a valid pair could force-reset that
        // account on the spot.
        $staff = $this->makeStaff();
        $before = (string) $staff->password;

        $this->post('/forgot-password', [
            'username' => 'cscncr.hrd',
            'email'    => 'ncr.hrd@csc.gov.ph',
        ]);

        $this->assertSame($before, $staff->fresh()->password);
    }

    public function test_both_the_username_and_the_email_must_match_the_same_row(): void
    {
        $staff = $this->makeStaff();

        // Right username, wrong email.
        $this->post('/forgot-password', [
            'username' => 'cscncr.hrd',
            'email'    => 'someone.else@example.com',
        ]);

        Mail::assertNothingSent();
        $this->assertSame(0, DB::table('password_resets')->count());

        // Right email, wrong username.
        $this->post('/forgot-password', [
            'username' => 'not-a-username',
            'email'    => 'ncr.hrd@csc.gov.ph',
        ]);

        Mail::assertNothingSent();
        $this->assertSame(0, DB::table('password_resets')->count());
    }

    // =====================================================================
    // ENUMERATION
    // =====================================================================

    public function test_the_form_does_not_disclose_whether_an_account_exists(): void
    {
        $this->makeStaff();

        $matched = $this->post('/forgot-password', [
            'username' => 'cscncr.hrd',
            'email'    => 'ncr.hrd@csc.gov.ph',
        ]);

        $unmatched = $this->post('/forgot-password', [
            'username' => 'nobody-at-all',
            'email'    => 'nobody@example.com',
        ]);

        $matched->assertStatus(302)->assertSessionHasNoErrors();
        $unmatched->assertStatus(302)->assertSessionHasNoErrors();

        // Byte-identical, not merely "both succeeded": the two branches must not
        // be distinguishable by the message either.
        $this->assertSame(
            $matched->getSession()->get('status'),
            $unmatched->getSession()->get('status'),
        );
        $this->assertSame($matched->headers->get('Location'), $unmatched->headers->get('Location'));
    }

    public function test_an_unknown_account_produces_no_token_and_no_mail(): void
    {
        $this->makeStaff();

        $this->post('/forgot-password', [
            'username' => 'nobody-at-all',
            'email'    => 'nobody@example.com',
        ]);

        Mail::assertNothingSent();
        $this->assertSame(0, DB::table('password_resets')->count());
    }

    // =====================================================================
    // THE TOKEN
    // =====================================================================

    public function test_only_a_hash_of_the_token_is_stored(): void
    {
        [, $token] = $this->staffWithLink();

        $row = DB::table('password_resets')->sole();

        $this->assertSame(hash('sha256', $token), $row->token_hash);
        $this->assertNotSame($token, $row->token_hash);

        // And the raw value appears nowhere else in the row either.
        foreach ((array) $row as $value) {
            $this->assertStringNotContainsString($token, (string) $value);
        }
    }

    public function test_requesting_a_second_link_invalidates_the_first(): void
    {
        [, $first] = $this->staffWithLink();

        Mail::fake();

        $this->post('/forgot-password', [
            'username' => 'cscncr.hrd',
            'email'    => 'ncr.hrd@csc.gov.ph',
        ]);

        $second = $this->mailedToken();

        $this->assertNotSame($first, $second);
        $this->assertSame(1, DB::table('password_resets')->count());

        $tokens = app(PasswordResetTokens::class);
        $this->assertNull($tokens->find($first));
        $this->assertNotNull($tokens->find($second));
    }

    public function test_a_malformed_token_never_reaches_the_application(): void
    {
        // Constrained to 64 hex characters at the route level, the same as
        // /verify/{token}, so it is a routing miss rather than a lookup.
        $this->get('/reset-password/not-a-token')->assertNotFound();
        $this->get('/reset-password/' . str_repeat('z', 64))->assertNotFound();
    }

    // =====================================================================
    // USING A LINK
    // =====================================================================

    public function test_a_live_link_opens_the_form(): void
    {
        [, $token] = $this->staffWithLink();

        $this->get('/reset-password/' . $token)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('auth/ResetPassword')
                ->where('validLink', true));
    }

    public function test_an_unknown_link_says_so_rather_than_offering_the_form(): void
    {
        $this->makeStaff();

        $this->get('/reset-password/' . str_repeat('ab', 32))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('validLink', false));
    }

    public function test_a_new_password_is_set_from_the_link(): void
    {
        [$staff, $token] = $this->staffWithLink();
        $before = (string) $staff->password;

        $this->post('/reset-password', [
            'token'                 => $token,
            'password'              => self::NEW,
            'password_confirmation' => self::NEW,
        ])->assertSessionHasNoErrors()->assertRedirect('/login');

        $after = (string) $staff->fresh()->password;

        $this->assertNotSame($before, $after);
        $this->assertTrue(password_verify(self::NEW, $after));
        $this->assertStringStartsWith('$2y$', $after);
        $this->assertSame(60, strlen($after));
        $this->assertNotNull($staff->fresh()->password_changed_at);
    }

    public function test_the_reset_does_not_sign_the_visitor_in(): void
    {
        // Opening the link proves control of the mailbox, not knowledge of the
        // new password. Whoever types it next should be the one who knows it.
        [, $token] = $this->staffWithLink();

        $this->post('/reset-password', [
            'token'                 => $token,
            'password'              => self::NEW,
            'password_confirmation' => self::NEW,
        ]);

        $this->assertGuest();
    }

    public function test_a_token_cannot_be_used_twice(): void
    {
        [$staff, $token] = $this->staffWithLink();

        $this->post('/reset-password', [
            'token'                 => $token,
            'password'              => self::NEW,
            'password_confirmation' => self::NEW,
        ]);

        $used = (string) $staff->fresh()->password;

        $this->post('/reset-password', [
            'token'                 => $token,
            'password'              => 'yet-another-long-passphrase',
            'password_confirmation' => 'yet-another-long-passphrase',
        ])->assertSessionHasErrors('token');

        $this->assertSame($used, (string) $staff->fresh()->password);
    }

    public function test_an_expired_token_is_refused(): void
    {
        [$staff, $token] = $this->staffWithLink();
        $before = (string) $staff->password;

        DB::table('password_resets')->update([
            'expires_at' => CarbonImmutable::now('UTC')->subMinute()->format('Y-m-d H:i:s'),
        ]);

        $this->post('/reset-password', [
            'token'                 => $token,
            'password'              => self::NEW,
            'password_confirmation' => self::NEW,
        ])->assertSessionHasErrors('token');

        $this->assertSame($before, (string) $staff->fresh()->password);
    }

    public function test_the_link_expires_after_thirty_minutes(): void
    {
        // Matches admin/forgot_pw.php, which is what the email promises.
        $this->assertSame(30, PasswordResetTokens::TTL_MINUTES);

        [, $token] = $this->staffWithLink();

        $tokens = app(PasswordResetTokens::class);

        $this->travel(29)->minutes();
        $this->assertNotNull($tokens->find($token));

        $this->travel(2)->minutes();
        $this->assertNull($tokens->find($token));
    }

    // =====================================================================
    // THE POLICY APPLIES HERE TOO
    // =====================================================================

    /**
     * @return array<string, array{string}>
     */
    public static function refusedPasswords(): array
    {
        return [
            'under twelve characters' => ['elevenchars'],
            'contains the username'   => ['my-cscncr.hrd-password'],
            'an obvious password'     => ['password123!'],
        ];
    }

    #[DataProvider('refusedPasswords')]
    public function test_the_policy_is_enforced_on_reset(string $password): void
    {
        // admin/reset_password.php required 8 characters before the shared
        // policy; this path must not be the weak one again.
        [$staff, $token] = $this->staffWithLink();
        $before = (string) $staff->password;

        $this->post('/reset-password', [
            'token'                 => $token,
            'password'              => $password,
            'password_confirmation' => $password,
        ])->assertSessionHasErrors('password');

        $this->assertSame($before, (string) $staff->fresh()->password);

        // And the token is still live, so a refusal does not cost the link.
        $this->assertNotNull(app(PasswordResetTokens::class)->find($token));
    }

    // =====================================================================
    // AUDIT
    // =====================================================================

    public function test_issuing_a_link_is_audited(): void
    {
        [$staff] = $this->staffWithLink();

        $entry = $this->lastAudit('PASSWORD_RESET_REQUESTED');

        $this->assertNotNull($entry);
        $this->assertSame((string) $staff->id, $entry->entity_id);
        // The requester has not authenticated as anybody, so recording the
        // account holder as the actor would misattribute a request they may not
        // have made. The account is the entity, not the actor.
        $this->assertSame('anonymous', $entry->actor);
    }

    public function test_a_completed_reset_is_audited_and_never_carries_the_password(): void
    {
        [$staff, $token] = $this->staffWithLink();

        $this->post('/reset-password', [
            'token'                 => $token,
            'password'              => self::NEW,
            'password_confirmation' => self::NEW,
        ]);

        $entry = $this->lastAudit('PASSWORD_RESET');

        $this->assertNotNull($entry);
        $this->assertSame((string) $staff->id, $entry->entity_id);

        $serialised = implode('|', array_map(fn ($v) => (string) $v, (array) $entry));
        $this->assertStringNotContainsString(self::NEW, $serialised);
        $this->assertStringNotContainsString($token, $serialised);
        $this->assertStringNotContainsString('$2y$', $serialised);
    }

    public function test_a_failed_reset_is_audited(): void
    {
        $this->makeStaff();

        $this->post('/reset-password', [
            'token'                 => str_repeat('ab', 32),
            'password'              => self::NEW,
            'password_confirmation' => self::NEW,
        ]);

        $entry = $this->lastAudit('PASSWORD_RESET_FAILED');

        $this->assertNotNull($entry);
        $this->assertStringNotContainsString(str_repeat('ab', 32), (string) $entry->detail);
    }

    // =====================================================================
    // RATE LIMITING — two layers, as in Security::rateLimit()
    // =====================================================================

    public function test_requests_for_one_account_are_throttled(): void
    {
        // The tight per-identity guard. Keyed on the submitted username whether
        // or not it exists, so being throttled is not an existence oracle either.
        $this->makeStaff();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/forgot-password', [
                'username' => 'cscncr.hrd',
                'email'    => 'ncr.hrd@csc.gov.ph',
            ])->assertSessionHasNoErrors();
        }

        $this->post('/forgot-password', [
            'username' => 'cscncr.hrd',
            'email'    => 'ncr.hrd@csc.gov.ph',
        ])->assertSessionHasErrors('username');
    }

    public function test_an_unknown_username_is_throttled_the_same_way(): void
    {
        $this->makeStaff();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/forgot-password', [
                'username' => 'nobody-at-all',
                'email'    => 'nobody@example.com',
            ])->assertSessionHasNoErrors();
        }

        $this->post('/forgot-password', [
            'username' => 'nobody-at-all',
            'email'    => 'nobody@example.com',
        ])->assertSessionHasErrors('username');
    }

    public function test_the_per_ip_net_catches_a_spread_of_usernames(): void
    {
        // The looser layer: a caller who rotates the username to dodge the
        // per-identity guard still runs into the throttle middleware. Keying on
        // IP ALONE is what used to 429 a whole office sharing one NAT, which is
        // why this layer is the loose one and not the only one.
        $this->makeStaff();

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $this->post('/forgot-password', [
                'username' => 'nobody-' . $attempt,
                'email'    => 'nobody@example.com',
            ]);
        }

        $this->post('/forgot-password', [
            'username' => 'nobody-last',
            'email'    => 'nobody@example.com',
        ])->assertTooManyRequests();
    }

    // =====================================================================
    // SCOPE — nothing else on the row moves
    // =====================================================================

    public function test_a_reset_writes_nothing_but_the_password_and_its_epoch(): void
    {
        [$staff, $token] = $this->staffWithLink();

        $this->post('/reset-password', [
            'token'                 => $token,
            'password'              => self::NEW,
            'password_confirmation' => self::NEW,
        ]);

        $row = $staff->fresh();

        $this->assertSame('CSC NCR - Human Resource Division', $row->name);
        $this->assertSame('cscncr.hrd', $row->username);
        $this->assertSame('ncr.hrd@csc.gov.ph', $row->email);
        $this->assertSame('hrd', $row->type);
        $this->assertSame('admin', $row->role);
        $this->assertSame(1, StaffUser::query()->count());
    }
}
