<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\HrdDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

/**
 * The HRD boundary, asserted directly.
 *
 * This is the regression test for the worst defect found in this port: the
 * document routes originally carried only ['web','auth','verified'], so all 24
 * field-office accounts could read, edit, revoke and delete HRD documents. It
 * was fixed with EnsureHrdAdmin — and then nothing asserted the fix, which is
 * how the fix nearly got undone again while making anonymous visitors redirect
 * to the login page instead of seeing a bare 403.
 *
 * Three distinct outcomes have to hold at once, and they are easy to confuse:
 *
 *   anonymous            -> redirected to /login   (auth's job)
 *   signed in, not HRD   -> 403                    (EnsureHrdAdmin's job)
 *   signed in as HRD     -> 200
 *
 * The middleware runs BEFORE `auth` (see its docblock), so the first two are
 * decided by the same class and a change to either can silently swap them.
 */
final class HrdOnlyAccessTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use RefreshDatabase;

    /** Every route that must be HRD-only, as method => uri. */
    private const HRD_ROUTES = [
        ['get', 'admin/documents'],
        ['get', 'admin/documents/create'],
        ['get', 'admin/programmes'],
        ['get', 'admin/training-names'],
        ['get', 'admin/all-participants'],
        ['get', 'admin/collecting-officers'],
        ['get', 'admin/backups'],
        ['get', 'admin/collections'],
        ['get', 'admin/collections/export'],
        ['get', 'admin/activity-log'],
        ['get', 'admin/hrd-calendar'],
        ['get', 'admin/site-maintenance'],
        ['get', 'admin/landing-page'],
        ['get', 'admin/staff-passwords'],
        ['get', 'admin/duplicate-accounts'],
        ['get', 'admin/test-records'],
        ['get', 'admin/supervisory-courses'],
        ['get', 'admin/reports'],
        ['get', 'admin/waitlist'],
        ['get', 'admin/demand'],
        ['get', 'admin/demand/export'],
        ['get', 'admin/reports/export'],
        ['get', 'admin/email-templates'],
        ['get', 'admin/email-templates/create'],
        ['get', 'admin/email-templates/zoom/edit'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createHrdDocumentsTable();
        $this->createHrdDocumentAuditLogTable();
        $this->createAuditLogTable();
        $this->createCollectingOfficerTable();
        $this->createTrainingNamesTable();
        $this->createHrdCalendarTable();
        $this->createSystemSettingsTable();
    }

    public function test_a_field_office_account_is_refused_every_hrd_route(): void
    {
        $fieldOffice = $this->fieldOffice('DOH');

        foreach (self::HRD_ROUTES as [$method, $uri]) {
            $this->actingAs($fieldOffice)
                ->$method($uri)
                ->assertForbidden(
                    "A field-office account reached {$uri}. Every one of the 24 "
                    . 'field offices can sign in, so this is the only thing standing '
                    . "between them and HRD's records."
                );
        }
    }

    public function test_an_anonymous_visitor_is_sent_to_login_not_shown_a_bare_403(): void
    {
        foreach (self::HRD_ROUTES as [$method, $uri]) {
            $this->$method($uri)->assertRedirect(route('login', absolute: false));
        }
    }

    public function test_the_hrd_administrator_is_let_through(): void
    {
        foreach (self::HRD_ROUTES as [$method, $uri]) {
            $this->actingAs($this->hrdAdmin())->$method($uri)->assertOk();
        }
    }

    /**
     * The reason EnsureHrdAdmin runs before route-model binding.
     *
     * If permission were checked after binding, a field office would get 404 for
     * an id that does not exist and 403 for one that does — which tells it
     * exactly which document ids are real. Both must be 403.
     */
    public function test_a_field_office_cannot_tell_a_real_document_id_from_a_missing_one(): void
    {
        $document = HrdDocument::forceCreate([
            'document_code'     => 'CSC_NCR-2026-9001',
            'document_type'     => 'CSC NCR Memo No.',
            'series_year'       => 2026,
            'sequence_no'       => 9001,
            'subject'           => 'Boundary probe',
            'to_for'            => 'All Offices',
            'date_issued'       => '2026-03-01',
            'status'            => 'ACTIVE',
            'token_hash'        => str_repeat('a', 64),
            'created_by'        => 'tester',
        ]);

        $fieldOffice = $this->fieldOffice('DOH');

        $real = $this->actingAs($fieldOffice)->get("admin/documents/{$document->id}");
        $missing = $this->actingAs($fieldOffice)->get('admin/documents/999999');

        $real->assertForbidden();
        $missing->assertForbidden();

        $this->assertSame(
            $real->getStatusCode(),
            $missing->getStatusCode(),
            'A real id and a missing id must be indistinguishable to a field office; '
            . 'a 403/404 split is an id oracle.'
        );
    }
}
