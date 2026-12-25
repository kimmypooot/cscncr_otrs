<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\Training;
use App\Services\CertificateService;
use App\Services\SecureStorage;
use App\Support\CertificatePdf;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\TestCase;

/**
 * Training certificates.
 *
 * Four properties are under test, in rough order of how much damage their
 * absence would do:
 *
 *  1. FPDF ACTUALLY WORKS ON THIS HOST. There is no GD and no Imagick, and
 *     `exec`/`proc_open` are disabled, so there is no fallback whatsoever — if
 *     FPDF cannot render, the module cannot exist. The first two tests assert
 *     that directly rather than leaving it to be discovered in production.
 *  2. ONLY COMPLETED PARTICIPANTS GET CERTIFICATES. Issuing to someone who did
 *     not attend is the failure that matters here.
 *  3. THE OFFICE BOUNDARY HOLDS ON BOTH VERBS. A field office must get 403 for
 *     another office's participant when issuing AND when downloading.
 *  4. THE DOWNLOAD PATH IS NOT CALLER-INFLUENCED. The bytes live outside the
 *     web root; the only thing a request names is a participant id.
 */
class CertificateTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();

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

        // Never, ever write into the real certificates tree from a test.
        $this->root = storage_path('framework/testing/secure_storage_' . getmypid());
        config(['otrs.secure_storage.root' => $this->root]);

        $this->assertStringNotContainsString(
            'domains/cscncrotrs.com/secure_storage',
            SecureStorage::certificatesBaseDir(),
            'Tests must never resolve to the real secure storage tree',
        );
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    // ------------------------------------------------------------ fixtures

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
            'status_trng' => Training::CYCLE_COMPLETED,
            'level'       => 'Technical',
            'slots'       => 5,
            'status'      => 'Inactive',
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
            'fname'               => 'Juan',
            'mname'               => 'D',
            'lname'               => 'Santos',
            'email'               => 'juan@example.ph',
            'age'                 => 34,
            'agency_name'         => 'Department of Health',
            'training'            => 'Records Management Course',
            'date_training'       => 'March 02-04, 2026',
            'training_start_date' => '2026-03-02',
            'training_end_date'   => '2026-03-04',
            'location'            => 'DOH',
            'status'              => Participant::STATUS_PAID,
            'status_training'     => Participant::TRAINING_COMPLETED,
        ], $overrides));
    }

    private function service(): CertificateService
    {
        return app(CertificateService::class);
    }

    private function audit(string $action): ?object
    {
        return DB::table('audit_log')->where('action', $action)->latest('id')->first();
    }

    // =====================================================================
    // 1. FPDF, on a host with no GD
    // =====================================================================

    public function test_fpdf_renders_a_pdf_without_gd_or_imagick(): void
    {
        // Stated as an assertion rather than a comment: if GD ever appears on
        // this host these tests still pass, but the claim stops being load
        // bearing and whoever reads this should know which world they are in.
        $this->assertFalse(extension_loaded('gd'), 'This host is expected to have no GD.');
        $this->assertFalse(extension_loaded('imagick'), 'This host is expected to have no Imagick.');

        $pdf = new CertificatePdf();
        $pdf->SetAutoPageBreak(true, 20);
        $pdf->addCertificate('SANTOS, Juan D', 'Records Management Course', '24', 'Technical', 'March 02-04, 2026');

        $target = $this->root . '/probe.pdf';
        File::ensureDirectoryExists($this->root);
        $pdf->Output($target, 'F');

        $this->assertFileExists($target);
        $this->assertStringStartsWith('%PDF', (string) file_get_contents($target));
    }

    public function test_fpdf_embeds_a_png_with_an_alpha_channel_without_gd(): void
    {
        // FPDF 1.86 splits a colour-type-6 PNG's alpha channel itself, using
        // zlib rather than GD. The certificate layout draws no image today, so
        // nothing depends on this yet — the test exists so that adding the CSC
        // seal later is a known-safe change instead of a gamble.
        File::ensureDirectoryExists($this->root);
        $png = $this->root . '/alpha.png';
        File::put($png, $this->rgbaPngBytes());

        $pdf = new CertificatePdf();
        $pdf->AddPage();
        $pdf->Image($png, 10, 10, 20);

        $target = $this->root . '/with-image.pdf';
        $pdf->Output($target, 'F');

        $this->assertStringStartsWith('%PDF', (string) file_get_contents($target));
        // SMask is the object FPDF writes only when it has successfully
        // separated an alpha channel.
        $this->assertStringContainsString('/SMask', (string) file_get_contents($target));
    }

    public function test_the_certificate_wording_matches_the_legacy_layout(): void
    {
        // Compression off so the content stream is readable: the point of this
        // test is that the wording the office already issues has not drifted.
        // FPDF escapes the literal parentheses of "(Credit of …)" in the
        // stream, so they are left out of the needle.
        File::ensureDirectoryExists($this->root);

        $pdf = new CertificatePdf();
        $pdf->SetCompression(false);
        $pdf->SetAutoPageBreak(true, 20);
        $pdf->addCertificate('SANTOS, Juan D', 'Records Management Course', '24', 'Technical', 'March 02-04, 2026');

        $target = $this->root . '/wording.pdf';
        $pdf->Output($target, 'F');
        $contents = (string) file_get_contents($target);

        foreach ([
            'Civil Service Commission National Capital Region',
            'Certificate of Completion',
            'This is to certify that',
            // addCertificate() uppercases, exactly as the legacy generator did.
            'SANTOS, JUAN D',
            'for having successfully completed the',
            'Records Management Course',
            'Credit of [24] Technical Training Hours',
            'conducted online by the',
            'Civil Service Commission National Capital Region on March 02-04, 2026',
        ] as $line) {
            $this->assertStringContainsString($line, $contents, $line);
        }
    }

    /** A 1x1 RGBA (colour type 6), non-interlaced PNG, built without GD. */
    private function rgbaPngBytes(): string
    {
        $chunk = fn (string $type, string $data): string => pack('N', strlen($data))
            . $type . $data . pack('N', crc32($type . $data));

        return "\x89PNG\r\n\x1a\n"
            . $chunk('IHDR', pack('NNCCCCC', 1, 1, 8, 6, 0, 0, 0))
            . $chunk('IDAT', (string) gzcompress("\x00\xff\x00\x00\x80"))
            . $chunk('IEND', '');
    }

    // =====================================================================
    // 2. A certificate is really produced, and really recorded
    // =====================================================================

    public function test_issuing_writes_a_pdf_and_records_the_legacy_path(): void
    {
        $participant = $this->participant();

        $stored = $this->service()->issueFor($participant, 24, 'Technical', $this->hrdAdmin());

        // The stored shape is the legacy one, which SecureStorage strips and
        // re-roots. Existing rows in other file columns look like this and must
        // keep working.
        $this->assertStringStartsWith('admin/hrd/certificates/', $stored);
        $this->assertSame($stored, $participant->fresh()->cert_file);

        $realPath = SecureStorage::resolveCertificatePath($stored);
        $this->assertNotNull($realPath, 'The stored path must resolve through SecureStorage.');
        $this->assertStringStartsWith('%PDF', (string) file_get_contents($realPath));

        // Programme / dates / person, mirroring the outputs tree.
        //
        // "SANTOS, Juan D" is rosterName() verbatim — it uppercases the surname
        // only. The PDF itself uppercases the whole thing, as the legacy
        // generator did; the filename keeps the roster form.
        $this->assertStringContainsString('Records Management Course/2026-03-02_to_2026-03-04/', $stored);
        $this->assertStringContainsString('SANTOS, Juan D-' . $participant->id . '.pdf', $stored);
    }

    public function test_the_pdf_is_never_written_inside_the_web_root(): void
    {
        $participant = $this->participant();

        $realPath = SecureStorage::resolveCertificatePath(
            $this->service()->issueFor($participant, 8, 'Technical', $this->hrdAdmin()),
        );

        $this->assertNotNull($realPath);
        $this->assertStringNotContainsString(public_path(), $realPath);
    }

    public function test_re_issuing_overwrites_in_place_rather_than_leaving_two_certificates(): void
    {
        $participant = $this->participant();
        $service = $this->service();
        $actor = $this->hrdAdmin();

        $first = $service->issueFor($participant, 8, 'Technical', $actor);
        $second = $service->issueFor($participant->fresh(), 24, 'Foundation', $actor);

        $this->assertSame($first, $second);

        $dir = dirname((string) SecureStorage::resolveCertificatePath($second));
        $this->assertCount(1, glob($dir . '/*.pdf') ?: []);
    }

    // =====================================================================
    // 3. Eligibility
    // =====================================================================

    public function test_issuing_is_refused_for_a_participant_who_has_not_completed(): void
    {
        $participant = $this->participant([
            'status_training' => Participant::TRAINING_NOT_COMPLETED,
        ]);

        $this->actingAs($this->hrdAdmin())
            ->post('/participants/' . $participant->id . '/certificate', [
                'hours'     => 24,
                'hour_type' => 'Technical',
            ])
            ->assertSessionHasErrors('participant');

        $this->assertSame('', $participant->fresh()->cert_file);
        $this->assertNull($this->audit('CERTIFICATE_GENERATED'));
    }

    public function test_the_batch_skips_participants_who_have_not_completed(): void
    {
        $training = $this->training();
        $completed = $this->participant(['lname' => 'Completed']);
        $absent = $this->participant([
            'lname'           => 'Absent',
            'email'           => 'absent@example.ph',
            'status_training' => Participant::TRAINING_NOT_COMPLETED,
        ]);

        $this->actingAs($this->hrdAdmin())
            ->post('/trainings/' . $training->id . '/certificates', [
                'hours'     => 16,
                'hour_type' => 'Technical',
            ])
            ->assertSessionHasNoErrors();

        $this->assertNotSame('', $completed->fresh()->cert_file);
        $this->assertSame('', $absent->fresh()->cert_file);
    }

    public function test_the_eligible_list_shows_only_completed_participants(): void
    {
        $training = $this->training();
        $this->participant(['lname' => 'Completed']);
        $this->participant([
            'lname'           => 'Absent',
            'email'           => 'absent@example.ph',
            'status_training' => Participant::TRAINING_NOT_COMPLETED,
        ]);

        $this->actingAs($this->hrdAdmin())
            ->get('/trainings/' . $training->id . '/certificates')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('certificates/Index')
                ->has('participants.data', 1)
                ->where('participants.data.0.name', 'COMPLETED, Juan D'));
    }

    public function test_hours_and_level_are_closed_vocabularies(): void
    {
        $participant = $this->participant();
        $actor = $this->hrdAdmin();

        $this->actingAs($actor)
            ->post('/participants/' . $participant->id . '/certificate', [
                'hours'     => 24,
                'hour_type' => 'Whatever The Operator Typed',
            ])
            ->assertSessionHasErrors('hour_type');

        $this->actingAs($actor)
            ->post('/participants/' . $participant->id . '/certificate', [
                'hours'     => 0,
                'hour_type' => 'Technical',
            ])
            ->assertSessionHasErrors('hours');

        $this->assertSame('', $participant->fresh()->cert_file);
    }

    // =====================================================================
    // 4. The office boundary, on BOTH verbs
    // =====================================================================

    public function test_a_field_office_cannot_issue_for_another_offices_participant(): void
    {
        $participant = $this->participant(['location' => 'MANILA']);

        $this->actingAs($this->fieldOffice('DOH'))
            ->post('/participants/' . $participant->id . '/certificate', [
                'hours'     => 24,
                'hour_type' => 'Technical',
            ])
            ->assertForbidden();

        $this->assertSame('', $participant->fresh()->cert_file);
    }

    public function test_a_field_office_cannot_download_another_offices_certificate(): void
    {
        $participant = $this->participant(['location' => 'MANILA']);
        $this->service()->issueFor($participant, 24, 'Technical', $this->hrdAdmin());

        $this->actingAs($this->fieldOffice('DOH'))
            ->get('/participants/' . $participant->id . '/certificate')
            ->assertForbidden();
    }

    public function test_a_field_office_may_issue_and_download_for_its_own_participant(): void
    {
        $participant = $this->participant(['location' => 'DOH']);
        $office = $this->fieldOffice('DOH');

        $this->actingAs($office)
            ->post('/participants/' . $participant->id . '/certificate', [
                'hours'     => 24,
                'hour_type' => 'Technical',
            ])
            ->assertSessionHasNoErrors();

        $this->assertNotSame('', $participant->fresh()->cert_file);

        $response = $this->actingAs($office)
            ->get('/participants/' . $participant->id . '/certificate')
            ->assertOk();

        $this->assertStringStartsWith('%PDF', $response->streamedContent());
    }

    public function test_a_field_offices_batch_does_not_reach_another_office(): void
    {
        $training = $this->training();
        $mine = $this->participant(['location' => 'DOH', 'lname' => 'Mine']);
        $theirs = $this->participant([
            'location' => 'MANILA',
            'lname'    => 'Theirs',
            'email'    => 'theirs@example.ph',
        ]);

        $this->actingAs($this->fieldOffice('DOH'))
            ->post('/trainings/' . $training->id . '/certificates', [
                'hours'     => 16,
                'hour_type' => 'Technical',
            ])
            ->assertSessionHasNoErrors();

        $this->assertNotSame('', $mine->fresh()->cert_file);
        $this->assertSame('', $theirs->fresh()->cert_file);
    }

    public function test_the_eligible_list_is_scoped_to_the_callers_office(): void
    {
        $training = $this->training();
        $this->participant(['location' => 'DOH', 'lname' => 'Mine']);
        $this->participant([
            'location' => 'MANILA',
            'lname'    => 'Theirs',
            'email'    => 'theirs@example.ph',
        ]);

        $this->actingAs($this->fieldOffice('DOH'))
            ->get('/trainings/' . $training->id . '/certificates')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('participants.data', 1)
                ->where('participants.data.0.name', 'MINE, Juan D'));
    }

    public function test_the_endpoints_require_authentication(): void
    {
        $participant = $this->participant();
        $training = $this->training();

        $this->get('/trainings/' . $training->id . '/certificates')->assertRedirect();
        $this->post('/trainings/' . $training->id . '/certificates')->assertRedirect();
        $this->post('/participants/' . $participant->id . '/certificate')->assertRedirect();
        $this->get('/participants/' . $participant->id . '/certificate')->assertRedirect();
    }

    // =====================================================================
    // 5. The download path is not the caller's to choose
    // =====================================================================

    public function test_request_input_cannot_redirect_the_download(): void
    {
        $participant = $this->participant();
        $this->service()->issueFor($participant, 24, 'Technical', $this->hrdAdmin());

        // Plant something worth stealing inside the base, and something worth
        // stealing outside it.
        File::put(SecureStorage::certificatesBaseDir() . '/secret.pdf', '%PDF-SECRET');
        File::put($this->root . '/outside.txt', 'DB_PASSWORD=...');

        $response = $this->actingAs($this->hrdAdmin())->get(
            '/participants/' . $participant->id . '/certificate?'
            . http_build_query([
                'file' => '../outside.txt',
                'path' => 'secret.pdf',
                'name' => '../../../../.env',
            ]),
        )->assertOk();

        $body = $response->streamedContent();

        // What came back is this participant's own certificate, re-derived from
        // their row. None of the three parameters above was consulted at all.
        $this->assertStringStartsWith('%PDF', $body);
        $this->assertStringNotContainsString('SECRET', $body);
        $this->assertStringNotContainsString('DB_PASSWORD', $body);
        $this->assertStringContainsString(
            'SANTOS, Juan D-' . $participant->id . '.pdf',
            (string) $response->headers->get('content-disposition'),
        );
    }

    public function test_a_tampered_stored_path_does_not_resolve(): void
    {
        File::put($this->root . '/outside.txt', 'DB_PASSWORD=...');

        // As if someone had reached the column directly.
        $participant = $this->participant([
            'cert_file' => 'admin/hrd/certificates/../outside.txt',
        ]);

        $this->actingAs($this->hrdAdmin())
            ->get('/participants/' . $participant->id . '/certificate')
            ->assertNotFound();
    }

    public function test_a_participant_with_no_certificate_is_a_404_not_an_error(): void
    {
        $participant = $this->participant();

        $this->actingAs($this->hrdAdmin())
            ->get('/participants/' . $participant->id . '/certificate')
            ->assertNotFound();
    }

    public function test_a_pre_existing_legacy_shaped_row_keeps_working(): void
    {
        // A row written by the legacy app, with bytes already on disk and a
        // path this application never generated. It must still serve.
        $stored = 'admin/hrd/certificates/Old Course/2024-01-01/DELA CRUZ, MARIA-9.pdf';
        $target = SecureStorage::writeTargetForCertificate($stored);
        File::put($target, '%PDF-1.4 legacy');

        $participant = $this->participant(['cert_file' => $stored]);

        $response = $this->actingAs($this->hrdAdmin())
            ->get('/participants/' . $participant->id . '/certificate')
            ->assertOk();

        $this->assertStringStartsWith('%PDF', $response->streamedContent());
        $this->assertSame($stored, $participant->fresh()->cert_file, 'Stored paths must not be rewritten.');
    }

    // =====================================================================
    // 6. Audit
    // =====================================================================

    public function test_issuing_is_audited(): void
    {
        $participant = $this->participant();

        $this->actingAs($this->hrdAdmin())
            ->post('/participants/' . $participant->id . '/certificate', [
                'hours'     => 24,
                'hour_type' => 'Technical',
            ])
            ->assertSessionHasNoErrors();

        $entry = $this->audit('CERTIFICATE_GENERATED');

        $this->assertNotNull($entry);
        $this->assertSame('participant', $entry->entity_type);
        $this->assertSame((string) $participant->id, $entry->entity_id);
        $this->assertSame('cscncr.hrd', $entry->actor);
        $this->assertStringContainsString('SANTOS, Juan D', (string) $entry->detail);
        $this->assertStringContainsString('"hours":24', (string) $entry->after_json);
    }

    public function test_downloading_is_audited(): void
    {
        $participant = $this->participant();
        $this->service()->issueFor($participant, 24, 'Technical', $this->hrdAdmin());

        $this->actingAs($this->fieldOffice('DOH'))
            ->get('/participants/' . $participant->id . '/certificate')
            ->assertOk();

        $entry = $this->audit('CERTIFICATE_DOWNLOADED');

        $this->assertNotNull($entry);
        $this->assertSame('participant', $entry->entity_type);
        $this->assertSame((string) $participant->id, $entry->entity_id);
        $this->assertSame('doh', $entry->actor);
    }

    public function test_a_batch_is_audited_as_one_entry(): void
    {
        $training = $this->training();
        $this->participant();

        $this->actingAs($this->hrdAdmin())
            ->post('/trainings/' . $training->id . '/certificates', [
                'hours'     => 16,
                'hour_type' => 'Foundation',
            ])
            ->assertSessionHasNoErrors();

        $entry = $this->audit('CERTIFICATES_ISSUED');

        $this->assertNotNull($entry);
        $this->assertSame('training', $entry->entity_type);
        $this->assertStringContainsString('"issued":1', (string) $entry->after_json);
    }

    // =====================================================================
    // 7. Path building
    // =====================================================================

    public function test_a_programme_named_to_escape_the_base_cannot(): void
    {
        // '..' as a path segment is the whole attack. SecureStorage would catch
        // it on the way back out, but writeTargetForCertificate() does not check
        // on the way in, so a file written outside the base is already the
        // incident.
        $participant = $this->participant(['training' => '../../..']);

        $stored = $this->service()->issueFor($participant, 8, 'Technical', $this->hrdAdmin());

        $this->assertStringNotContainsString('..', $stored);
        $this->assertNotNull(SecureStorage::resolveCertificatePath($stored));
    }

    public function test_a_participant_with_no_training_dates_still_gets_a_certificate(): void
    {
        $participant = $this->participant([
            'training_start_date' => null,
            'training_end_date'   => null,
        ]);

        $stored = $this->service()->issueFor($participant, 8, 'Technical', $this->hrdAdmin());

        $this->assertStringContainsString('/undated/', $stored);
        $this->assertNotNull(SecureStorage::resolveCertificatePath($stored));
    }

    public function test_a_second_batch_carries_on_where_the_first_stopped(): void
    {
        $training = $this->training();
        foreach (['Abad', 'Bello', 'Cruz'] as $name) {
            $this->participant(['lname' => $name]);
        }
        $hrd = $this->hrdAdmin();
        $run = fn (): array => $this->service()->issueForTraining($training, 24, 'Technical', $hrd, limit: 2);

        $this->assertSame(['issued' => 2, 'skipped' => 0, 'remaining' => 1], $run());
        $this->assertSame(['issued' => 1, 'skipped' => 0, 'remaining' => 0], $run());
        $this->assertSame(['issued' => 0, 'skipped' => 0, 'remaining' => 0], $run());
        $this->assertSame(0, Participant::query()->where('cert_file', '')->count());
    }
}
