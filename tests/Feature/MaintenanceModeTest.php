<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\MaintenanceMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

/**
 * The maintenance gate both applications share.
 *
 * Why this exists: the flag is a `system_settings` row written by the legacy
 * admin/hrd/maintenance.php. otrs_v2 did not read it, so switching maintenance
 * on closed the legacy site and left the new one wide open — people would have
 * carried on registering through otrs_v2 while the office believed OTRS was
 * shut. Nothing would have reported that; the only symptom is registrations
 * arriving during an outage.
 *
 * The behaviours pinned here are the legacy class's own, and two of them are
 * easy to get backwards:
 *
 *   - ANY authenticated staff session bypasses the gate, field offices
 *     included. Not HRD-only.
 *   - It FAILS OPEN. A database error must not be able to take the public site
 *     down on top of whatever broke the connection. This is the opposite of the
 *     document-intake gate, which fails closed, and the difference is
 *     deliberate.
 */
final class MaintenanceModeTest extends TestCase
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

        // The per-request cache is static, so it has to be cleared between
        // tests or the first test's answer would be everyone's answer.
        MaintenanceMode::flush();
    }

    protected function tearDown(): void
    {
        MaintenanceMode::flush();
        parent::tearDown();
    }

    // =====================================================================
    // THE GATE
    // =====================================================================

    public function test_the_public_pages_are_open_when_the_flag_is_off(): void
    {
        $this->setFlag('0');

        $this->get('/')->assertOk();
        $this->get('trainings')->assertOk();
    }

    public function test_the_public_pages_close_with_503_when_the_flag_is_on(): void
    {
        $this->setFlag('1');

        foreach (['/', 'trainings'] as $uri) {
            $response = $this->get($uri);

            $response->assertStatus(503);
            // Retry-After keeps this a temporary outage to a crawler, so the
            // pages are not dropped from an index over a maintenance window.
            $this->assertSame('300', $response->headers->get('Retry-After'));
        }
    }

    public function test_the_maintenance_page_shows_the_copy_hrd_typed(): void
    {
        $this->setFlag('1');
        $this->setSetting('maintenance_title', 'Scheduled upgrade');
        $this->setSetting('maintenance_message', 'OTRS is being upgraded this evening.');
        $this->setSetting('maintenance_eta', '8:00 PM');
        MaintenanceMode::flush();

        $this->get('/')
            ->assertStatus(503)
            ->assertSee('Scheduled upgrade')
            ->assertSee('OTRS is being upgraded this evening.')
            ->assertSee('8:00 PM');
    }

    public function test_an_api_caller_gets_the_same_json_shape_as_the_legacy(): void
    {
        $this->setFlag('1');

        $this->getJson('trainings')
            ->assertStatus(503)
            ->assertExactJson([
                'success'     => false,
                'maintenance' => true,
                'message'     => 'The system is currently undergoing scheduled maintenance. Please try again later.',
            ]);
    }

    // =====================================================================
    // WHO BYPASSES
    // =====================================================================

    public function test_a_field_office_account_still_gets_through(): void
    {
        $this->setFlag('1');

        $this->actingAs($this->fieldOffice('DOH'))->get('trainings')->assertOk();
    }

    public function test_the_hrd_administrator_still_gets_through(): void
    {
        $this->setFlag('1');

        $this->actingAs($this->hrdAdmin())->get('trainings')->assertOk();
    }

    /**
     * Staff must be able to reach the login page while the system is closed,
     * or there is no way to switch it back off.
     */
    public function test_signing_in_is_still_possible_during_maintenance(): void
    {
        $this->setFlag('1');

        $this->get('login')->assertOk();
        $this->get('forgot-password')->assertOk();
    }

    /**
     * Confirming that a printed document is genuine has nothing to do with
     * whether registration is open, and the legacy leaves verify.php ungated
     * for exactly that reason.
     */
    public function test_document_verification_stays_open_during_maintenance(): void
    {
        $this->setFlag('1');

        $this->get('verify')->assertOk();
    }

    public function test_help_and_contact_details_stay_open_during_maintenance(): void
    {
        $this->setFlag('1');

        $this->get('help-and-contact')->assertOk();
        $this->get('privacy-policy')->assertOk();
        $this->get('terms-of-service')->assertOk();
    }

    public function test_a_link_to_a_closed_page_loads_the_maintenance_page_in_full(): void
    {
        $this->setFlag('1');

        $this->get('trainings', ['X-Inertia' => 'true'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', url('trainings'));
    }

    public function test_external_document_submission_stays_open_during_maintenance(): void
    {
        $this->setFlag('1');

        // Not 503. It may refuse for its own reasons (the access code), but the
        // maintenance gate must not be what turns it away.
        $this->get('document-submission')->assertStatus(200);
    }

    // =====================================================================
    // FAILURE BEHAVIOUR
    // =====================================================================

    /**
     * The one that would be wrong if it were written the obvious way.
     *
     * If the settings table cannot be read, the site must stay UP. Failing
     * closed here would mean any database hiccup takes the public catalogue
     * down on top of whatever already broke.
     */
    public function test_it_fails_open_when_the_settings_table_is_unreadable(): void
    {
        $this->setFlag('1');
        MaintenanceMode::flush();

        Schema::drop('system_settings');

        $this->assertFalse(
            MaintenanceMode::isEnabled(),
            'A missing settings table must read as "not in maintenance". Failing closed '
            . 'would let a database fault close the public site.'
        );

        $this->get('trainings')->assertOk();
    }

    public function test_a_missing_row_reads_as_not_in_maintenance(): void
    {
        DB::table('system_settings')->delete();
        MaintenanceMode::flush();

        $this->assertFalse(MaintenanceMode::isEnabled());
        $this->get('trainings')->assertOk();
    }

    /**
     * setting_value is TEXT, so '0' is a non-empty string. A loose truthiness
     * check would read it as ON and close the site permanently.
     */
    public function test_the_string_zero_is_not_treated_as_enabled(): void
    {
        $this->setFlag('0');
        MaintenanceMode::flush();

        $this->assertFalse(MaintenanceMode::isEnabled());
    }

    public function test_only_the_exact_string_one_enables_it(): void
    {
        foreach (['', 'true', 'yes', 'on', '2', 'ON'] as $value) {
            $this->setFlag($value);
            MaintenanceMode::flush();

            $this->assertFalse(
                MaintenanceMode::isEnabled(),
                "The value '{$value}' must not enable maintenance mode; the legacy "
                . "class compares against the exact string '1'."
            );
        }

        $this->setFlag('1');
        MaintenanceMode::flush();
        $this->assertTrue(MaintenanceMode::isEnabled());
    }

    public function test_it_reports_who_last_changed_the_flag(): void
    {
        DB::table('system_settings')->updateOrInsert(
            ['setting_key' => 'maintenance_mode'],
            ['setting_value' => '1', 'updated_by' => 'cscncr.hrd', 'updated_at' => '2026-08-31 02:57:25'],
        );
        MaintenanceMode::flush();

        $settings = MaintenanceMode::settings();

        $this->assertSame('cscncr.hrd', $settings['updated_by']);
        $this->assertSame('2026-08-31 02:57:25', $settings['updated_at']);
    }

    // =====================================================================

    private function setFlag(string $value): void
    {
        $this->setSetting('maintenance_mode', $value);
        MaintenanceMode::flush();
    }

    private function setSetting(string $key, string $value): void
    {
        DB::table('system_settings')->updateOrInsert(
            ['setting_key' => $key],
            ['setting_value' => $value, 'updated_by' => 'tester'],
        );
    }
}
