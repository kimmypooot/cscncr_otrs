<?php

namespace Tests\Feature;

use App\Models\CollectingOfficer;
use App\Models\Participant;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

/**
 * Maintenance of the collecting-officer list.
 *
 * Two properties carry this file:
 *
 *  1. The whole module is HRD's. A field-office account can sign in and must
 *     get 403 from every route, including the read one — which is why they are
 *     all asserted, not just the destructive ones.
 *
 *  2. `participants.collecting_officer` links by NAME, with no foreign key, so
 *     a rename or a delete here can leave a receipt naming an officer the
 *     system can no longer identify. 896 production rows are already in that
 *     state from the legacy delete endpoint. Most of what follows pins down
 *     exactly when that is refused, when it is allowed, and what is audited.
 */
class CollectingOfficerTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createCollectingOfficerTable();

        Schema::create('audit_log', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('action', 40);
            $table->string('entity_type', 40)->nullable();
            $table->string('entity_id', 64)->nullable();
            $table->string('actor', 64)->nullable();
            $table->string('actor_role', 40)->nullable();
            $table->string('detail', 500)->nullable();
            $table->text('before_json')->nullable();
            $table->text('after_json')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    private function officer(array $overrides = []): CollectingOfficer
    {
        return CollectingOfficer::forceCreate(array_merge([
            'name'     => 'Imelda R. Banzon',
            'position' => 'Director II',
            'location' => 'MANILA',
        ], $overrides));
    }

    /**
     * A participant with a payment recorded against an officer's name.
     *
     * Every NOT NULL column has to be named: the real table has no DEFAULT for
     * most of them, and Laravel's strict sql_mode does not forgive that the way
     * the legacy INSERT does.
     */
    private function participantPaidBy(string $officerName, array $overrides = []): Participant
    {
        $row = [];

        foreach ([
            'fname' => 'JUAN', 'mname' => 'D.', 'lname' => 'DELA CRUZ',
            'email' => 'juan@example.gov.ph', 'pwd' => '', 'civilstatus' => 'Single',
            'mobileno' => '09171234567', 'salary_grade' => '11', 'positiontitle' => 'Clerk',
            'position_level' => 'Rank and File', 'employment_status' => 'Permanent',
            'agency_unit' => '', 'agency_name' => 'CSC', 'sector' => 'National Government',
            'location' => 'MANILA', 'food_restrictions' => '', 'agency_address' => '',
            'home_address' => '', 'radioPersonal' => 'Yes', 'radioCharge' => 'Yes',
            'radioCert' => 'Yes', 'civil_servant' => 'Yes', 'training' => 'Records Management',
            'date_training' => 'March 2-4, 2026', 'status_training' => '', 'status' => 'Paid',
            'orno' => '1234', 'ordate' => '2026-03-02', 'remarks' => '', 'proof_file' => '',
            'day1_status' => '', 'day2_status' => '', 'day3_status' => '', 'day4_status' => '',
            'day5_status' => '', 'day1_file' => '', 'day2_file' => '', 'day3_file' => '',
            'day4_file' => '', 'day5_file' => '', 'cert_file' => '', 'timereg' => '',
        ] as $column => $value) {
            $row[$column] = $value;
        }

        $row['collecting_officer'] = $officerName;
        $row['age'] = 30;

        return Participant::forceCreate(array_merge($row, $overrides));
    }

    private function auditActions(): array
    {
        return DB::table('audit_log')->pluck('action')->all();
    }

    // ------------------------------------------------------------ authorisation

    /**
     * Every route, including the read one.
     *
     * A field office is legitimately signed in, so this is the boundary that
     * actually matters: it is not stopped at the door, it is stopped at this
     * module. The ids used are REAL, because the interesting failure is the
     * one where a valid id leaks through.
     */
    public function test_a_field_office_account_gets_403_on_every_route(): void
    {
        $officer = $this->officer();
        $fieldOffice = $this->fieldOffice('DOH');

        $cases = [
            ['get', '/admin/collecting-officers', []],
            ['post', '/admin/collecting-officers', [
                'name' => 'X', 'position' => 'Y', 'location' => 'DOH',
            ]],
            ['put', '/admin/collecting-officers/' . $officer->id, [
                'name' => 'X', 'position' => 'Y', 'location' => 'DOH',
            ]],
            ['delete', '/admin/collecting-officers/' . $officer->id, []],
        ];

        foreach ($cases as [$method, $url, $payload]) {
            $this->actingAs($fieldOffice)
                ->{$method}($url, $payload)
                ->assertForbidden();
        }

        // Nothing leaked through any of them.
        $this->assertSame(1, CollectingOfficer::query()->count());
        $this->assertSame('Imelda R. Banzon', $officer->refresh()->name);
    }

    /**
     * The guard runs before route-model binding, so a missing id is also 403
     * and not 404 — a field office cannot probe which officer ids are real.
     */
    public function test_a_field_office_cannot_tell_a_real_id_from_a_missing_one(): void
    {
        $officer = $this->officer();

        $this->actingAs($this->fieldOffice('DOH'))
            ->delete('/admin/collecting-officers/' . $officer->id)
            ->assertForbidden();

        $this->actingAs($this->fieldOffice('DOH', [
            'username' => 'doh2', 'email' => 'doh2@csc.gov.ph',
        ]))->delete('/admin/collecting-officers/999999')->assertForbidden();
    }

    public function test_an_anonymous_visitor_is_not_shown_the_list(): void
    {
        $this->get('/admin/collecting-officers')->assertRedirect();
    }

    public function test_hrd_can_open_the_list(): void
    {
        $this->officer();

        $this->actingAs($this->hrdAdmin())
            ->get('/admin/collecting-officers')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('collecting-officers/Index')
                ->has('officers', 1)
                ->where('officers.0.name', 'Imelda R. Banzon')
                ->where('officers.0.locationLabel', 'CSC FO-Manila'));
    }

    // -------------------------------------------------------------------- add

    public function test_hrd_can_add_an_officer_and_the_entry_is_audited(): void
    {
        $this->actingAs($this->hrdAdmin())
            ->post('/admin/collecting-officers', [
                'name'     => 'Daisy F. Santos',
                'position' => 'Senior Human Resource Specialist',
                'location' => 'NIA',
            ])
            ->assertRedirect();

        $officer = CollectingOfficer::query()->firstOrFail();

        $this->assertSame('Daisy F. Santos', $officer->name);
        $this->assertSame('NIA', $officer->location);
        $this->assertContains('COLLECTING_OFFICER_ADDED', $this->auditActions());
    }

    public function test_the_office_must_be_a_known_csc_office(): void
    {
        $this->actingAs($this->hrdAdmin())
            ->post('/admin/collecting-officers', [
                'name' => 'A Person', 'position' => 'Director II', 'location' => 'NOWHERE',
            ])
            ->assertSessionHasErrors('location');

        $this->assertSame(0, CollectingOfficer::query()->count());
    }

    /**
     * The same person may collect for several offices — three production rows
     * are one officer — but not twice for the same one.
     */
    public function test_one_officer_may_serve_several_offices_but_not_the_same_one_twice(): void
    {
        $hrd = $this->hrdAdmin();
        $this->officer(['name' => 'Noel V. Salumbides', 'location' => 'CCG']);

        $this->actingAs($hrd)->post('/admin/collecting-officers', [
            'name' => 'Noel V. Salumbides', 'position' => 'Director II', 'location' => 'DOH',
        ])->assertSessionHasNoErrors();

        $this->actingAs($hrd)->post('/admin/collecting-officers', [
            'name' => 'noel v. salumbides', 'position' => 'Director II', 'location' => 'ccg',
        ])->assertSessionHasErrors('name');

        $this->assertSame(2, CollectingOfficer::query()->count());
    }

    /**
     * The table is latin1_swedish_ci. Word punctuation is folded rather than
     * rejected; a genuinely latin1 letter is left alone, because one real
     * officer is "Henry B. Peliño".
     */
    public function test_word_punctuation_is_folded_and_latin1_letters_are_kept(): void
    {
        $hrd = $this->hrdAdmin();

        $this->actingAs($hrd)->post('/admin/collecting-officers', [
            'name'     => "Henry B. Peli\u{00F1}o",
            'position' => "Director \u{2013} II",
            'location' => 'BFP',
        ])->assertSessionHasNoErrors();

        $officer = CollectingOfficer::query()->firstOrFail();

        $this->assertSame("Henry B. Peli\u{00F1}o", $officer->name);
        $this->assertSame('Director - II', $officer->position);
    }

    public function test_a_character_that_cannot_be_stored_is_rejected(): void
    {
        $this->actingAs($this->hrdAdmin())
            ->post('/admin/collecting-officers', [
                // CJK has no latin1 representation and no fold.
                'name' => "Officer \u{4E2D}", 'position' => 'Director II', 'location' => 'BFP',
            ])
            ->assertSessionHasErrors('name');

        $this->assertSame(0, CollectingOfficer::query()->count());
    }

    // ----------------------------------------------------------------- rename

    public function test_position_and_office_can_be_edited_without_touching_receipts(): void
    {
        $officer = $this->officer();
        $this->participantPaidBy('Imelda R. Banzon');

        $this->actingAs($this->hrdAdmin())
            ->put('/admin/collecting-officers/' . $officer->id, [
                'name' => 'Imelda R. Banzon', 'position' => 'Director IV', 'location' => 'HQ',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Director IV', $officer->refresh()->position);
        $this->assertSame('HQ', $officer->location);

        // The receipt is untouched and the cascade verb never appears.
        $this->assertSame(
            'Imelda R. Banzon',
            Participant::query()->firstOrFail()->collecting_officer,
        );
        $this->assertContains('COLLECTING_OFFICER_EDITED', $this->auditActions());
        $this->assertNotContains('COLLECTING_OFFICER_REFS_REWRITTEN', $this->auditActions());
    }

    /**
     * THE CENTRAL RULE for renaming. The name is what the receipt carries, so
     * changing it on the last entry holding that name would strand every
     * participant row naming it. Refused, with the count, unless consent is
     * explicit.
     */
    public function test_renaming_the_last_entry_for_a_referenced_name_is_refused(): void
    {
        $officer = $this->officer();
        $this->participantPaidBy('Imelda R. Banzon');
        $this->participantPaidBy('Imelda R. Banzon', ['email' => 'two@example.gov.ph']);

        $response = $this->actingAs($this->hrdAdmin())
            ->put('/admin/collecting-officers/' . $officer->id, [
                'name' => 'Imelda R. Banzon-Reyes', 'position' => 'Director II', 'location' => 'MANILA',
            ]);

        $response->assertSessionHasErrors('name');
        $this->assertStringContainsString('2 participant record(s)', session('errors')->first('name'));

        // Neither side moved.
        $this->assertSame('Imelda R. Banzon', $officer->refresh()->name);
        $this->assertSame(2, Participant::query()
            ->where('collecting_officer', 'Imelda R. Banzon')->count());
    }

    /**
     * With consent, the rename and the receipts move together — one
     * transaction, and its own audit verb so the mass change is findable.
     */
    public function test_renaming_with_consent_rewrites_the_receipts_and_logs_it_separately(): void
    {
        $officer = $this->officer();
        $this->participantPaidBy('Imelda R. Banzon');

        // A trailing space and a lowercase variant are matched too — the
        // comparison is UPPER(TRIM()), not equality on the raw column.
        $this->participantPaidBy('imelda r. banzon ', ['email' => 'two@example.gov.ph']);

        // A different officer's receipt must be left strictly alone.
        $this->participantPaidBy('Margarita G. Reyes', ['email' => 'three@example.gov.ph']);

        $this->actingAs($this->hrdAdmin())
            ->put('/admin/collecting-officers/' . $officer->id, [
                'name'               => 'Imelda R. Banson',
                'position'           => 'Director II',
                'location'           => 'MANILA',
                'rewrite_references' => true,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Imelda R. Banson', $officer->refresh()->name);
        $this->assertSame(2, Participant::query()
            ->where('collecting_officer', 'Imelda R. Banson')->count());
        $this->assertSame(1, Participant::query()
            ->where('collecting_officer', 'Margarita G. Reyes')->count());

        $this->assertContains('COLLECTING_OFFICER_REFS_REWRITTEN', $this->auditActions());

        $entry = DB::table('audit_log')
            ->where('action', 'COLLECTING_OFFICER_REFS_REWRITTEN')->firstOrFail();

        $this->assertStringContainsString('2 participant record(s)', (string) $entry->detail);
        $this->assertStringContainsString('Imelda R. Banzon', (string) $entry->before_json);
        $this->assertStringContainsString('Imelda R. Banson', (string) $entry->after_json);
    }

    /**
     * When the same person is listed for another office, the name still
     * resolves after the rename, so nothing is stranded and no consent is
     * needed. This is the duplicate-row reality of the real table: 27 rows
     * cover 21 people.
     */
    public function test_renaming_one_of_several_entries_for_a_name_needs_no_consent(): void
    {
        $manila = $this->officer(['name' => 'Noel V. Salumbides', 'location' => 'CCG']);
        $this->officer(['name' => 'Noel V. Salumbides', 'location' => 'DOH']);
        $this->participantPaidBy('Noel V. Salumbides');

        $this->actingAs($this->hrdAdmin())
            ->put('/admin/collecting-officers/' . $manila->id, [
                'name' => 'Noel V. Salumbidez', 'position' => 'Director II', 'location' => 'CCG',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Noel V. Salumbidez', $manila->refresh()->name);

        // Not a cascade: the receipt keeps what was printed on it.
        $this->assertSame(
            'Noel V. Salumbides',
            Participant::query()->firstOrFail()->collecting_officer,
        );
    }

    public function test_an_unreferenced_officer_can_be_renamed_freely(): void
    {
        $officer = $this->officer();

        $this->actingAs($this->hrdAdmin())
            ->put('/admin/collecting-officers/' . $officer->id, [
                'name' => 'Imelda R. Banzon-Reyes', 'position' => 'Director II', 'location' => 'MANILA',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Imelda R. Banzon-Reyes', $officer->refresh()->name);
    }

    // ----------------------------------------------------------------- delete

    public function test_deleting_an_unreferenced_officer_works_and_is_audited(): void
    {
        $officer = $this->officer();

        $this->actingAs($this->hrdAdmin())
            ->delete('/admin/collecting-officers/' . $officer->id)
            ->assertSessionHasNoErrors();

        $this->assertSame(0, CollectingOfficer::query()->count());

        $entry = DB::table('audit_log')
            ->where('action', 'COLLECTING_OFFICER_DELETED')->firstOrFail();

        // The snapshot has to outlive its subject — there is nothing to join to.
        $this->assertStringContainsString('Imelda R. Banzon', (string) $entry->before_json);
        $this->assertStringContainsString('Director II', (string) $entry->before_json);
    }

    /**
     * THE CENTRAL RULE for deleting, and the one the legacy delete_co.php got
     * wrong: it ran an unconditional DELETE, which is how 896 participant rows
     * came to name three officers that no longer exist.
     */
    public function test_deleting_the_last_entry_for_a_referenced_name_is_refused(): void
    {
        $officer = $this->officer();
        $this->participantPaidBy('Imelda R. Banzon');

        $response = $this->actingAs($this->hrdAdmin())
            ->delete('/admin/collecting-officers/' . $officer->id);

        $response->assertSessionHasErrors('id');
        $this->assertStringContainsString('1 participant record(s)', session('errors')->first('id'));

        $this->assertSame(1, CollectingOfficer::query()->count());
        $this->assertNotContains('COLLECTING_OFFICER_DELETED', $this->auditActions());
    }

    /**
     * Case and whitespace must not be a way around the guard. The production
     * column is latin1_swedish_ci (case-insensitive) but SQLite is not, so the
     * comparison is UPPER(TRIM()) on both sides rather than a bare equality
     * that happens to work on one engine.
     */
    public function test_the_delete_guard_is_not_defeated_by_case_or_whitespace(): void
    {
        $officer = $this->officer(['name' => 'Imelda R. Banzon']);
        $this->participantPaidBy('  imelda r. banzon  ');

        $this->actingAs($this->hrdAdmin())
            ->delete('/admin/collecting-officers/' . $officer->id)
            ->assertSessionHasErrors('id');

        $this->assertSame(1, CollectingOfficer::query()->count());
    }

    /**
     * Deleting one of several entries for the same person is allowed: the name
     * still resolves through the remaining entry, so no receipt is stranded.
     * What it does is stop that office offering them for new payments.
     */
    public function test_deleting_one_of_several_entries_for_a_name_is_allowed(): void
    {
        $ccg = $this->officer(['name' => 'Noel V. Salumbides', 'location' => 'CCG']);
        $this->officer(['name' => 'Noel V. Salumbides', 'location' => 'DOH']);
        $this->participantPaidBy('Noel V. Salumbides');

        $this->actingAs($this->hrdAdmin())
            ->delete('/admin/collecting-officers/' . $ccg->id)
            ->assertSessionHasNoErrors();

        $this->assertSame(1, CollectingOfficer::query()->count());
        $this->assertSame(
            'Noel V. Salumbides',
            Participant::query()->firstOrFail()->collecting_officer,
        );

        $entry = DB::table('audit_log')
            ->where('action', 'COLLECTING_OFFICER_DELETED')->firstOrFail();

        $this->assertStringContainsString('still held by another entry', (string) $entry->detail);
    }

    // --------------------------------------------------- stranded receipt names

    /**
     * Names on receipts that no entry accounts for are reported, not hidden.
     * Three such names cover 896 production rows today, left behind by the
     * legacy delete endpoint, and nothing in the legacy UI ever said so.
     */
    public function test_receipt_names_with_no_matching_entry_are_reported(): void
    {
        $this->officer();
        $this->participantPaidBy('Ma. Teresa Cruz-Lunod');
        $this->participantPaidBy('Ma. Teresa Cruz-Lunod', ['email' => 'two@example.gov.ph']);
        $this->participantPaidBy('Roderick J. Romualdo', ['email' => 'three@example.gov.ph']);

        // A participant with no payment recorded is not a stranded name.
        $this->participantPaidBy('', ['email' => 'four@example.gov.ph']);

        $this->actingAs($this->hrdAdmin())
            ->get('/admin/collecting-officers')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('unmatched', 2)
                ->where('unmatched.0.name', 'MA. TERESA CRUZ-LUNOD')
                ->where('unmatched.0.participants', 2)
                ->where('unmatched.1.name', 'RODERICK J. ROMUALDO'));
    }

    public function test_the_list_reports_what_each_entry_costs_to_change(): void
    {
        $this->officer(['name' => 'Noel V. Salumbides', 'location' => 'CCG']);
        $this->officer(['name' => 'Noel V. Salumbides', 'location' => 'DOH']);
        $this->officer(['name' => 'Jane B. Savedra', 'location' => 'UP']);
        $this->participantPaidBy('Noel V. Salumbides');
        $this->participantPaidBy('Jane B. Savedra', ['email' => 'two@example.gov.ph']);

        $this->actingAs($this->hrdAdmin())
            ->get('/admin/collecting-officers')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('officers', 3)
                // Ordered by location: CCG, DOH, UP.
                ->where('officers.0.references', 1)
                ->where('officers.0.sharedWithAnotherEntry', true)
                ->where('officers.0.canDelete', true)
                ->where('officers.0.renameNeedsConsent', false)
                ->where('officers.2.name', 'Jane B. Savedra')
                ->where('officers.2.references', 1)
                ->where('officers.2.sharedWithAnotherEntry', false)
                ->where('officers.2.canDelete', false)
                ->where('officers.2.renameNeedsConsent', true));
    }
}
