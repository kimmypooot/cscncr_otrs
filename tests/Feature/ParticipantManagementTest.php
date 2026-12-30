<?php

namespace Tests\Feature;

use App\Http\Controllers\MyTrainingsController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Mail\ParticipantNotice;
use App\Mail\SignInCode;
use App\Models\EmailTemplate;
use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Models\Training;
use App\Services\AttendanceService;
use App\Services\ParticipantNoticeService;
use App\Services\SecureStorage;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

/**
 * Staff participant management.
 *
 * The bulk of this file is about ONE property: a field office must not be able
 * to reach another office's participants, by any route, whether or not the id
 * was handed to it. A scoped list is not enough on its own — the actions have
 * to re-check — so each action is tested against a participant the caller is
 * not entitled to.
 */
class ParticipantManagementTest extends TestCase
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
        $this->createCollectingOfficerTable();
        $this->createSystemSettingsTable();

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

    private function training(array $overrides = []): Training
    {
        return Training::forceCreate(array_merge([
            'name'        => 'Records Management Course',
            'start_date'  => '2026-03-02',
            'end_date'    => '2026-03-04',
            'deadline'    => '2026-02-20',
            'location'    => 'Webinar Format',
            'fee'         => '3,200',
            'mode'        => 'Online',
            'status_trng' => Training::CYCLE_ONGOING_REGISTRATION,
            'level'       => 'Technical',
            'slots'       => 5,
            'status'      => 'Active',
        ], $overrides));
    }

    private function participant(array $overrides = []): Participant
    {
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
            'fname'           => 'JUAN',
            'mname'           => 'D',
            'lname'           => 'SANTOS',
            'email'           => 'juan@example.ph',
            'age'             => 34,
            'agency_name'     => 'Department of Health',
            'training'        => 'Records Management Course',
            'date_training'   => 'March 02-04, 2026',
            'location'        => 'DOH',
            'status'          => Participant::STATUS_PENDING,
            'status_training' => Participant::TRAINING_NOT_COMPLETED,
        ], $overrides));
    }

    private function audit(string $action): ?object
    {
        return DB::table('audit_log')->where('action', $action)->latest('id')->first();
    }

    // =====================================================================
    // THE BOUNDARY
    // =====================================================================

    public function test_a_field_office_sees_only_its_own_rows_in_the_roster(): void
    {
        $training = $this->training();
        $this->participant(['location' => 'DOH', 'lname' => 'MINE']);
        $this->participant(['location' => 'MANILA', 'lname' => 'THEIRS', 'email' => 'b@x.ph']);

        $this->actingAs($this->fieldOffice('DOH'))
            ->get('/admin/trainings/' . $training->id . '/participants')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('participants/Index')
                ->has('participants.data', 1)
                ->where('participants.data.0.name', 'MINE, JUAN D'));
    }

    public function test_hrd_sees_every_office_in_the_roster(): void
    {
        $training = $this->training();
        $this->participant(['location' => 'DOH']);
        $this->participant(['location' => 'MANILA', 'email' => 'b@x.ph']);

        $this->actingAs($this->hrdAdmin())
            ->get('/admin/trainings/' . $training->id . '/participants')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('participants.data', 2));
    }

    public function test_the_counts_are_computed_from_the_scoped_query(): void
    {
        // Otherwise a field office is told how many registrations exist outside
        // its own office, which is the same leak by another name.
        $training = $this->training();
        $this->participant(['location' => 'DOH', 'status' => Participant::STATUS_PAID]);
        $this->participant(['location' => 'MANILA', 'status' => Participant::STATUS_PAID, 'email' => 'b@x.ph']);
        $this->participant(['location' => 'MANILA', 'status' => Participant::STATUS_PAID, 'email' => 'c@x.ph']);

        $this->actingAs($this->fieldOffice('DOH'))
            ->get('/admin/trainings/' . $training->id . '/participants')
            ->assertInertia(fn ($page) => $page
                ->where('counts.All', 1)
                ->where('counts.Paid', 1));
    }

    /** Every action, against a participant the caller is not entitled to. */
    public static function crossOfficeActions(): array
    {
        return [
            'view'    => ['get',    '', []],
            'edit'    => ['put',    '', ['fname' => 'X', 'lname' => 'Y', 'email' => 'x@y.ph', 'age' => 30]],
            'payment' => ['post',   '/payment', ['status' => 'Paid']],
            'delete'  => ['delete', '', []],
            'file'    => ['get',    '/files/proof', []],
            'proof'   => ['delete', '/proof', []],
            'withdrawal' => ['post', '/withdrawal', []],
        ];
    }

    #[DataProvider('crossOfficeActions')]
    public function test_a_field_office_cannot_act_on_another_offices_participant(
        string $method,
        string $suffix,
        array $payload,
    ): void {
        $this->training();
        $other = $this->participant(['location' => 'MANILA']);

        $this->actingAs($this->fieldOffice('DOH'))
            ->{$method}('/admin/participants/' . $other->id . $suffix, $payload)
            ->assertForbidden();
    }

    public function test_a_field_office_can_act_on_its_own_participant(): void
    {
        $this->training();
        $mine = $this->participant(['location' => 'DOH']);

        $this->actingAs($this->fieldOffice('DOH'))
            ->post('/admin/participants/' . $mine->id . '/payment', ['status' => 'Paid'])
            ->assertRedirect();

        $this->assertSame('Paid', $mine->refresh()->status);
    }

    public function test_deleting_a_proof_clears_it_and_records_where_the_file_was(): void
    {
        $this->training();
        $mine = $this->participant(['proof_file' => 'outputs/x/proof.pdf', 'status' => 'Pending']);
        $this->actingAs($this->fieldOffice('DOH'));

        $this->delete('/admin/participants/' . $mine->id . '/proof', ['reason' => 'Wrong file.'])->assertRedirect();

        $this->assertSame(['', 'Pending'], [$mine->refresh()->proof_file, $mine->status]);
        $this->assertStringContainsString('proof.pdf', $this->audit('PROOF_OF_PAYMENT_DELETED')->before_json);

        $this->delete('/admin/participants/' . $mine->id . '/proof', ['reason' => 'Wrong file.'])->assertNotFound();
    }

    public function test_only_the_participants_own_office_officers_are_offered(): void
    {
        $this->training();
        $mine = $this->participant(['location' => 'HRep']);
        DB::table('collecting_officer')->insert([
            ['name' => 'OURS', 'location' => 'HREP', 'position' => ''],
            ['name' => 'THEIRS', 'location' => 'DOH', 'position' => ''],
        ]);

        $this->actingAs($this->hrdAdmin())->get('/admin/participants/' . $mine->id)
            ->assertInertia(fn ($page) => $page->where('payment.officers', ['OURS']));
    }

    public function test_an_anonymous_visitor_is_sent_to_sign_in(): void
    {
        $training = $this->training();

        $this->get('/admin/trainings/' . $training->id . '/participants')->assertRedirect('/login');
    }

    public function test_the_mixed_case_hrep_office_can_reach_its_own_rows(): void
    {
        // 84 production rows store "HRep", not "HREP".
        $this->training();
        $theirs = $this->participant(['location' => 'HRep']);

        $this->actingAs($this->fieldOffice('HREP'))
            ->get('/admin/participants/' . $theirs->id)
            ->assertOk();
    }

    // =====================================================================
    // PAYMENT
    // =====================================================================

    public function test_recording_a_payment_writes_an_audit_entry_with_before_and_after(): void
    {
        $this->training();
        $p = $this->participant(['status' => Participant::STATUS_PENDING]);

        $this->actingAs($this->hrdAdmin())->post('/admin/participants/' . $p->id . '/payment', [
            'status' => 'Paid',
            'orno'   => '1234567',
            'ordate' => '2026-03-01',
            'collecting_officer' => 'M. REYES',
        ])->assertRedirect();

        $p->refresh();
        $this->assertSame('Paid', $p->status);
        $this->assertSame('1234567', $p->orno);
        $this->assertSame('M. REYES', $p->collecting_officer);

        $entry = $this->audit('PAYMENT_STATUS_CHANGED');
        $this->assertNotNull($entry);
        $this->assertSame('Pending', json_decode($entry->before_json, true)['status']);
        $this->assertSame('Paid', json_decode($entry->after_json, true)['status']);
    }

    public function test_an_unknown_payment_status_is_refused(): void
    {
        // Payment status decides whether someone is treated as having paid, so
        // it is an allowlist, not free text.
        $this->training();
        $p = $this->participant();

        $this->actingAs($this->hrdAdmin())
            ->post('/admin/participants/' . $p->id . '/payment', ['status' => 'Definitely Paid'])
            ->assertSessionHasErrors('status');

        $this->assertSame(Participant::STATUS_PENDING, $p->refresh()->status);
    }

    public function test_every_allowed_status_is_accepted(): void
    {
        $this->training();
        $p = $this->participant();
        $hrd = $this->hrdAdmin();

        foreach (Participant::PAYMENT_STATUSES as $status) {
            $this->actingAs($hrd)
                ->post('/admin/participants/' . $p->id . '/payment', ['status' => $status])
                ->assertSessionHasNoErrors();

            $this->assertSame($status, $p->refresh()->status);
        }
    }

    // =====================================================================
    // EDITING
    // =====================================================================

    public function test_an_edit_is_audited_with_only_the_changed_fields(): void
    {
        $this->training();
        $p = $this->participant(['positiontitle' => 'Clerk III']);

        $this->actingAs($this->hrdAdmin())->put('/admin/participants/' . $p->id, [
            'fname' => 'Juan', 'lname' => 'Santos', 'email' => 'juan@example.ph',
            'age' => 34, 'positiontitle' => 'Administrative Officer II',
        ])->assertRedirect();

        $entry = $this->audit('PARTICIPANT_UPDATED');
        $this->assertNotNull($entry);
        $after = json_decode($entry->after_json, true);
        $this->assertSame('Administrative Officer II', $after['positiontitle']);
        $this->assertArrayNotHasKey('age', $after, 'unchanged fields are not logged');
    }

    public function test_names_are_stored_uppercase_and_email_lowercase(): void
    {
        // The whole roster relies on this convention, and so do the storage
        // folder names derived from it.
        $this->training();
        $p = $this->participant();

        $this->actingAs($this->hrdAdmin())->put('/admin/participants/' . $p->id, [
            'fname' => 'juan', 'lname' => 'dela cruz', 'email' => 'JUAN@EXAMPLE.PH', 'age' => 34,
        ]);

        $p->refresh();
        $this->assertSame('JUAN', $p->fname);
        $this->assertSame('DELA CRUZ', $p->lname);
        $this->assertSame('juan@example.ph', $p->email);
    }

    public function test_a_field_office_cannot_reassign_a_participant_to_another_office(): void
    {
        // That would move the record out of its own reach, which is a transfer
        // and HRD's call.
        $this->training();
        $p = $this->participant(['location' => 'DOH']);

        $this->actingAs($this->fieldOffice('DOH'))->put('/admin/participants/' . $p->id, [
            'fname' => 'Juan', 'lname' => 'Santos', 'email' => 'juan@example.ph',
            'age' => 34, 'location' => 'MANILA',
        ])->assertRedirect();

        $this->assertSame('DOH', $p->refresh()->location);
    }

    public function test_hrd_may_reassign_the_office(): void
    {
        $this->training();
        $p = $this->participant(['location' => 'DOH']);

        $this->actingAs($this->hrdAdmin())->put('/admin/participants/' . $p->id, [
            'fname' => 'Juan', 'lname' => 'Santos', 'email' => 'juan@example.ph',
            'age' => 34, 'location' => 'MANILA',
        ]);

        $this->assertSame('MANILA', $p->refresh()->location);
    }

    public function test_an_emptied_field_is_cleared_and_unstorable_text_is_refused(): void
    {
        $this->training();
        $p = $this->participant(['remarks' => 'Old note']);
        $this->actingAs($this->hrdAdmin());
        $same = ['fname' => 'Juan', 'lname' => 'Santos', 'email' => 'juan@example.ph', 'age' => 34];

        $this->put('/admin/participants/' . $p->id, $same + ['remarks' => '', 'location' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['', 'DOH'], [$p->refresh()->remarks, $p->location]);

        $this->put('/admin/participants/' . $p->id, $same + ['remarks' => '漢字'])->assertSessionHasErrors('remarks');
    }

    public function test_deletion_returns_the_seat_to_that_run_only(): void
    {
        $run = $this->training(['slots' => 3]);
        $other = $this->training(['slots' => 3, 'start_date' => '2026-06-01', 'end_date' => '2026-06-02']);
        $p = $this->participant(['training_start_date' => '2026-03-02', 'training_end_date' => '2026-03-04']);

        $this->actingAs($this->hrdAdmin())->delete('/admin/participants/' . $p->id)
            ->assertRedirect('/admin/trainings/' . $run->id . '/participants');

        $this->assertSame([4, 3], [$run->refresh()->slots, $other->refresh()->slots]);
    }

    public function test_an_unknown_office_code_is_refused(): void
    {
        $this->training();
        $p = $this->participant();

        $this->actingAs($this->hrdAdmin())->put('/admin/participants/' . $p->id, [
            'fname' => 'Juan', 'lname' => 'Santos', 'email' => 'juan@example.ph',
            'age' => 34, 'location' => 'ATLANTIS',
        ])->assertSessionHasErrors('location');
    }

    // =====================================================================
    // DELETION
    // =====================================================================

    public function test_deletion_logs_a_full_snapshot_before_removing_the_row(): void
    {
        // The entry has to outlive its subject; there is nothing to join to
        // afterwards.
        $training = $this->training(['slots' => 3]);
        $p = $this->participant(['status' => Participant::STATUS_PAID, 'orno' => '999']);
        $id = $p->id;

        $this->actingAs($this->hrdAdmin())->delete('/admin/participants/' . $id)->assertRedirect();

        $this->assertNull(Participant::find($id));

        $entry = $this->audit('PARTICIPANT_DELETED');
        $this->assertNotNull($entry);
        $before = json_decode($entry->before_json, true);
        $this->assertSame('SANTOS', $before['lname']);
        $this->assertSame('999', $before['orno']);
        $this->assertStringContainsString('Records Management Course', $entry->detail);
    }

    public function test_deletion_returns_the_seat_to_the_programme(): void
    {
        $training = $this->training(['slots' => 3]);
        $p = $this->participant();

        $this->actingAs($this->hrdAdmin())->delete('/admin/participants/' . $p->id);

        $this->assertSame(4, $training->refresh()->slots);
    }

    public function test_deletion_keeps_the_uploaded_files(): void
    {
        // A proof-of-payment scan is evidence of a transaction. If the
        // registration went in error, the bytes are the only way back.
        $this->training();
        $p = $this->participant(['proof_file' => 'admin/hrd/outputs/T/D/N/proof.pdf']);

        $this->actingAs($this->hrdAdmin())->delete('/admin/participants/' . $p->id);

        $entry = $this->audit('PARTICIPANT_DELETED');
        $this->assertStringContainsString('1 uploaded file(s) retained', $entry->detail);
    }

    // =====================================================================
    // TRANSFER
    // =====================================================================

    public function test_a_field_office_cannot_transfer(): void
    {
        $this->training();
        $target = $this->training(['name' => 'Other Course']);
        $p = $this->participant(['location' => 'DOH']);

        $this->actingAs($this->fieldOffice('DOH'))->post('/admin/participants/transfer', [
            'participant_ids' => [$p->id],
            'training_id' => $target->id,
        ])->assertForbidden();

        $this->assertSame('Records Management Course', $p->refresh()->training);
    }

    public function test_a_transfer_moves_the_programme_and_the_seat(): void
    {
        $origin = $this->training(['slots' => 3]);
        $target = $this->training(['name' => 'Other Course', 'slots' => 7, 'start_date' => '2026-05-04', 'end_date' => '2026-05-06']);
        $p = $this->participant();

        $this->actingAs($this->hrdAdmin())->post('/admin/participants/transfer', [
            'participant_ids' => [$p->id],
            'training_id' => $target->id,
        ])->assertRedirect();

        $p->refresh();
        $this->assertSame('Other Course', $p->training);
        // The stored date string must read like the 22,866 already in the table.
        $this->assertSame('May 04-06, 2026', $p->date_training);

        $this->assertSame(4, $origin->refresh()->slots, 'origin gets the seat back');
        $this->assertSame(6, $target->refresh()->slots, 'target gives one up');
    }

    public function test_a_transfer_into_a_full_programme_is_refused(): void
    {
        $this->training(['slots' => 3]);
        $target = $this->training(['name' => 'Other Course', 'slots' => 0]);
        $p = $this->participant();

        $this->actingAs($this->hrdAdmin())->post('/admin/participants/transfer', [
            'participant_ids' => [$p->id],
            'training_id' => $target->id,
        ])->assertSessionHasErrors('newTrainingId');

        $this->assertSame('Records Management Course', $p->refresh()->training);
    }

    public function test_a_transfer_is_audited(): void
    {
        $this->training();
        $target = $this->training(['name' => 'Other Course']);
        $p = $this->participant();

        $this->actingAs($this->hrdAdmin())->post('/admin/participants/transfer', [
            'participant_ids' => [$p->id],
            'training_id' => $target->id,
        ]);

        $entry = $this->audit('PARTICIPANT_TRANSFERRED');
        $this->assertNotNull($entry);
        $this->assertStringContainsString('Records Management Course → Other Course', $entry->detail);
    }

    public function test_an_unknown_target_programme_is_refused(): void
    {
        $this->training();
        $p = $this->participant();

        $this->actingAs($this->hrdAdmin())->post('/admin/participants/transfer', [
            'participant_ids' => [$p->id],
            'training_id' => 99999,
        ])->assertSessionHasErrors('training_id');
    }

    // =====================================================================
    // FILES
    // =====================================================================

    public function test_the_slot_is_a_closed_list_not_a_path(): void
    {
        $this->training();
        $p = $this->participant(['proof_file' => 'admin/hrd/outputs/T/D/N/proof.pdf']);
        $hrd = $this->hrdAdmin();

        foreach (['passwd', 'cert', 'day9'] as $slot) {
            $this->actingAs($hrd)
                ->get('/admin/participants/' . $p->id . '/files/' . $slot)
                ->assertNotFound();
        }
    }

    public function test_a_file_whose_bytes_are_gone_is_reported_as_missing(): void
    {
        $this->training();
        $p = $this->participant(['proof_file' => 'admin/hrd/outputs/T/D/N/gone.pdf']);

        $this->actingAs($this->hrdAdmin())
            ->get('/admin/participants/' . $p->id . '/files/proof')
            ->assertNotFound();
    }

    // =====================================================================
    // DISCLOSURE
    // =====================================================================

    public function test_the_roster_does_not_ship_the_whole_row(): void
    {
        // 52 columns of personal data; a list view has no business sending
        // home addresses and contact numbers to the browser.
        $training = $this->training();
        $this->participant([
            'home_address' => '12 Private Street',
            'mobileno' => '09171234567',
            'food_restrictions' => 'Allergic to shellfish',
        ]);

        $response = $this->actingAs($this->hrdAdmin())
            ->get('/admin/trainings/' . $training->id . '/participants');

        $response->assertDontSee('12 Private Street');
        $response->assertDontSee('09171234567');
        $response->assertDontSee('Allergic to shellfish');
    }

    // =====================================================================
    // MANAGE PARTICIPANTS (every training, HRD only)
    // =====================================================================

    public function test_manage_participants_lists_each_person_once_with_all_their_trainings(): void
    {
        $this->participant(['location' => 'DOH', 'home_address' => '12 Private Street']);
        $this->participant(['location' => 'MANILA', 'training' => 'Deleted Course', 'email' => 'other@example.ph']);
        $this->participant(['location' => 'MANILA', 'fname' => 'ANA', 'lname' => 'REYES', 'email' => 'ana@example.ph', 'training' => 'Deleted Course Part 2']);

        $this->actingAs($this->hrdAdmin());

        $this->get(route('participants.manage'))->assertDontSee('12 Private Street')->assertInertia(fn ($page) => $page
            ->component('participants/Manage')
            ->where('participants.total', 2)
            ->has('participants.data.0.trainings', 1)
            ->has('participants.data.1.trainings', 2));

        // A full name spans columns; an office filter still shows the whole history.
        foreach ([['q' => 'juan santos'], ['office' => 'DOH'], ['q' => 'Deleted Course']] as $filter) {
            $this->get(route('participants.manage', $filter))->assertInertia(fn ($page) => $page
                ->where('participants.total', 1)
                ->has('participants.data.0.trainings', 2));
        }
    }

    public function test_a_registration_is_edited_and_deleted_from_the_list_of_all_participants(): void
    {
        $training = $this->training();
        $kept = $this->participant(['training' => 'Deleted Course']);
        $p = $this->participant(['home_address' => '12 Private Street', 'positiontitle' => 'Clerk']);
        $list = route('participants.manage', ['q' => 'santos']);
        $asked = fn (int $id) => $this->get(route('participants.manage', ['edit' => $id]), [
            'X-Inertia'                   => 'true',
            'X-Inertia-Version'           => (string) app(HandleInertiaRequests::class)->version(request()),
            'X-Inertia-Partial-Component' => 'participants/Manage',
            'X-Inertia-Partial-Data'      => 'editing',
        ]);

        $this->actingAs($this->fieldOffice('MANILA'));
        $asked($p->id)->assertForbidden();
        $this->get(route('choose.participants'))->assertForbidden();

        $this->actingAs($this->hrdAdmin());
        $this->get($list)->assertInertia(fn ($page) => $page->missing('editing')
            ->where('participants.data.0.trainings.0.position', 'Clerk'));
        $asked($p->id)->assertOk()
            ->assertJsonPath('props.editing.id', $p->id)
            ->assertJsonPath('props.editing.training', ['name' => 'Records Management Course', 'date' => 'March 02-04, 2026'])
            ->assertJsonPath('props.editing.record.positiontitle', 'Clerk')
            ->assertJsonPath('props.editing.record.status_training', Participant::TRAINING_NOT_COMPLETED)
            ->assertDontSee('12 Private Street');
        $asked(999999)->assertNotFound();

        $this->from($list)->delete(route('participants.destroy', [$p, 'stay' => 1]))->assertRedirect($list);
        $this->assertNull(Participant::find($p->id));
        $this->assertNotNull(Participant::find($kept->id));
        $this->assertSame(6, $training->refresh()->slots);
    }

    public function test_editing_a_person_corrects_all_their_trainings_but_no_namesake(): void
    {
        $this->travelTo('2026-03-01');
        $open = ['training_start_date' => '2026-03-02', 'training_end_date' => '2026-03-04'];
        $over = ['training_start_date' => '2025-03-02', 'training_end_date' => '2025-03-04', 'training' => 'Old Course'];

        $current = $this->participant($open + ['remarks' => 'Keep', 'agency_unit' => 'Records']);
        $second = $this->participant($open + ['training' => 'Second Course', 'email' => 'JUAN@example.ph', 'agency_unit' => 'Legal']);
        // Later and unfinished, but another address: never what the form is filled from.
        $namesake = $this->participant($open + ['training' => 'Third Course', 'email' => 'other@example.ph']);
        // The latest of the row, yet finished: the form is filled from an unfinished one.
        $finished = $this->participant($over);

        $form = [
            'fname' => 'Juanito', 'lname' => 'SANTOS', 'email' => 'new@example.ph', 'age' => 34,
            'agency_unit' => 'Legal', 'agency_name' => 'Department of Justice', 'remarks' => 'Not here', 'location' => 'MANILA',
        ];

        $this->actingAs($this->fieldOffice('DOH'))->put(route('participants.update-person', $current), $form)->assertForbidden();
        $this->actingAs($this->hrdAdmin());

        $this->get(route('participants.manage', ['edit' => $finished->id, 'person' => 1]), [
            'X-Inertia'                   => 'true',
            'X-Inertia-Version'           => (string) app(HandleInertiaRequests::class)->version(request()),
            'X-Inertia-Partial-Component' => 'participants/Manage',
            'X-Inertia-Partial-Data'      => 'editing',
        ])->assertOk()
            ->assertJsonPath('props.editing.id', $second->id)
            ->assertJsonPath('props.editing.person', ['email' => 'JUAN@example.ph', 'trainings' => 3, 'finished' => 1, 'others' => 1])
            ->assertJsonMissingPath('props.editing.record.remarks');

        // agency_unit is what $second already has, so $current keeps its own.
        $this->put(route('participants.update-person', $second), $form)->assertSessionHasNoErrors();

        foreach ([$current, $second, $finished] as $p) {
            $this->assertSame(['JUANITO', 'new@example.ph', 'DOH'], array_values($p->refresh()->only(['fname', 'email', 'location'])));
        }
        $this->assertSame(['Department of Justice', 'Records', 'Keep'], array_values($current->only(['agency_name', 'agency_unit', 'remarks'])));
        $this->assertSame('Department of Justice', $second->agency_name);
        $this->assertSame('Department of Health', $finished->agency_name);
        $this->assertSame(['JUAN', 'other@example.ph'], array_values($namesake->refresh()->only(['fname', 'email'])));
        $this->assertSame(3, DB::table('audit_log')->where('action', 'PARTICIPANT_UPDATED')->count());
    }

    public function test_a_bad_old_value_elsewhere_does_not_block_an_edit(): void
    {
        $p = $this->participant(['age' => 0]);
        $this->actingAs($this->hrdAdmin());

        $this->put('/admin/participants/' . $p->id, ['status_training' => Participant::TRAINING_COMPLETED])->assertSessionHasNoErrors();
        $this->assertSame(Participant::TRAINING_COMPLETED, $p->refresh()->status_training);

        // Emptied is still refused.
        $this->put('/admin/participants/' . $p->id, ['lname' => ''])->assertSessionHasErrors('lname');
    }

    public function test_adding_a_participant_starts_with_choosing_a_training(): void
    {
        $this->travelTo('2026-03-01');
        $training = $this->training();

        $this->actingAs($this->hrdAdmin())->get(route('choose.participants'))->assertInertia(fn ($page) => $page
            ->component('choose/Training')
            ->where('for', 'participants')
            ->where('trainings.0.id', $training->id));
    }

    // =====================================================================
    // EMAILS TO PARTICIPANTS
    // =====================================================================

    /** Another office, another run and the wrong payment status must never be mailed. */
    public function test_emails_reach_only_eligible_participants_of_this_office_and_training(): void
    {
        Mail::fake();
        $training = $this->training();
        $run = ['training_start_date' => '2026-03-02', 'training_end_date' => '2026-03-04'];

        $paid = $this->participant([...$run, 'status' => Participant::STATUS_PAID, 'email' => 'paid@example.ph']);
        $pending = $this->participant([...$run, 'email' => 'pending@example.ph']);
        $theirs = $this->participant([...$run, 'status' => Participant::STATUS_PAID, 'location' => 'MANILA', 'email' => 'theirs@example.ph']);
        $elsewhere = $this->participant([...$run, 'status' => Participant::STATUS_PAID, 'training' => 'Another', 'email' => 'else@example.ph']);
        $ids = [$paid->id, $pending->id, $theirs->id, $elsewhere->id];

        $this->actingAs($this->fieldOffice('DOH'));
        $url = route('participants.notify', $training);

        $this->post($url, [
            'type' => 'zoom', 'ids' => $ids, 'zoom_link' => 'https://zoom.us/j/1',
            'advisory' => UploadedFile::fake()->createWithContent('advisory.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertSessionHasNoErrors();
        Mail::assertSent(ParticipantNotice::class, 1);
        Mail::assertSent(ParticipantNotice::class, fn ($m) => $m->hasTo('paid@example.ph') && count($m->attachments()) === 1);

        $this->post($url, ['type' => 'advisory', 'ids' => $ids])->assertSessionHasNoErrors();
        Mail::assertSent(ParticipantNotice::class, fn ($m) => $m->type === 'advisory' && $m->hasTo('pending@example.ph'));
        Mail::assertSent(ParticipantNotice::class, 2);

        $this->assertStringContainsString('Zoom Link: 1 sent, 0 failed', DB::table('audit_log')->where('action', 'PARTICIPANT_EMAIL_SENT')->value('detail'));

        $this->post($url, ['type' => 'zoom', 'ids' => $ids, 'zoom_link' => 'javascript:alert(1)'])->assertSessionHasErrors('zoom_link');
        // A real file: fake() reports its type from the name, so it cannot be disguised.
        $disguised = tempnam(sys_get_temp_dir(), 'adv');
        file_put_contents($disguised, '<?php echo 1;');
        $this->post($url, [
            'type' => 'zoom', 'ids' => $ids, 'zoom_link' => 'https://zoom.us/j/1',
            'advisory' => new UploadedFile($disguised, 'advisory.pdf', test: true),
        ])->assertSessionHasErrors('advisory');
        Mail::assertSent(ParticipantNotice::class, 2);
    }

    public function test_every_participant_email_renders_its_details(): void
    {
        $training = $this->training();
        $participant = $this->participant(['fname' => 'ANA <b>']);

        foreach (['acknowledgment', 'zoom', 'advisory'] as $type) {
            $html = (new ParticipantNotice($type, $participant, $training, 'https://zoom.us/j/1?pwd=a&b=2'))->render();

            $this->assertStringContainsString('March 02-04, 2026', $html);
            $this->assertStringNotContainsString('ANA <b>', $html);
            $this->assertStringNotContainsString('**', $html, "$type shows raw Markdown");
            $type === 'zoom'
                ? $this->assertStringContainsString('https://zoom.us/j/1?pwd=a&amp;b=2', $html)
                : $this->assertStringContainsString('0662-1002-18', $html);
        }
    }

    public function test_a_failing_mailbox_is_reported_and_not_hammered(): void
    {
        $training = $this->training();
        $ids = array_map(fn () => $this->participant()->id, range(1, 6));
        Mail::shouldReceive('to->send')->times(3)->andThrow(new \RuntimeException('refused'));

        $result = app(ParticipantNoticeService::class)->send(EmailTemplate::findByKey('acknowledgment'), $training, $ids, $this->fieldOffice('DOH'));

        $this->assertSame(0, $result['sent']);
        $this->assertCount(6, $result['failed']);
    }

    // =====================================================================
    // BULK ACTIONS
    // =====================================================================

    public function test_bulk_training_status_stays_inside_the_training_and_records_what_was_there(): void
    {
        $training = $this->training();
        $run = ['training_start_date' => '2026-03-02', 'training_end_date' => '2026-03-04'];
        $paid = $this->participant([...$run, 'status' => Participant::STATUS_PAID]);
        $pending = $this->participant($run);
        $elsewhere = $this->participant([...$run, 'training' => 'Another', 'status' => Participant::STATUS_PAID]);
        $url = route('participants.training-status', $training);
        $completed = ['status_training' => Participant::TRAINING_COMPLETED];
        $statuses = fn (): array => array_map(fn ($p) => $p->fresh()->status_training, [$paid, $pending, $elsewhere]);

        $this->actingAs($this->fieldOffice('DOH'))->post($url, ['all' => true, ...$completed])->assertForbidden();

        $this->actingAs($this->hrdAdmin());
        $this->post($url, $completed)->assertSessionHasErrors('ids');
        $this->post($url, ['ids' => [$elsewhere->id], ...$completed]);
        $this->assertSame(['Not Completed', 'Not Completed', 'Not Completed'], $statuses());

        // "Everyone in this list" respects the tab staff are looking at.
        $this->post($url, ['all' => true, 'status' => 'Paid', ...$completed])->assertSessionHasNoErrors();
        $this->assertSame(['Completed', 'Not Completed', 'Not Completed'], $statuses());
        $this->assertSame(['Not Completed' => [$paid->id]], json_decode($this->audit('PARTICIPANTS_STATUS_CHANGED')->before_json, true));
    }

    public function test_rescheduling_changes_only_the_chosen_and_never_joins_another_run(): void
    {
        $training = $this->training();
        $this->training(['start_date' => '2026-06-01', 'end_date' => '2026-06-02']);
        $run = ['training_start_date' => '2026-03-02', 'training_end_date' => '2026-03-04'];
        $moved = $this->participant($run);
        $stays = $this->participant($run);
        $url = route('participants.reschedule', $training);
        $this->actingAs($this->hrdAdmin());

        $this->post($url, ['ids' => [$moved->id], 'start_date' => '2026-06-01', 'end_date' => '2026-06-02'])->assertSessionHasErrors('start_date');
        $this->post($url, ['ids' => [$moved->id], 'start_date' => '2026-04-10', 'end_date' => '2026-04-09'])->assertSessionHasErrors('end_date');
        $this->post($url, ['ids' => [$moved->id], 'start_date' => '2026-04-10'])->assertSessionHasNoErrors();

        $this->assertSame(['April 10, 2026', '2026-04-10'], [$moved->fresh()->date_training, $moved->fresh()->training_end_date->toDateString()]);
        $this->assertSame('2026-03-02', $stays->fresh()->training_start_date->toDateString());
        $this->assertSame('2026-03-02', $training->fresh()->start_date->toDateString());
    }

    public function test_the_export_is_scoped_and_safe_to_open_in_excel(): void
    {
        $training = $this->training();
        $this->participant(['lname' => 'MINE', 'mobileno' => '09171234567', 'agency_name' => '=HYPERLINK("http://x")', 'home_address' => '12 Private Street']);
        $this->participant(['lname' => 'THEIRS', 'location' => 'MANILA']);

        $csv = $this->actingAs($this->fieldOffice('DOH'))->get(route('participants.export', $training))->streamedContent();
        $this->assertStringContainsString('MINE', $csv);
        $this->assertStringContainsString("\t09171234567", $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('THEIRS', $csv);
        $this->assertStringNotContainsString('12 Private Street', $csv);

        $csv = $this->actingAs($this->hrdAdmin())->get(route('participants.export', $training))->streamedContent();
        $this->assertStringContainsString('THEIRS', $csv);
        $this->assertStringContainsString('12 Private Street', $csv);
    }

    // =====================================================================
    // PUBLIC PROOF OF PAYMENT
    // =====================================================================

    /** Asks for a code as $email and returns the one emailed, or null when none was. */
    private function codeFor(string $email): ?string
    {
        Mail::fake();
        $this->post(route('my-trainings.code'), ['email' => $email])->assertSessionHasNoErrors();
        $code = null;
        Mail::assertSent(SignInCode::class, function (SignInCode $mail) use (&$code): bool {
            $code = $mail->code;

            return true;
        });

        return $code;
    }

    public function test_a_participant_signs_in_with_an_emailed_code_and_sees_only_their_own(): void
    {
        $this->training();
        $mine = $this->participant(['email' => 'Mine@example.ph']);
        $this->participant(['email' => 'other@example.ph', 'lname' => 'THEIRS']);

        $code = $this->codeFor(' mine@EXAMPLE.ph ');
        $this->get(route('my-trainings.index'))->assertDontSee('SANTOS');
        $this->post(route('my-trainings.sign-in'), ['code' => $code === '123456' ? '654321' : '123456'])->assertSessionHasErrors('code');
        $this->post(route('my-trainings.sign-in'), ['code' => $code])->assertRedirect(route('my-trainings.password'));
        $this->get(route('my-trainings.index'))->assertRedirect(route('my-trainings.password'));
        $this->setPassword('green mango tree 88')->assertRedirect(route('my-trainings.index'));

        $this->get(route('my-trainings.index'))->assertInertia(fn ($page) => $page
            ->component('participant/Trainings')
            ->has('registrations', 1)
            ->where('registrations.0.id', $mine->id)
            ->where('registrations.0.canUpload', true));
        $this->get('/admin/dashboard')->assertRedirect('/login');

        $this->post(route('my-trainings.sign-out'));
        $this->get(route('my-trainings.index'))->assertDontSee('SANTOS');
    }

    public function test_a_new_participant_creates_an_account_and_registers_with_it(): void
    {
        $this->post(route('my-trainings.code'), ['email' => '😀@example.ph'])->assertSessionHasErrors('email');
        $training = $this->training(['deadline' => now()->addWeek(), 'start_date' => now()->addWeeks(2), 'end_date' => now()->addWeeks(2)]);
        $this->get(route('registration.create', $training->id))->assertRedirect(route('my-trainings.index'));
        $this->post(route('my-trainings.sign-in'), ['code' => $this->codeFor('new@example.ph')])->assertRedirect(route('my-trainings.password'));
        $this->setPassword('green mango tree 88')->assertRedirect(route('my-trainings.profile'));

        // Nothing else opens until the details are in.
        $this->get(route('my-trainings.index'))->assertRedirect(route('my-trainings.profile'));
        $this->get(route('my-trainings.profile'))->assertInertia(fn ($page) => $page->where('newAccount', true)->where('nameEditable', true));

        $details = [
            'fname' => 'Niña', 'mname' => 'd', 'lname' => 'Peña', 'gender' => 'Female', 'pwd' => 'No', 'birthdate' => '1990-05-20',
            'civilstatus' => 'Single', 'mobileno' => '09181234567', 'salary_grade' => '11', 'positiontitle' => 'Clerk',
            'position_level' => 'First Level', 'employment_status' => 'Permanent', 'agency_name' => 'DOH',
            'sector' => 'NGA', 'location' => 'DOH', 'civil_servant' => 'CS',
        ];
        $save = fn (array $with = []) => $this->post(route('my-trainings.profile.update'), $with + $details);
        $save()->assertSessionHasErrors('radioPersonal');
        $save(['radioPersonal' => 'Yes', 'fname' => ''])->assertSessionHasErrors('fname');
        $this->assertNull($this->audit('PARTICIPANT_ACCOUNT_CREATED'));
        $save(['radioPersonal' => 'Yes'])->assertRedirect(route('registration.create', $training->id));
        $this->assertNotNull($this->audit('PARTICIPANT_ACCOUNT_CREATED'));

        $this->get(route('my-trainings.index'))->assertInertia(fn ($page) => $page->has('registrations', 0));
        $save(['fname' => 'NINA'])->assertSessionHasNoErrors(); // Still theirs to correct, and no second consent.

        $this->get(route('registration.create', $training->id))->assertInertia(fn ($page) => $page
            ->where('account.values.fname', 'NINA')->where('account.values.lname', 'PEÑA'));

        // Once registered, the name is HRD's to correct and their correction wins.
        $this->participant(['email' => 'new@example.ph', 'fname' => 'NIÑA', 'lname' => 'PEÑA']);
        $save(['fname' => 'HACKED'])->assertSessionHasNoErrors();
        $this->get(route('my-trainings.profile'))->assertInertia(fn ($page) => $page->where('nameEditable', false)->where('values.fname', 'NIÑA'));
    }

    public function test_codes_for_unknown_addresses_are_capped_without_blocking_registered_ones(): void
    {
        $this->participant(['email' => 'mine@example.ph']);
        RateLimiter::increment('participant-code-new', 86400, 200);

        Mail::fake();
        $this->post(route('my-trainings.code'), ['email' => 'nobody@example.ph'])->assertSessionHasNoErrors();
        // Someone making an account is told, instead of waiting for an email that never comes.
        $this->post(route('my-trainings.code'), ['email' => 'nobody@example.ph', 'mode' => 'register'])->assertSessionHasErrors('email');
        Mail::assertNothingSent();
        $this->assertNotNull($this->codeFor('mine@example.ph'));

        config(['otrs.new_codes_per_day' => 201]);
        $this->assertNotNull($this->codeFor('nobody@example.ph'));
    }

    public function test_a_code_expires_and_guesses_run_out_even_with_new_sessions(): void
    {
        $this->participant(['email' => 'mine@example.ph']);

        $code = $this->codeFor('mine@example.ph');
        $this->travel(11)->minutes();
        $this->post(route('my-trainings.sign-in'), ['code' => $code])->assertSessionHasErrors('code');

        $code = $this->codeFor('mine@example.ph');
        $this->withoutMiddleware(ThrottleRequests::class);
        foreach (range(1, 9) as $i) {
            $this->post(route('my-trainings.sign-in'), ['code' => $code === '123456' ? '654321' : '123456']);
        }
        $this->flushSession();
        $code = $this->codeFor('mine@example.ph');
        $this->post(route('my-trainings.sign-in'), ['code' => $code])
            ->assertSessionHasErrors(['code' => 'Too many attempts. Please try again after an hour.']);
    }

    public function test_proof_of_payment_goes_only_to_ones_own_registration_and_keeps_the_last_file(): void
    {
        $root = storage_path('framework/testing/secure_proof_' . getmypid());
        config(['otrs.secure_storage.root' => $root]);
        $this->assertStringStartsWith($root, SecureStorage::outputsBaseDir());

        try {
            $training = $this->training();
            $mine = $this->participant(['email' => 'mine@example.ph']);
            $paid = $this->participant(['email' => 'mine@example.ph', 'status' => Participant::STATUS_PAID]);
            $other = $this->participant(['email' => 'other@example.ph']);
            $send = fn (Participant $p, array $with = []) => $this->post(route('my-trainings.proof', $p->id), [
                'consent'    => true,
                'proof_file' => UploadedFile::fake()->createWithContent('receipt.pdf', "%PDF-1.4\n%%EOF"),
                ...$with,
            ]);

            $send($mine)->assertRedirect(route('my-trainings.index'));
            $this->assertSame('', $mine->fresh()->proof_file, 'not signed in');

            $this->withSession(['participant_email' => 'mine@example.ph']);
            $send($other)->assertNotFound();
            $send($paid)->assertSessionHasErrors('proof_file');
            $send($mine, ['consent' => false])->assertSessionHasErrors('consent');

            $send($mine)->assertSessionHasNoErrors();
            $old = $mine->fresh()->proof_file;
            $send($mine)->assertSessionHasNoErrors();
            $this->assertNotSame($old, $mine->fresh()->proof_file);
            $this->assertNotNull(SecureStorage::resolveOutputPath($old), 'the replaced file is kept');
            $this->assertSame(2, DB::table('audit_log')->where('action', 'PROOF_OF_PAYMENT_UPLOADED')->count());

            $script = tempnam(sys_get_temp_dir(), 'pop');
            file_put_contents($script, '<?php echo 1;');
            $send($mine, ['proof_file' => new UploadedFile($script, 'receipt.pdf', test: true)])->assertSessionHasErrors('proof_file');

            $training->forceFill(['status_trng' => Training::CYCLE_COMPLETED])->save();
            $send($mine)->assertSessionHasErrors('proof_file');
            $this->assertSame('', $other->fresh()->proof_file);
        } finally {
            File::deleteDirectory($root);
        }
    }

    private function signedIn(string $email): void
    {
        ParticipantProfile::setPassword($email, 'green mango tree 88');
        $this->withSession(['participant_email' => $email, 'participant_key' => ParticipantProfile::sessionKey($email)]);
    }

    private function setPassword(string $password, ?string $current = null): TestResponse
    {
        return $this->post(route('my-trainings.password.update'), [
            'current_password' => $current, 'password' => $password, 'password_confirmation' => $password,
        ]);
    }

    public function test_logging_in_with_a_password(): void
    {
        $this->participant(['email' => 'mine@example.ph']);
        $logIn = fn (string $password, string $email = ' MINE@example.ph') => $this->post(route('my-trainings.log-in'), compact('email', 'password'));

        // Registered before accounts existed: no password yet, and nothing says so.
        $logIn('')->assertSessionHasErrors('password');
        $logIn('green mango tree 88')->assertSessionHasErrors('email');
        ParticipantProfile::setPassword('mine@example.ph', 'green mango tree 88');
        $this->assertStringStartsWith('$2y$', ParticipantProfile::passwordHash('mine@example.ph'));

        $logIn('wrong mango tree 88')->assertSessionHasErrors('email')->assertSessionMissing('participant_email');
        $logIn('green mango tree 88')->assertRedirect(route('my-trainings.index'));
        $this->get(route('my-trainings.index'))->assertInertia(fn ($page) => $page->component('participant/Trainings'));

        // Changing it needs the current one, and ends the other sessions.
        $this->setPassword('short')->assertSessionHasErrors(['current_password', 'password']);
        $this->setPassword('purple river stone 5', 'wrong')->assertSessionHasErrors('current_password');
        $other = session()->all();
        $this->setPassword('purple river stone 5', 'green mango tree 88')->assertSessionHasNoErrors();
        $this->get(route('my-trainings.index'))->assertInertia(fn ($page) => $page->component('participant/Trainings'));
        $this->withSession(['participant_key' => $other['participant_key']]);
        $this->get(route('my-trainings.login'))->assertInertia(fn ($page) => $page->component('auth/ParticipantLogin')->where('mode', 'login'));

        for ($i = 0; $i < 10; $i++) {
            $logIn('wrong mango tree 88');
        }
        $logIn('purple river stone 5')->assertSessionHasErrors(['email' => 'Too many attempts. Please try again after an hour.']);
    }

    public function test_creating_an_account_that_exists_asks_for_a_password_instead(): void
    {
        $this->participant(['email' => 'mine@example.ph']);
        $create = fn () => $this->post(route('my-trainings.code'), ['email' => 'MINE@example.ph', 'mode' => 'register']);

        Mail::fake();
        $create()->assertSessionHasErrors('has_registration')->assertSessionMissing('participant_code');
        Mail::assertNothingSent();

        // The button on that notice asks for the code the usual way.
        $this->post(route('my-trainings.sign-in'), ['code' => $this->codeFor('mine@example.ph')]);
        foreach (['abc1234', 'onlyletters', '1234567890', 'password123', 'cscncr1234', 'mine2026'] as $weak) {
            $this->setPassword($weak)->assertSessionHasErrors('password');
        }
        $this->setPassword('mango882')->assertSessionHasNoErrors();

        $this->post(route('my-trainings.sign-out'));
        $create()->assertSessionHasErrors('has_password');
    }

    public function test_an_emailed_code_resets_a_forgotten_password_once(): void
    {
        $this->participant(['email' => 'mine@example.ph']);
        ParticipantProfile::setPassword('mine@example.ph', 'green mango tree 88');

        $this->post(route('my-trainings.sign-in'), ['code' => $this->codeFor('mine@example.ph')]);
        $this->setPassword('mine mango tree 88')->assertSessionHasErrors('password'); // Contains the address's name.
        $this->setPassword('purple river stone 5')->assertRedirect(route('my-trainings.index'));
        $this->assertNotNull($this->audit('PARTICIPANT_PASSWORD_SET'));
        $this->setPassword('another river stone 5')->assertSessionHasErrors('current_password');
    }

    public function test_the_profile_updates_unfinished_trainings_only_and_fills_the_registration_form(): void
    {
        $dates = fn (int $days) => ['training_start_date' => now()->addDays($days)->toDateString(), 'training_end_date' => now()->addDays($days)->toDateString()];
        $past = $this->participant(['mobileno' => '09170000000', ...$dates(-30)]);
        $colleague = $this->participant(['fname' => 'BEN', 'mobileno' => '09170000000', ...$dates(30)]);
        $next = $this->participant(['mobileno' => '09170000000', ...$dates(30)]);
        $profile = [
            'gender' => 'Male', 'pwd' => 'No', 'birthdate' => now('Asia/Manila')->subYears(41)->toDateString(), 'civilstatus' => 'Married', 'mobileno' => '09189999999',
            'salary_grade' => '11', 'positiontitle' => 'Analyst', 'position_level' => 'First Level',
            'employment_status' => 'Permanent', 'agency_name' => 'DOH', 'agency_unit' => '', 'sector' => 'NGA',
            'location' => 'MANILA', 'civil_servant' => 'CS', 'food_restrictions' => '', 'agency_address' => '',
            'home_address' => '', 'fname' => 'HACKED', 'status' => 'Paid',
        ];

        $this->post(route('my-trainings.profile.update'), $profile)->assertRedirect(route('my-trainings.index'));
        $this->get(route('my-trainings.login'))->assertInertia(fn ($page) => $page->component('auth/ParticipantLogin')->where('auth.participant', null));
        $this->signedIn('juan@example.ph');
        $this->get(route('my-trainings.index'))->assertInertia(fn ($page) => $page->where('auth.participant.name', 'JUAN SANTOS'));
        $this->get(route('my-trainings.profile'))->assertInertia(fn ($page) => $page->where('newAccount', false)->where('nameEditable', false)->where('values.fname', 'JUAN'));
        $this->post(route('my-trainings.profile.update'), ['birthdate' => now()->subYears(5)->toDateString()] + $profile)->assertSessionHasErrors('birthdate');
        $this->post(route('my-trainings.profile.update'), $profile)->assertSessionHasNoErrors();

        $next->refresh();
        $this->assertSame(['09189999999', 'JUAN', 'Pending', 'DOH'], [$next->mobileno, $next->fname, $next->status, $next->location]);
        $this->assertSame(41, $next->age);
        $this->assertNotSame(41, $past->refresh()->age);
        $this->assertSame('09170000000', $past->mobileno);
        $this->assertSame('09170000000', $colleague->refresh()->mobileno);
        $this->assertNotNull($this->audit('PARTICIPANT_UPDATED'));

        $this->get(route('registration.create', $this->training(['deadline' => now()->addWeek(), 'start_date' => now()->addWeeks(2), 'end_date' => now()->addWeeks(2)])->id))->assertInertia(fn ($page) => $page
            ->where('account.email', 'juan@example.ph')
            ->where('account.values.birthdate', now('Asia/Manila')->subYears(41)->toDateString())
            ->where('account.values.mobileno', '09189999999')
            ->where('account.values.location', 'MANILA'));
    }

    public function test_the_qr_code_marks_todays_attendance_once_and_cannot_be_forged(): void
    {
        $this->travelTo(now('Asia/Manila')->setDate(2026, 3, 3)->setTime(8, 5));
        $training = $this->training(['mode' => 'Face to Face']);
        $p = $this->participant(['training_start_date' => '2026-03-02', 'training_end_date' => '2026-03-04']);
        $url = app(AttendanceService::class)->url($p);

        $this->get($url)->assertRedirect('/login');

        $this->actingAs($this->fieldOffice('MANILA'))->post($url, ['present' => true])->assertForbidden();
        $this->actingAs($this->fieldOffice('DOH'));
        $this->get(route('attendance.show', [$p->id, str_repeat('a', 20)]))->assertNotFound();
        $this->get($url)->assertInertia(fn ($page) => $page->has('entries.0.days', 3)->where('entries.0.days.1.today', true)->where('entries.0.days.1.time', null));

        $this->post($url, ['present' => true])->assertSessionHasNoErrors();
        $this->travel(20)->minutes();
        $this->post($url, ['present' => true])->assertSessionHasNoErrors();
        $this->assertSame(['', 'Present 08:05 AM', ''], [$p->refresh()->day1_status, $p->day2_status, $p->day3_status]);
        $this->assertSame(1, DB::table('audit_log')->where('action', 'ATTENDANCE_RECORDED')->count());

        $this->post($url, ['present' => false]);
        $this->assertSame('', $p->refresh()->day2_status);

        // Signed in afresh: the staff session itself would have expired.
        $this->travel(5)->days();
        $this->flushSession();
        $this->actingAs($this->fieldOffice('DOH'));
        $this->post($url, ['present' => true])->assertSessionHasErrors('present');

        $training->forceFill(['mode' => 'Online'])->save();
        $this->get($url)->assertNotFound();
    }

    public function test_the_permanent_qr_code_finds_todays_training_and_respects_the_office(): void
    {
        $this->travelTo(now('Asia/Manila')->setDate(2026, 3, 3)->setTime(8, 5));
        $this->training(['mode' => 'Face to Face']);
        $this->training(['name' => 'Online Course']);
        $this->training(['name' => 'Next Month', 'mode' => 'Face to Face', 'start_date' => '2026-04-01', 'end_date' => '2026-04-02']);
        $dates = ['training_start_date' => '2026-03-02', 'training_end_date' => '2026-03-04'];
        $p = $this->participant($dates);
        $this->participant(['training' => 'Online Course'] + $dates);
        $this->participant(['training' => 'Next Month', 'training_start_date' => '2026-04-01', 'training_end_date' => '2026-04-02']);
        $this->participant(['email' => 'other@example.ph'] + $dates);

        $qr = route('my-trainings.qr');
        $this->get($qr)->assertRedirect(route('my-trainings.index'));
        $this->signedIn('juan@example.ph');
        $this->assertStringContainsString('no-store', $this->get($qr)->assertOk()->assertHeader('Content-Type', 'image/svg+xml')->headers->get('Cache-Control'));
        $this->assertStringContainsString('<image ', (string) $this->get($qr)->getContent());

        $profile = ParticipantProfile::query()->where('email', 'juan@example.ph')->sole();
        $url = app(AttendanceService::class)->accountUrl($profile);
        $this->get($url)->assertRedirect('/login');

        $this->actingAs($this->fieldOffice('MANILA'))->get($url)
            ->assertInertia(fn ($page) => $page->has('entries', 0)->where('person', null));
        $this->actingAs($this->fieldOffice('DOH'));
        // A per-training code must not open an account, nor the other way round.
        $this->get(route('attendance.scan', [$profile->id, app(AttendanceService::class)->code($p)]))->assertNotFound();
        $this->get($url)->assertInertia(fn ($page) => $page->has('entries', 1)->where('entries.0.id', $p->id)->where('entries.0.days.1.today', true)
            ->where('entries.0.code', function (string $code) use ($p): bool {
                $this->post(route('attendance.store', [$p->id, $code]), ['present' => true])->assertSessionHasNoErrors();

                return true;
            }));
        $this->assertSame('Present 08:05 AM', $p->refresh()->day2_status);

        $this->travelTo(now('Asia/Manila')->setDate(2026, 3, 10));
        $this->flushSession();
        $this->actingAs($this->fieldOffice('DOH'));
        $this->get($url)->assertInertia(fn ($page) => $page->has('entries', 0)->where('person', 'SANTOS, JUAN D'));
    }

    public function test_the_register_page_keeps_its_place_and_is_skipped_when_logged_in(): void
    {
        Mail::fake();
        $this->get(route('my-trainings.register'))->assertInertia(fn ($page) => $page->component('auth/ParticipantLogin')->where('mode', 'register'));
        $this->post(route('my-trainings.code'), ['email' => 'new@example.ph', 'mode' => 'register'])->assertRedirect(route('my-trainings.register'));
        $this->get(route('my-trainings.register'))->assertInertia(fn ($page) => $page->where('sentTo', 'new@example.ph'));

        $this->signedIn('new@example.ph');
        $this->get(route('my-trainings.register'))->assertRedirect(route('my-trainings.index'));
    }

    public function test_every_dashboard_page_needs_a_login_and_shows_only_ones_own(): void
    {
        $mine = $this->participant();
        $this->participant(['email' => 'other@example.ph']);
        $pages = MyTrainingsController::SECTIONS;

        foreach (array_keys($pages) as $section) {
            $this->get(route('my-trainings.section', $section))->assertRedirect(route('my-trainings.index'));
        }
        $this->get(route('my-trainings.offered'))->assertRedirect(route('trainings.index'));

        $this->signedIn('juan@example.ph');
        foreach ($pages as $section => $component) {
            $this->get(route('my-trainings.section', $section))->assertInertia(fn ($page) => $page
                ->component($component));
        }
        foreach (['my-trainings.index', 'my-trainings.section'] as $name) {
            $this->get(route($name, 'certificates'))->assertInertia(fn ($page) => $page
                ->has('registrations', 1)->where('registrations.0.id', $mine->id));
        }
        $this->get(route('my-trainings.offered'))->assertInertia(fn ($page) => $page->component('participant/Offered'));
        $this->get('/admin/dashboard')->assertRedirect('/login');
    }

    public function test_a_participant_opens_only_their_own_files(): void
    {
        $root = storage_path('framework/testing/secure_own_' . getmypid());
        config(['otrs.secure_storage.root' => $root]);
        $stored = 'admin/hrd/certificates/x/a.pdf';

        try {
            File::put(SecureStorage::writeTargetForCertificate('admin/hrd/certificates/x/') . '/a.pdf', '%PDF-1.4');
            $mine = $this->participant(['cert_file' => $stored]);
            $other = $this->participant(['email' => 'other@example.ph', 'cert_file' => $stored]);

            $this->get(route('my-trainings.file', [$mine->id, 'certificate']))->assertRedirect(route('my-trainings.index'));
            $this->signedIn('juan@example.ph');
            $this->get(route('my-trainings.file', [$other->id, 'certificate']))->assertNotFound();
            $this->get(route('my-trainings.file', [$mine->id, 'proof']))->assertNotFound();
            $response = $this->get(route('my-trainings.file', [$mine->id, 'certificate']))->assertOk();
            $this->assertStringNotContainsString('public', $response->headers->get('Cache-Control'));
        } finally {
            File::deleteDirectory($root);
        }
    }
}
