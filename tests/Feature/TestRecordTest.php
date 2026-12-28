<?php

namespace Tests\Feature;

use App\Models\Evaluation;
use App\Models\IssuedCertificate;
use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Models\SlotRequest;
use App\Models\Speaker;
use App\Models\Training;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\PreparesCertificates;
use Tests\TestCase;

/** The temporary page that clears test records before the public opening. */
class TestRecordTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use PreparesCertificates;
    use RefreshDatabase;

    private const NEW = '2026-12-27 10:00:00';

    private const OLD = '2026-12-02 10:00:00';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-28 10:00:00');
        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createAuditLogTable();
        $this->actingAs($this->hrdAdmin());
    }

    /** @param  list<string>  $records */
    private function remove(array $records)
    {
        return $this->from(route('test-records.index'))->delete(route('test-records.destroy'), ['records' => $records]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function certificate(Participant $participant, array $overrides = []): IssuedCertificate
    {
        return IssuedCertificate::forceCreate([
            'type'           => 'completion',
            'participant_id' => $participant->id,
            'recipient_name' => 'Juan Santos',
            'token'          => bin2hex(random_bytes(32)),
            'training_name'  => $participant->training,
            'date_text'      => 'March 2-4, 2026',
            'mode'           => 'Online',
            'venue'          => 'Zoom',
            'file_path'      => 'certificates/new.pdf',
            'issued_by'      => 'hrd',
            'issued_at'      => now(),
            ...$overrides,
        ]);
    }

    private function evaluation(Participant $participant, Training $training, Speaker $speaker): Evaluation
    {
        $evaluation = Evaluation::create(['participant_id' => $participant->id, 'training_id' => $training->id, 'day' => 1]);
        DB::table('speaker_ratings')->insert([
            'evaluation_id' => $evaluation->id, 'speaker_id' => $speaker->id,
            'knowledge'     => 5, 'interaction' => 5, 'engagement' => 5, 'pace' => 5,
        ]);

        return $evaluation;
    }

    private function speaker(): Speaker
    {
        return Speaker::forceCreate(['name' => 'Test Speaker', 'active' => true, 'created_by' => 'hrd']);
    }

    private function createdHere(Training $training): Training
    {
        DB::table('audit_log')->insert(['action' => 'TRAINING_CREATED', 'entity_type' => 'training', 'entity_id' => (string) $training->id, 'created_at' => self::NEW]);

        return $training;
    }

    public function test_only_records_added_since_the_move_are_listed(): void
    {
        $this->training();
        $this->participant(['timereg' => self::OLD]);
        $new = $this->participant(['timereg' => self::NEW]);

        $this->get(route('test-records.index'))->assertOk()->assertInertia(fn ($page) => $page
            ->component('test-records/Index')
            ->where('sections.0.kind', 'registration')
            ->has('sections.0.items', 1)
            ->where('sections.0.items.0.key', 'registration:' . $new->id)
            ->where('sections.0.items.0.added', 'Dec 27, 2026, 10:00 AM')
            ->has('sections.1.items', 0));
    }

    public function test_an_older_record_is_refused_even_when_asked_for_by_id(): void
    {
        $old = $this->participant(['timereg' => self::OLD]);
        $training = $this->training();

        $this->remove(['registration:' . $old->id, 'training:' . $training->id])->assertSessionHasErrors('refused_0');

        $this->assertModelExists($old);
        $this->assertModelExists($training);
    }

    public function test_a_registration_goes_with_everything_kept_about_it(): void
    {
        $training = $this->training(['slots' => 5]);
        $gone = $this->participant(['timereg' => self::NEW]);
        $stays = $this->participant(['timereg' => self::NEW, 'email' => 'other@example.ph']);

        foreach ([$gone, $stays] as $person) {
            $this->certificate($person);
            $this->evaluation($person, $training, Speaker::query()->first() ?? $this->speaker());
            DB::table('email_logs')->insert(['participant_id' => $person->id, 'recipient_email' => $person->email, 'subject' => 'Hi', 'sent' => true, 'created_at' => now()]);
            DB::table('withdrawal_requests')->insert(['participant_id' => $person->id, 'reason' => 'Test', 'status' => 'pending', 'slot_returned' => false, 'created_at' => now(), 'updated_at' => now()]);
            $refund = DB::table('refund_requests')->insertGetId(['participant_id' => $person->id, 'amount' => 1, 'reason' => 'Test', 'account_name' => 'A', 'bank_name' => 'B', 'account_number' => 'x', 'status' => 'pending']);
            DB::table('refund_steps')->insert(['refund_request_id' => $refund, 'status' => 'pending', 'created_at' => now()]);
        }

        $this->remove(['registration:' . $gone->id])->assertSessionHasNoErrors();

        $this->assertModelMissing($gone);
        $this->assertModelExists($stays);
        $this->assertSame(6, $training->refresh()->slots);

        foreach (['issued_certificates', 'evaluations', 'email_logs', 'withdrawal_requests', 'refund_requests'] as $table) {
            $this->assertSame([$stays->id], DB::table($table)->pluck('participant_id')->all(), $table);
        }

        $this->assertDatabaseCount('refund_steps', 1);
        $this->assertDatabaseCount('speaker_ratings', 1);
        $this->assertDatabaseHas('audit_log', ['action' => 'PARTICIPANT_DELETED', 'entity_id' => (string) $gone->id]);
        $this->assertDatabaseHas('audit_log', ['action' => 'TEST_RECORD_DELETED', 'entity_type' => 'participant', 'entity_id' => (string) $gone->id]);
    }

    public function test_a_slot_already_given_back_is_not_given_back_twice(): void
    {
        $training = $this->training(['slots' => 5]);
        $person = $this->participant(['timereg' => self::NEW]);
        DB::table('withdrawal_requests')->insert(['participant_id' => $person->id, 'reason' => 'Test', 'status' => 'approved', 'slot_returned' => true, 'created_at' => now(), 'updated_at' => now()]);

        $this->remove(['registration:' . $person->id])->assertSessionHasNoErrors();

        $this->assertSame(5, $training->refresh()->slots);
        $this->assertDatabaseCount('withdrawal_requests', 0);
    }

    public function test_a_certificate_on_an_older_registration_goes_and_the_registration_stays_as_it_was(): void
    {
        $old = $this->participant(['timereg' => self::OLD, 'cert_file' => 'certificates/new.pdf']);
        $certificate = $this->certificate($old, ['earlier_file' => 'certificates/original.pdf']);

        $this->remove(['certificate:' . $certificate->id])->assertSessionHasNoErrors();

        $this->assertModelMissing($certificate);
        $this->assertSame('certificates/original.pdf', $old->refresh()->cert_file);
    }

    public function test_a_whole_test_run_goes_in_one_request_whatever_the_order(): void
    {
        $training = $this->createdHere($this->training());
        $person = $this->participant(['timereg' => self::NEW]);
        $speaker = $this->speaker();
        DB::table('training_speakers')->insert(['training_id' => $training->id, 'speaker_id' => $speaker->id, 'days' => '[1]']);
        $evaluation = $this->evaluation($person, $training, $speaker);
        $certificate = $this->certificate($person);

        $this->remove([
            'speaker:' . $speaker->id, 'training:' . $training->id, 'registration:' . $person->id,
            'evaluation:' . $evaluation->id, 'certificate:' . $certificate->id,
        ])->assertSessionHasNoErrors();

        foreach (['trainings', 'participants', 'speakers', 'training_speakers', 'evaluations', 'speaker_ratings', 'issued_certificates'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_a_refused_record_does_not_stop_the_others(): void
    {
        $published = $this->createdHere($this->training(['status' => 'Active']));
        $speaker = $this->speaker();

        $this->remove(['training:' . $published->id, 'speaker:' . $speaker->id])->assertSessionHasErrors('refused_0');

        $this->assertModelExists($published);
        $this->assertModelMissing($speaker);
    }

    public function test_an_account_goes_and_its_registrations_and_held_slot_are_settled(): void
    {
        $training = $this->training(['slots' => 5]);
        $registration = $this->participant(['timereg' => self::OLD]);
        ParticipantProfile::setPassword('juan@example.ph', 'a-long-test-password');
        $profile = ParticipantProfile::query()->firstOrFail();
        SlotRequest::create(['training_id' => $training->id, 'email' => 'juan@example.ph', 'name' => 'Juan', 'status' => SlotRequest::OFFERED, 'expires_at' => now()->addDay()]);

        $this->remove(['account:' . $profile->id])->assertSessionHasNoErrors();

        $this->assertModelMissing($profile);
        $this->assertModelExists($registration);
        $this->assertDatabaseCount('slot_requests', 0);
        $this->assertSame(6, $training->refresh()->slots);
        $this->assertStringNotContainsString((string) $profile->password, (string) DB::table('audit_log')->where('entity_type', 'participant_profile')->value('before_json'));
    }

    public function test_a_field_office_cannot_delete_and_an_unknown_kind_is_refused(): void
    {
        $person = $this->participant(['timereg' => self::NEW]);

        $this->remove(['staff:1'])->assertSessionHasErrors('records.0');
        $this->remove([])->assertSessionHasErrors('records');
        $this->actingAs($this->fieldOffice('DOH'));
        $this->remove(['registration:' . $person->id])->assertForbidden();

        $this->assertModelExists($person);
    }
}
