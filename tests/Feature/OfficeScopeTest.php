<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Support\Office;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

/**
 * The tenant boundary.
 *
 * A field-office account must see its own office's participants and nobody
 * else's. This is the rule the legacy app enforces by comparing
 * $_SESSION['type'] against the requested ?location= on every admin page, and
 * the rule Participant::scopeVisibleTo() now carries in one place.
 */
class OfficeScopeTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
    }

    private function participant(string $location, string $lname = 'SANTOS'): Participant
    {
        // Every NOT NULL column without a DEFAULT must be named explicitly —
        // see CreatesLegacyTables. Omitting one fails under Laravel's strict
        // sql_mode even though the legacy INSERT gets an implicit ''.
        $row = array_fill_keys([
            'fname', 'mname', 'lname', 'email', 'pwd', 'civilstatus', 'mobileno',
            'salary_grade', 'positiontitle', 'position_level', 'employment_status',
            'agency_unit', 'agency_name', 'sector', 'location', 'food_restrictions',
            'agency_address', 'home_address', 'radioPersonal', 'radioCharge',
            'radioCert', 'civil_servant', 'training', 'date_training',
            'status_training', 'status', 'orno', 'ordate', 'collecting_officer',
            'remarks', 'proof_file', 'day1_status', 'day2_status', 'day3_status',
            'day4_status', 'day5_status', 'day1_file', 'day2_file', 'day3_file',
            'day4_file', 'day5_file', 'cert_file', 'timereg',
        ], '');

        return Participant::forceCreate(array_merge($row, [
            'lname'           => $lname,
            'fname'           => 'JUAN',
            'mname'           => 'D',
            'email'           => strtolower($lname) . '@example.ph',
            'age'             => 34,
            'training'        => 'Records Management',
            'date_training'   => '2 March 2026',
            'location'        => $location,
            'status'          => Participant::STATUS_PENDING,
            'status_training' => Participant::TRAINING_NOT_COMPLETED,
        ]));
    }

    // ------------------------------------------------------------- the rule

    public function test_hrd_sees_every_office(): void
    {
        $this->participant('DOH');
        $this->participant('MANILA');
        $this->participant('HRD');

        $visible = Participant::query()->visibleTo($this->hrdAdmin())->get();

        $this->assertCount(3, $visible);
    }

    public function test_a_field_office_sees_only_its_own(): void
    {
        $mine = $this->participant('DOH', 'MINE');
        $this->participant('MANILA', 'THEIRS');
        $this->participant('HRD', 'HRDS');

        $visible = Participant::query()
            ->visibleTo($this->fieldOffice('DOH'))
            ->get();

        $this->assertCount(1, $visible);
        $this->assertTrue($visible->first()->is($mine));
    }

    public function test_an_anonymous_caller_sees_nothing(): void
    {
        // Not "everything" — the failure mode of a missing user must be an
        // empty result, never an unscoped one.
        $this->participant('DOH');

        $this->assertCount(0, Participant::query()->visibleTo(null)->get());
    }

    // ------------------------------------------------------------------ case

    public function test_the_mixed_case_house_of_representatives_rows_are_matched(): void
    {
        // 84 production rows store "HRep", not "HREP". The legacy app only
        // matches them because latin1_swedish_ci is case-insensitive; this
        // scope must not depend on that, because the test driver (and any
        // future _bin collation) compares case-sensitively.
        $hrep = $this->participant('HRep', 'REPRESENTATIVE');

        $visible = Participant::query()
            ->visibleTo($this->fieldOffice('hrep'))
            ->get();

        $this->assertCount(1, $visible, 'HRep rows must be visible to HREP');
        $this->assertTrue($visible->first()->is($hrep));
    }

    public function test_surrounding_whitespace_does_not_hide_a_row(): void
    {
        $this->participant(' DOH ');

        $this->assertCount(1, Participant::query()
            ->visibleTo($this->fieldOffice('DOH'))
            ->get());
    }

    public function test_unassigned_rows_belong_to_no_field_office(): void
    {
        // 413 production rows have an empty location. They must not leak into
        // any field office's view; only HRD, which sees everything, reaches them.
        $this->participant('');

        $this->assertCount(0, Participant::query()
            ->visibleTo($this->fieldOffice('DOH'))
            ->get());

        $this->assertCount(1, Participant::query()->visibleTo($this->hrdAdmin())->get());
    }

    public function test_a_partial_code_does_not_match(): void
    {
        // 'DA' must not match 'DOH'/'DPWH'-style neighbours, and must not be
        // satisfied by a LIKE-style prefix comparison.
        $this->participant('DOH');
        $this->participant('DPWH');

        $this->assertCount(0, Participant::query()
            ->visibleTo($this->fieldOffice('DA'))
            ->get());
    }

    // ---------------------------------------------------------- the vocabulary

    public function test_every_office_code_has_a_label(): void
    {
        // The two lists are edited by hand when a field office is added; this
        // is what catches adding to one and forgetting the other.
        foreach (Office::CODES as $code) {
            $this->assertArrayHasKey($code, Office::LABELS, $code . ' has no display title');
        }

        $this->assertSame(
            [],
            array_diff(array_keys(Office::LABELS), Office::CODES),
            'a label exists for an office that is not in CODES',
        );
    }

    public function test_office_codes_are_canonical_uppercase(): void
    {
        foreach (Office::CODES as $code) {
            $this->assertSame(strtoupper($code), $code);
            $this->assertSame(trim($code), $code);
        }
    }

    public function test_request_input_is_validated_against_the_whitelist(): void
    {
        // $_GET['location'] was once trusted directly — an open-redirect vector
        // already patched once in the legacy app.
        $this->assertTrue(Office::isAllowed('doh'));
        $this->assertTrue(Office::isAllowed(' DOH '));
        $this->assertFalse(Office::isAllowed('https://evil.example'));
        $this->assertFalse(Office::isAllowed('../admin'));
        $this->assertFalse(Office::isAllowed(''));
        $this->assertFalse(Office::isAllowed(null));
    }

    public function test_labels_fall_back_rather_than_throwing(): void
    {
        $this->assertSame('CSC FO-Department of Health (DOH)', Office::label('doh'));
        $this->assertSame('NOPE', Office::label('nope'));
        $this->assertSame('Unassigned', Office::label(''));
    }

    public function test_the_whitelist_matches_the_legacy_one(): void
    {
        // Drift here means a field office silently loses access, or gains it.
        $legacy = [
            'HRD', 'HQ', 'CCG', 'DOH', 'MANILA', 'OP', 'DOST', 'PNP', 'DBP',
            'GSIS', 'MAKATI', 'NIA', 'UP', 'TESDA', 'PCC', 'BFP', 'DILG',
            'DENR', 'DA', 'BSP', 'DPWH', 'HREP', 'BIR', 'COA', 'DND',
        ];

        $this->assertSame($legacy, Office::CODES);
        $this->assertCount(25, Office::CODES);
    }
}
