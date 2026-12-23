<?php

namespace Tests\Unit;

use App\Rules\StaffPasswordPolicy;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The password policy, which is the whole reason this module exists.
 *
 * The legacy app had two paths that set a password and they disagreed:
 * admin/reset_password.php required 8 characters and admin/hrd/change_pw.php
 * required nothing at all, so a ONE-CHARACTER password was settable. Both were
 * pointed at Security::validatePasswordPolicy(); this is the port of it, and
 * otrs_v2 is now a third caller of the same rules. If it ever drifts from the
 * legacy implementation, the weaker of the two defines actual security again.
 */
class StaffPasswordPolicyTest extends TestCase
{
    /** The legacy implementation, read as text — never loaded. */
    private const LEGACY_SECURITY = __DIR__ . '/../../../Security.php';

    // =====================================================================
    // THE RULES
    // =====================================================================

    public function test_the_minimum_length_is_twelve_characters(): void
    {
        $this->assertSame(12, StaffPasswordPolicy::MIN_LENGTH);

        // Eleven is what admin/reset_password.php used to accept three
        // characters below.
        $this->assertSame(
            'Password must be at least 12 characters long.',
            StaffPasswordPolicy::reject('elevenchars'),
        );

        $this->assertNull(StaffPasswordPolicy::reject('twelvechars!'));
    }

    public function test_a_single_character_password_is_refused(): void
    {
        // Exactly what admin/hrd/change_pw.php accepted before the shared policy.
        $this->assertNotNull(StaffPasswordPolicy::reject('x'));
    }

    public function test_an_empty_password_is_refused(): void
    {
        $this->assertNotNull(StaffPasswordPolicy::reject(''));
    }

    public function test_a_long_run_of_whitespace_is_refused_as_blank(): void
    {
        // Long enough to pass the length check, empty once trimmed.
        $this->assertSame(
            'Password cannot be blank.',
            StaffPasswordPolicy::reject(str_repeat(' ', 20)),
        );
    }

    public function test_a_password_containing_the_username_is_refused(): void
    {
        $this->assertSame(
            'Password must not contain your username.',
            StaffPasswordPolicy::reject('my-cscncr.hrd-password', 'cscncr.hrd'),
        );
    }

    public function test_the_username_check_ignores_case(): void
    {
        $this->assertNotNull(
            StaffPasswordPolicy::reject('MY-CSCNCR.HRD-PASSWORD', 'cscncr.hrd'),
        );
    }

    public function test_a_username_shorter_than_three_characters_is_not_matched(): void
    {
        // Below three characters the substring test starts rejecting ordinary
        // passphrases by coincidence, so the legacy policy skips it.
        $this->assertNull(StaffPasswordPolicy::reject('a-fine-passphrase', 'hr'));
    }

    public function test_the_policy_applies_without_a_username(): void
    {
        // The reset flow resolves the username from the token; if the token is
        // unusable there is no username, and the rest of the policy must still
        // apply rather than the whole rule going quiet.
        $this->assertNotNull(StaffPasswordPolicy::reject('short', null));
        $this->assertNotNull(StaffPasswordPolicy::reject('password', null));
    }

    #[DataProvider('obviousPasswords')]
    public function test_an_obvious_password_is_refused(string $password): void
    {
        $this->assertSame(
            'That password is too common. Please choose something less predictable.',
            StaffPasswordPolicy::reject($password),
            $password . ' should be refused as an obvious password',
        );
    }

    /** @return iterable<string, array{string}> */
    public static function obviousPasswords(): iterable
    {
        // Only the entries long enough to clear the 12-character check on their
        // own reach the obvious-passwords test; the shorter ones are refused for
        // length first, which is the legacy behaviour too.
        foreach (StaffPasswordPolicy::OBVIOUS as $bad) {
            foreach ([$bad, $bad . '1', $bad . '!'] as $variant) {
                if (mb_strlen($variant) >= StaffPasswordPolicy::MIN_LENGTH) {
                    yield $variant => [$variant];
                }
            }
        }
    }

    public function test_a_decent_passphrase_is_accepted(): void
    {
        $this->assertNull(StaffPasswordPolicy::reject('correct horse battery staple', 'cscncr.hrd'));
    }

    // =====================================================================
    // AS A VALIDATION RULE
    // =====================================================================

    public function test_it_works_as_a_validation_rule(): void
    {
        $validator = Validator::make(
            ['password' => 'short'],
            ['password' => [new StaffPasswordPolicy('cscncr.hrd')]],
        );

        $this->assertTrue($validator->fails());
        $this->assertSame(
            ['Password must be at least 12 characters long.'],
            $validator->errors()->get('password'),
        );
    }

    public function test_a_non_string_value_is_refused_rather_than_erroring(): void
    {
        $validator = Validator::make(
            ['password' => ['an', 'array']],
            ['password' => [new StaffPasswordPolicy()]],
        );

        $this->assertTrue($validator->fails());
    }

    // =====================================================================
    // PARITY WITH THE LEGACY IMPLEMENTATION
    // =====================================================================

    /**
     * Structural parity, checked against the legacy source as TEXT.
     *
     * Security.php is deliberately not require'd: it loads the legacy .env at
     * include time, and a test has no business pulling production credentials
     * into its process. Reading the file and asserting the policy's constants
     * still agree is enough to catch the drift that matters.
     */
    public function test_the_policy_still_agrees_with_the_legacy_source(): void
    {
        if (! is_file(self::LEGACY_SECURITY)) {
            $this->markTestSkipped('The legacy Security.php is not alongside this checkout.');
        }

        $legacy = (string) file_get_contents(self::LEGACY_SECURITY);

        $this->assertStringContainsString(
            'PASSWORD_MIN_LENGTH = ' . StaffPasswordPolicy::MIN_LENGTH,
            $legacy,
            'The legacy minimum length no longer matches StaffPasswordPolicy::MIN_LENGTH.',
        );

        foreach (StaffPasswordPolicy::OBVIOUS as $bad) {
            $this->assertStringContainsString(
                "'" . $bad . "'",
                $legacy,
                "'" . $bad . "' is in this app's obvious-passwords list but not the legacy one.",
            );
        }
    }
}
