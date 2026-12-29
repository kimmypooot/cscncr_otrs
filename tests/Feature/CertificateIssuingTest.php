<?php

namespace Tests\Feature;

use App\Enums\CertificateType;
use App\Models\IssuedCertificate;
use App\Models\Participant;
use App\Models\StaffUser;
use App\Models\Training;
use App\Services\CertificateService;
use App\Services\SecureStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\PreparesCertificates;
use Tests\TestCase;

/** Who may be issued a certificate, by whom, and under what number. */
class CertificateIssuingTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use PreparesCertificates;
    use RefreshDatabase;

    private StaffUser $hrd;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createSystemSettingsTable();
        $this->prepareCertificateStorage();
        $this->setUpOffice();
        $this->hrd = $this->hrdAdmin();
    }

    protected function tearDown(): void
    {
        $this->removeCertificateStorage();

        parent::tearDown();
    }

    private function issue(Participant $participant, CertificateType $type = CertificateType::Completion, ?StaffUser $actor = null): IssuedCertificate
    {
        return app(CertificateService::class)->issueFor($participant, $type, 'Zoom', 24, 'Technical', $actor ?? $this->hrd);
    }

    /** @return array{issued: int, skipped: int, held: int, remaining: int} */
    private function issueAll(Training $training, CertificateType $type = CertificateType::Completion, int $limit = 500): array
    {
        return app(CertificateService::class)->issueForTraining($training, $type, 'Zoom', 24, 'Technical', $this->hrd, $limit);
    }

    private function assertRefused(callable $issue, string $field, string $words): void
    {
        try {
            $issue();
        } catch (ValidationException $e) {
            $this->assertStringContainsString($words, $e->errors()[$field][0] ?? '');
            $this->assertSame(0, IssuedCertificate::query()->count());

            return;
        }

        $this->fail('It was issued.');
    }

    public function test_issuing_records_everything_printed_and_writes_the_file(): void
    {
        $this->training();
        $participant = $this->participant(['mname' => 'Dela Rosa', 'positiontitle' => 'Records Officer II']);

        $certificate = $this->issue($participant)->fresh();

        $this->assertSame('JUAN D. SANTOS', $certificate->recipient_name);
        $this->assertSame('Records Officer II', $certificate->recipient_position);
        $this->assertSame('Department of Health', $certificate->recipient_agency);
        $this->assertSame('CSCNCR-2026-00001', $certificate->number);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $certificate->token);
        $this->assertSame('2–4 March 2026', $certificate->date_text);
        $this->assertSame('Online', $certificate->mode);
        $this->assertSame('cscncr.hrd', $certificate->issued_by);

        $path = SecureStorage::resolveCertificatePath($certificate->file_path);
        $this->assertStringStartsWith('%PDF', (string) file_get_contents((string) $path));
        $this->assertStringNotContainsString(public_path(), (string) $path);
        $this->assertSame($certificate->file_path, $participant->fresh()->cert_file);

        $entry = DB::table('audit_log')->where('action', 'CERTIFICATE_GENERATED')->first();
        $this->assertStringContainsString('CSCNCR-2026-00001', $entry->detail);
        $this->assertStringNotContainsString($certificate->token, json_encode($entry));
    }

    public function test_a_position_or_agency_of_not_applicable_is_left_out(): void
    {
        $this->training();
        $participant = $this->participant(['positiontitle' => 'N/A', 'agency_name' => 'n.a.']);

        $certificate = $this->issue($participant)->fresh();
        $this->assertNull($certificate->recipient_position);
        $this->assertNull($certificate->recipient_agency);

        // An agency that only starts with those letters stays.
        $participant->forceFill(['positiontitle' => '-', 'agency_name' => 'NAPOLCOM'])->save();
        app(CertificateService::class)->regenerate($certificate->fresh(), $this->hrdAdmin());
        $this->assertNull($certificate->fresh()->recipient_position);
        $this->assertSame('NAPOLCOM', $certificate->fresh()->recipient_agency);
    }

    public function test_the_audit_log_is_written_after_the_certificate_is_saved(): void
    {
        $this->training();
        $outside = DB::transactionLevel();
        $levels = [];
        DB::listen(function ($query) use (&$levels): void {
            if (str_contains($query->sql, 'insert into "audit_log"')) {
                $levels[] = DB::transactionLevel();
            }
        });

        $this->issue($this->participant());
        app(CertificateService::class)->issueList([
            'type' => CertificateType::Appearance, 'training_name' => 'Course', 'starts_on' => '2026-04-06', 'ends_on' => '2026-04-06',
            'mode' => 'Online', 'venue' => 'Zoom', 'hours' => null, 'hour_type' => null,
        ], [['Ana Cruz']], $this->hrd);

        $this->assertSame([$outside, $outside], $levels);
    }

    public function test_only_hrd_issues(): void
    {
        $this->training();
        $participant = $this->participant();

        $this->expectException(HttpException::class);
        $this->issue($participant, actor: $this->fieldOffice('DOH'));
    }

    public function test_only_a_completed_participant_is_issued_one(): void
    {
        $this->training();
        $participant = $this->participant(['status_training' => Participant::TRAINING_NOT_COMPLETED]);

        foreach (CertificateType::cases() as $type) {
            $this->assertRefused(fn () => $this->issue($participant, $type), 'participant', 'completed');
        }
    }

    /** @return array<string, array{string}> */
    public static function unpaid(): array
    {
        return ['pending' => [Participant::STATUS_PENDING], 'promissory note' => [Participant::STATUS_PROMISSORY_NOTE]];
    }

    #[DataProvider('unpaid')]
    public function test_unpaid_participants_are_held(string $status): void
    {
        $this->training(['mode' => 'Face to Face']);
        $participant = $this->participant(['status' => $status]);

        foreach (CertificateType::cases() as $type) {
            if ($type->provesCompletion()) {
                $this->assertRefused(fn () => $this->issue($participant, $type), 'participant', 'Paid');
            }
        }

        $this->assertNull($this->issue($participant, CertificateType::Appearance)->number);
        $this->assertSame('', $participant->fresh()->cert_file, 'An Appearance does not stand in for the certificate.');
    }

    public function test_a_free_training_is_not_held(): void
    {
        $training = $this->training(['fee' => '0']);
        $participant = $this->participant(['status' => Participant::STATUS_PENDING]);

        $this->assertSame('CSCNCR-2026-00001', $this->issue($participant)->number);

        $training->forceFill(['fee' => ''])->save();
        $this->assertNotNull($this->issue($this->participant(['status' => Participant::STATUS_PENDING]))->number);
    }

    public function test_a_cancelled_registration_gets_nothing_even_when_free(): void
    {
        $this->training(['fee' => '']);
        $participant = $this->participant(['status' => Participant::STATUS_CANCELLED]);

        $this->assertRefused(fn () => $this->issue($participant, CertificateType::Appearance), 'participant', 'Cancelled');
    }

    public function test_issuing_twice_returns_the_same_certificate(): void
    {
        $this->training();
        $participant = $this->participant();

        $first = $this->issue($participant);
        $second = $this->issue($participant);

        $this->assertTrue($first->is($second));
        $this->assertSame(1, IssuedCertificate::query()->count());
    }

    public function test_numbers_run_in_order_per_training_year(): void
    {
        $this->training();
        $this->training(['name' => 'Next Course', 'start_date' => '2027-01-11', 'end_date' => '2027-01-11']);
        $next = $this->participant(['training' => 'Next Course', 'training_start_date' => '2027-01-11', 'training_end_date' => '2027-01-11']);

        $this->assertSame('CSCNCR-2026-00001', $this->issue($this->participant())->number);
        $this->assertSame('CSCNCR-2026-00002', $this->issue($this->participant())->number);
        $this->assertSame('CSCNCR-2027-00001', $this->issue($next)->number);

        IssuedCertificate::query()->where('number', 'CSCNCR-2026-00001')->delete();
        $this->assertSame('CSCNCR-2026-00003', $this->issue($this->participant())->number, 'A number is never used twice.');
    }

    public function test_no_training_dates_on_the_registration_uses_the_trainings_own(): void
    {
        $this->training();
        $certificate = $this->issue($this->participant(['training_start_date' => null, 'training_end_date' => null]));

        $this->assertSame('2–4 March 2026', $certificate->date_text);
        $this->assertSame('CSCNCR-2026-00001', $certificate->number);
    }

    public function test_no_dates_anywhere_still_issues_under_this_year(): void
    {
        $this->travelTo('2026-05-06 10:00:00');
        $this->training(['start_date' => null, 'end_date' => null]);
        $certificate = $this->issue($this->participant(['training_start_date' => null, 'training_end_date' => null]));

        $this->assertSame('March 02-04, 2026', $certificate->date_text);
        $this->assertSame('CSCNCR-2026-00001', $certificate->number);
    }

    public function test_a_registration_that_matches_no_training_is_refused(): void
    {
        $this->assertRefused(fn () => $this->issue($this->participant()), 'participant', 'could not be matched');
    }

    public function test_combined_formats_are_refused_online(): void
    {
        $this->training();
        $this->assertRefused(fn () => $this->issue($this->participant(), CertificateType::Merged), 'type', 'face to face');
    }

    /** @return array<string, array{string, string}> */
    public static function missing(): array
    {
        return ['artwork' => ['otrs.certificates.background', 'artwork'], 'address' => ['otrs.certificates.office_address', 'address']];
    }

    #[DataProvider('missing')]
    public function test_nothing_is_issued_until_the_office_details_are_set(string $key, string $words): void
    {
        config([$key => '']);
        $this->training();

        $this->assertRefused(fn () => $this->issue($this->participant()), 'type', $words);
        $this->assertDirectoryDoesNotExist(SecureStorage::certificatesBaseDir() . '/issued');
    }

    public function test_online_without_a_signature_issues_nothing_but_the_others_are_signed_by_hand(): void
    {
        DB::table('system_settings')->where('setting_key', 'certificate_signatory_director_signature')->delete();
        $training = $this->training();

        $this->assertRefused(fn () => $this->issue($this->participant()), 'type', 'signature');

        // The Chief signs this one, and that signature is saved.
        $this->assertNotNull($this->issue($this->participant(), CertificateType::Appearance)->file_path);

        $training->forceFill(['mode' => 'Face to Face'])->save();
        $this->assertNotNull($this->issue($this->participant())->file_path);
    }

    public function test_a_combined_format_needs_both_names(): void
    {
        DB::table('system_settings')->where('setting_key', 'certificate_signatory_chief_name')->delete();
        $this->training(['mode' => 'Face to Face']);
        $participant = $this->participant();

        $this->assertRefused(fn () => $this->issue($participant, CertificateType::Merged), 'type', 'Chief Human Resource Specialist');
        $this->assertNotNull($this->issue($participant)->file_path);
    }

    public function test_an_earlier_certificate_file_is_unchanged(): void
    {
        $this->training();
        $stored = 'admin/hrd/certificates/Old Course/2024-01-01/DELA CRUZ, MARIA-9.pdf';
        $target = SecureStorage::writeTargetForCertificate($stored);
        File::put($target, '%PDF-1.4 legacy');
        $participant = $this->participant(['cert_file' => $stored]);

        $this->issue($participant);

        $this->assertSame('%PDF-1.4 legacy', File::get($target));
        $this->assertNotSame($stored, $participant->fresh()->cert_file);
        $this->assertStringContainsString('DELA CRUZ, MARIA-9.pdf', DB::table('audit_log')->where('action', 'CERTIFICATE_GENERATED')->value('before_json'));
    }

    public function test_the_whole_training_in_batches_with_the_unpaid_held(): void
    {
        $training = $this->training();
        foreach (['Abad', 'Bello', 'Cruz'] as $name) {
            $this->participant(['lname' => $name]);
        }
        $this->participant(['lname' => 'Owing', 'status' => Participant::STATUS_PROMISSORY_NOTE]);
        $this->participant(['lname' => 'Earlier', 'cert_file' => 'admin/hrd/certificates/a.pdf']);
        $this->participant(['lname' => 'Absent', 'status_training' => Participant::TRAINING_NOT_COMPLETED]);

        $this->assertSame(['issued' => 2, 'skipped' => 0, 'held' => 1, 'remaining' => 1], $this->issueAll($training, limit: 2));
        $this->assertSame(['issued' => 1, 'skipped' => 0, 'held' => 1, 'remaining' => 0], $this->issueAll($training, limit: 2));
        $this->assertSame(['issued' => 0, 'skipped' => 0, 'held' => 1, 'remaining' => 0], $this->issueAll($training));
        $this->assertSame(2, DB::table('audit_log')->where('action', 'CERTIFICATES_ISSUED')->count());
    }

    public function test_an_appearance_does_not_hide_an_earlier_certificate(): void
    {
        $training = $this->training();
        $stored = 'admin/hrd/certificates/Old Course/2024-01-01/A.pdf';
        File::put(SecureStorage::writeTargetForCertificate($stored), '%PDF-1.4 legacy');
        $participant = $this->participant(['cert_file' => $stored]);
        $this->issue($participant, CertificateType::Appearance);

        $this->assertTrue(app(CertificateService::class)->hasEarlier($participant->fresh()));
        $this->assertSame(0, $this->issueAll($training)['issued']);
    }

    public function test_an_earlier_certificate_survives_a_new_certification(): void
    {
        $training = $this->training();
        $stored = 'admin/hrd/certificates/Old Course/2024-01-01/A.pdf';
        File::put(SecureStorage::writeTargetForCertificate($stored), '%PDF-1.4 legacy');
        $participant = $this->participant(['cert_file' => $stored]);
        $this->issue($participant, CertificateType::Certification);
        $this->issue($participant, CertificateType::Appearance);

        $service = app(CertificateService::class);
        $this->assertTrue($service->hasEarlier($participant->fresh()));
        $this->assertSame('%PDF-1.4 legacy', File::get((string) $service->resolveFor($participant->fresh(), $this->hrd)));
        $this->assertSame(0, $this->issueAll($training)['issued'], 'The earlier one still counts as a Completion.');
    }

    public function test_regenerating_follows_a_corrected_mode(): void
    {
        $training = $this->training();
        $certificate = $this->issue($this->participant())->fresh();
        $training->forceFill(['mode' => 'Face to Face', 'location' => 'Sample Hall'])->save();

        app(CertificateService::class)->regenerate($certificate, $this->hrd);

        $this->assertSame(['Face to Face', 'Sample Hall'], [$certificate->fresh()->mode, $certificate->fresh()->venue]);
    }

    public function test_regenerating_after_a_transfer_waits_for_payment_again(): void
    {
        $this->training(['fee' => '0']);
        $this->training(['name' => 'Paid Course', 'start_date' => '2026-05-04', 'end_date' => '2026-05-05', 'mode' => 'Face to Face', 'location' => 'Sample Hall', 'fee' => '5,000']);
        $participant = $this->participant(['status' => Participant::STATUS_PENDING]);
        $certificate = $this->issue($participant)->fresh();
        $participant->forceFill(['training' => 'Paid Course', 'training_start_date' => '2026-05-04', 'training_end_date' => '2026-05-05'])->save();

        try {
            app(CertificateService::class)->regenerate($certificate->fresh(), $this->hrd);
            $this->fail('It was regenerated.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Paid', $e->errors()['ids'][0]);
        }
        $this->assertSame('Records Management Course', $certificate->fresh()->training_name);

        $participant->forceFill(['status' => Participant::STATUS_PAID])->save();
        app(CertificateService::class)->regenerate($certificate->fresh(), $this->hrd);
        $this->assertSame(['Paid Course', 'Face to Face', 'Sample Hall'], array_values($certificate->fresh()->only(['training_name', 'mode', 'venue'])));
    }

    public function test_a_cancelled_registration_is_not_regenerated(): void
    {
        $this->training();
        $participant = $this->participant();
        $certificate = $this->issue($participant)->fresh();
        $participant->forceFill(['status' => Participant::STATUS_CANCELLED])->save();

        $this->expectException(ValidationException::class);
        app(CertificateService::class)->regenerate($certificate, $this->hrd);
    }

    public function test_nothing_is_regenerated_for_someone_no_longer_marked_completed(): void
    {
        $this->training();
        $participant = $this->participant();
        $certificate = $this->issue($participant)->fresh();
        $participant->forceFill(['status_training' => Participant::TRAINING_NOT_COMPLETED])->save();

        $this->expectException(ValidationException::class);
        app(CertificateService::class)->regenerate($certificate, $this->hrd);
    }

    public function test_someone_with_only_a_certification_still_gets_a_completion_in_bulk(): void
    {
        $training = $this->training();
        $this->issue($this->participant(), CertificateType::Certification);

        $this->assertSame(1, $this->issueAll($training)['issued']);
    }

    public function test_a_failed_drawing_leaves_no_row_or_number(): void
    {
        $this->training();
        $participant = $this->participant();
        File::put($this->root . '/background.jpg', 'not a picture');

        try {
            $this->issue($participant);
            $this->fail('It was issued.');
        } catch (\Exception $e) {
            $this->assertStringContainsString('background', $e->getMessage());
        }

        $this->assertSame(0, IssuedCertificate::query()->count());
        $this->assertSame('', $participant->fresh()->cert_file);
    }

    public function test_regenerating_keeps_number_and_token_and_uses_the_corrected_details(): void
    {
        $this->training();
        $participant = $this->participant();
        $before = $this->issue($participant)->fresh();
        $bytes = File::get((string) SecureStorage::resolveCertificatePath($before->file_path));

        $participant->forceFill(['fname' => 'Johan'])->save();
        app(CertificateService::class)->regenerate($before, $this->hrd, ['hours' => 40]);

        $after = $before->fresh();
        $this->assertSame([$before->number, $before->token, $before->file_path], [$after->number, $after->token, $after->file_path]);
        $this->assertSame('JOHAN D. SANTOS', $after->recipient_name);
        $this->assertSame(40, $after->hours);
        $this->assertSame('Zoom', $after->venue);
        $this->assertNotNull($after->regenerated_at);
        $this->assertNotSame($bytes, File::get((string) SecureStorage::resolveCertificatePath($after->file_path)));
        $this->assertSame(1, DB::table('audit_log')->where('action', 'CERTIFICATE_REGENERATED')->count());

        $participant->delete();
        app(CertificateService::class)->regenerate($after->fresh(), $this->hrd);
        $this->assertSame('JOHAN D. SANTOS', $after->fresh()->recipient_name, 'A deleted registration leaves the certificate as it was.');
    }
}
