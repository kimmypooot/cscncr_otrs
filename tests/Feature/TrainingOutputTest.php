<?php

namespace Tests\Feature;

use App\Mail\OutputReturned;
use App\Models\EmailLog;
use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Models\Training;
use App\Models\TrainingOutput;
use App\Services\SecureStorage;
use App\Services\TrainingOutputService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;
use ZipArchive;

class TrainingOutputTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use RefreshDatabase;

    private string $root;

    private Training $training;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createCollectingOfficerTable();
        $this->createAuditLogTable();
        $this->createSystemSettingsTable();

        $this->root = storage_path('framework/testing/outputs_' . getmypid());
        config(['otrs.secure_storage.root' => $this->root]);
        Mail::fake();

        // The second of three days.
        $this->travelTo('2030-03-03 10:00:00');
        $this->training = $this->trainingOn('2030-03-02', '2030-03-04');
        $this->collect($this->training);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    private function trainingOn(string $start, string $end, array $overrides = []): Training
    {
        return Training::forceCreate([
            'name' => 'Supervisory Course', 'start_date' => $start, 'end_date' => $end, 'deadline' => '2030-02-20',
            'location' => 'CSC NCR', 'fee' => '3,200', 'mode' => 'Face to Face', 'level' => 'Technical', 'slots' => 5,
            'status_trng' => Training::CYCLE_ONGOING_REGISTRATION, 'status' => 'Active', ...$overrides,
        ]);
    }

    private function collect(Training $training): void
    {
        DB::table('output_trainings')->insert(['training_id' => $training->id, 'created_by' => 'x', 'created_at' => now()]);
    }

    private function participant(array $overrides = []): Participant
    {
        $blank = array_fill_keys(array_diff(Schema::getColumnListing('participants'), ['id']), '');

        return Participant::forceCreate([...$blank,
            'fname' => 'JUAN', 'lname' => 'SANTOS', 'email' => 'juan@example.ph', 'age' => 34,
            'training' => 'Supervisory Course', 'date_training' => 'March 02-04, 2030',
            'training_start_date' => '2030-03-02', 'training_end_date' => '2030-03-04',
            'location' => 'DOH', 'status' => Participant::STATUS_PAID, 'day1_status' => 'Present 08:05 AM', ...$overrides,
        ]);
    }

    private function upload(Participant $participant, int $day = 1, ?UploadedFile $file = null): TestResponse
    {
        ParticipantProfile::setPassword('juan@example.ph', 'green mango tree 88');

        return $this->withSession(['participant_email' => 'juan@example.ph', 'participant_key' => ParticipantProfile::sessionKey('juan@example.ph')])
            ->post(route('my-trainings.output', [$participant->id, $day]), ['file' => $file ?? $this->pdf()]);
    }

    private function pdf(string $name = 'My journal.pdf'): UploadedFile
    {
        return $this->real($name, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF");
    }

    /** A fake file would report the type its name suggests, not its content. */
    private function real(string $name, string $content): UploadedFile
    {
        File::ensureDirectoryExists($this->root . '/sent');
        $path = $this->root . '/sent/' . uniqid();
        File::put($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function office(string $name, string $kind): UploadedFile
    {
        File::ensureDirectoryExists($this->root);
        $path = $this->root . '/' . uniqid() . '.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('[Content_Types].xml', '<Types><Override ContentType="' . $kind . '"/></Types>');
        $zip->close();

        return new UploadedFile($path, $name, null, null, true);
    }

    /** @return array<string,mixed> */
    private function day(Participant $participant, int $day = 1): array
    {
        return app(TrainingOutputService::class)->days($participant->fresh(), $this->training)[$day - 1];
    }

    private function decide(Participant $participant, bool $approve, ?string $remark = null, ?string $file = null, int $day = 1): TestResponse
    {
        return $this->post(route('outputs.decide', [$participant->id, $day]), [
            'approve' => $approve, 'remark' => $remark, 'file' => $file ?? $this->day($participant, $day)['file'],
        ]);
    }

    public function test_a_participant_uploads_and_replaces_until_it_is_approved(): void
    {
        $p = $this->participant();

        $this->upload($p)->assertSessionHasNoErrors()->assertRedirect(route('my-trainings.index'));
        $first = $p->fresh()->day1_file;
        $this->assertNotNull(SecureStorage::resolveOutputPath($first));
        $this->assertSame(['review', 'My journal.pdf'], [$this->day($p)['state'], $this->day($p)['name']]);
        // Attendance lives in the column next to it.
        $this->assertSame('Present 08:05 AM', $p->fresh()->day1_status);

        $this->upload($p)->assertSessionHasNoErrors();
        $this->assertNotSame($first, $p->fresh()->day1_file);
        $this->assertNotNull(SecureStorage::resolveOutputPath($first), 'A replaced file is kept.');
        $this->assertSame(2, TrainingOutput::query()->count());
        $this->assertSame(2, DB::table('audit_log')->where('action', 'OUTPUT_UPLOADED')->count());

        $this->get(route('my-trainings.file', [$p->id, 'day1']))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($this->hrdAdmin());
        $this->decide($p, true)->assertSessionHasNoErrors();
        $approved = $p->fresh()->day1_file;
        $this->upload($p)->assertSessionHasErrors('file');
        $this->assertSame($approved, $p->fresh()->day1_file);
        $this->assertCount(2, File::allFiles($this->root . '/hrd_outputs'), 'A refused upload leaves nothing behind.');
    }

    public function test_who_may_upload_and_when(): void
    {
        $p = $this->participant();

        $this->upload($p, 2)->assertSessionHasNoErrors();
        $this->upload($p, 3)->assertSessionHasErrors(['file' => 'You can upload this from March 4.']);
        $this->upload($p, 4)->assertSessionHasErrors('file');

        foreach ([Participant::STATUS_PENDING, Participant::STATUS_CANCELLED, Participant::STATUS_NOT_QUALIFIED] as $status) {
            $this->upload($this->participant(['status' => $status]))->assertSessionHasErrors('file');
        }

        $this->upload($this->participant(['status' => Participant::STATUS_PROMISSORY_NOTE]))->assertSessionHasNoErrors();
        $this->upload($this->participant(['email' => 'other@example.ph']))->assertNotFound();

        // Nobody pays for a free training, so Pending is as far as they get.
        $this->training->forceFill(['fee' => '0'])->save();
        $this->upload($this->participant(['status' => Participant::STATUS_PENDING]))->assertSessionHasNoErrors();
        $this->upload($this->participant(['status' => Participant::STATUS_CANCELLED]))->assertSessionHasErrors('file');

        DB::table('output_trainings')->delete();
        $this->upload($p, 1)->assertSessionHasErrors('file');
    }

    public function test_only_the_listed_kinds_of_file_are_accepted(): void
    {
        $p = $this->participant();
        $word = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml';

        foreach ([
            $this->real('a.pdf', '<?php echo 1;'),
            $this->real('a.docx', 'not a zip'),
            $this->real('a.html', '<script></script>'),
            $this->pdf('a.php'),
            $this->pdf('a.docx'),
            $this->office('a.docx', 'application/vnd.ms-word.document.macroEnabled.main+xml'),
            $this->office('a.docm', $word),
            $this->office('a.xlsx', $word),
            UploadedFile::fake()->create('a.pdf', 10241, 'application/pdf'),
        ] as $i => $bad) {
            $this->upload($p, 1, $bad)->assertSessionHasErrors('file', null, 'default');
            $this->assertSame('', $p->fresh()->day1_file, "File {$i} was accepted.");
        }

        $this->upload($p, 1, $this->office('a.DOCX', $word))->assertSessionHasNoErrors();
        $this->upload($p, 1, $this->office('a.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml'))->assertSessionHasNoErrors();
        $this->upload($p, 1, $this->office('a.pptx', 'application/vnd.openxmlformats-officedocument.presentationml.presentation.main+xml'))->assertSessionHasNoErrors();
    }

    public function test_returning_needs_a_remark_and_emails_it_once(): void
    {
        $p = $this->participant();
        $this->upload($p);
        $this->actingAs($this->fieldOffice('DOH'));

        $this->decide($p, false)->assertSessionHasErrors('remark');
        $this->decide($p, false, 'Page 2 is missing.')->assertSessionHasNoErrors();
        $this->decide($p, false, 'Page 2 is missing.')->assertSessionHasNoErrors();

        Mail::assertSent(OutputReturned::class, 1);
        $this->assertDatabaseHas('participant_notifications', ['participant_id' => $p->id, 'title' => 'Day 1 output returned']);
        $this->assertStringContainsString('Page 2 is missing.', (new OutputReturned($p, 1, 'Page 2 is missing.'))->render());
        $this->assertSame([$p->id, true], [EmailLog::query()->sole()->participant_id, EmailLog::query()->sole()->sent]);
        $this->assertSame(['returned', 'Page 2 is missing.'], [$this->day($p)['state'], $this->day($p)['remark']]);
        $this->assertDatabaseHas('audit_log', ['action' => 'OUTPUT_RETURNED']);

        // Sending it again puts it back in the queue; approving tells nobody.
        $this->upload($p)->assertSessionHasNoErrors();
        $this->assertSame(['review', null], [$this->day($p)['state'], $this->day($p)['remark']]);
        $this->decide($p, true)->assertSessionHasNoErrors();
        $this->assertSame('approved', $this->day($p)['state']);
        Mail::assertSent(OutputReturned::class, 1);

        // A decision can be changed.
        $this->decide($p, false, 'Wrong training.')->assertSessionHasNoErrors();
        $this->assertSame('returned', $this->day($p)['state']);
    }

    public function test_a_decision_is_only_about_the_file_that_was_looked_at(): void
    {
        $p = $this->participant();
        $this->upload($p);
        $seen = $this->day($p)['file'];
        $this->upload($p);
        $this->actingAs($this->hrdAdmin());

        $this->decide($p, true, null, $seen)->assertSessionHasErrors('output');
        $this->assertSame('review', $this->day($p)['state']);

        $this->decide($p, true);
        // The old OTRS puts another file in the slot.
        $p->forceFill(['day1_file' => 'admin/hrd/outputs/T/D/N/other.pdf'])->save();
        $this->assertSame(['review', 'other.pdf'], [$this->day($p)['state'], $this->day($p)['name']]);
        $this->decide($p, true)->assertSessionHasNoErrors();
        $this->assertSame('approved', $this->day($p)['state']);

        // Transferred: an approval for one training says nothing about another.
        $other = $this->trainingOn('2030-02-01', '2030-02-03');
        $this->collect($other);
        $p->forceFill(['training_start_date' => '2030-02-01', 'training_end_date' => '2030-02-03'])->save();
        $this->assertSame('review', app(TrainingOutputService::class)->days($p->fresh(), $other)[0]['state']);
    }

    public function test_a_field_office_reaches_only_its_own(): void
    {
        $mine = $this->participant();
        $theirs = $this->participant(['location' => 'DBM', 'lname' => 'REYES', 'day1_file' => 'admin/hrd/outputs/x.pdf']);

        $this->get(route('outputs.index', $this->training))->assertRedirect(route('login'));

        $this->actingAs($this->fieldOffice('DOH'));
        $this->get(route('outputs.index', $this->training))->assertInertia(fn ($page) => $page
            ->component('outputs/Index')->where('counts.all', 1)->where('people.data.0.id', $mine->id)->where('canSwitch', false));
        $this->decide($theirs, true)->assertForbidden();
        $this->get(route('participants.file', [$theirs, 'day1']))->assertForbidden();
        $this->post(route('outputs.collect', $this->training), ['collecting' => false])->assertForbidden();
        $this->assertTrue($this->training->collectsOutputs());
    }

    public function test_hrd_switches_collecting_and_filters_what_waits(): void
    {
        $this->participant(['lname' => 'ABAD', 'day1_file' => 'admin/hrd/outputs/x.pdf']);
        $this->participant();
        $this->actingAs($this->hrdAdmin());

        $this->get(route('outputs.index', [$this->training, 'review' => 1]))->assertInertia(fn ($page) => $page
            ->where('counts', ['all' => 2, 'review' => 1])->has('people.data', 1)->where('people.data.0.days.0.state', 'review')
            ->where('people.data.0.days.0.url', null)->where('heading.outputs', true));

        foreach ([false, false, true, true] as $on) {
            $this->post(route('outputs.collect', $this->training), ['collecting' => $on])->assertSessionHasNoErrors();
            $this->assertSame($on, $this->training->collectsOutputs());
        }

        $this->assertSame(1, DB::table('audit_log')->where('action', 'OUTPUTS_COLLECTING_ON')->count());
        $this->assertSame(1, DB::table('audit_log')->where('action', 'OUTPUTS_COLLECTING_OFF')->count());
    }

    public function test_the_certificates_page_names_who_is_unfinished(): void
    {
        $done = $this->participant(['status_training' => Participant::TRAINING_COMPLETED]);
        $this->participant(['lname' => 'REYES', 'status_training' => Participant::TRAINING_COMPLETED]);
        $this->participant(['lname' => 'CRUZ']);
        $this->travelTo('2030-03-10 10:00:00');
        $this->actingAs($this->hrdAdmin());

        foreach ([1, 2, 3] as $day) {
            $this->upload($done, $day)->assertSessionHasNoErrors();
            $this->decide($done, true, day: $day)->assertSessionHasNoErrors();
        }

        $unfinished = fn (array $expected) => $this->get(route('certificates.index', $this->training))
            ->assertInertia(fn ($page) => $page->where('unfinishedOutputs', $expected));

        $unfinished([['name' => 'REYES, JUAN', 'days' => 'Day 1, 2, 3']]);
        DB::table('output_trainings')->delete();
        $unfinished([]);
    }
}
