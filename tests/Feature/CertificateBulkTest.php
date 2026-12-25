<?php

namespace Tests\Feature;

use App\Enums\CertificateType;
use App\Mail\CertificateIssued;
use App\Models\IssuedCertificate;
use App\Models\Participant;
use App\Services\CertificateService;
use App\Services\SecureStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\PreparesCertificates;
use Tests\TestCase;
use ZipArchive;

/** Downloading, emailing and regenerating several certificates at once. */
class CertificateBulkTest extends TestCase
{
    use CreatesLegacyTables;
    use CreatesStaffUsers;
    use PreparesCertificates;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTrainingsTable();
        $this->createParticipantsTable();
        $this->createExclusiveRegistrationsTable();
        $this->createSystemSettingsTable();
        $this->prepareCertificateStorage();
        $this->setUpOffice();
        $this->training();
    }

    protected function tearDown(): void
    {
        $this->removeCertificateStorage();

        parent::tearDown();
    }

    /** @param  array<string, mixed>  $participant */
    private function issued(array $participant = [], CertificateType $type = CertificateType::Completion): IssuedCertificate
    {
        return app(CertificateService::class)->issueFor($this->participant($participant), $type, 'Zoom', 24, 'Technical', $this->hrdAdmin());
    }

    /** @return list<string> */
    private function namesInZip(string $bytes): array
    {
        File::put($this->root . '/got.zip', $bytes);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($this->root . '/got.zip'));
        $names = array_map(fn (int $i): string => (string) $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
        $this->assertStringStartsWith('%PDF', (string) $zip->getFromIndex(0));
        $zip->close();

        return $names;
    }

    public function test_the_zip_holds_exactly_the_chosen_files(): void
    {
        $a = $this->issued(['fname' => 'Niño']);
        $b = $this->issued(['fname' => 'Niño']);
        $c = $this->issued(['fname' => 'Niño'], CertificateType::Appearance);
        $this->issued(['lname' => 'Left out']);

        $response = $this->actingAs($this->fieldOffice('DOH'))->get(route('certificates.zip', ['ids' => [$a->id, $b->id, $c->id]]))->assertOk();

        $this->assertEqualsCanonicalizing([
            'CSCNCR-2026-00001 NINO D. SANTOS.pdf',
            'CSCNCR-2026-00002 NINO D. SANTOS.pdf',
            "Appearance-{$c->id} NINO D. SANTOS.pdf",
        ], $this->namesInZip((string) file_get_contents($response->baseResponse->getFile()->getPathname())));
        $this->assertSame(1, DB::table('audit_log')->where('action', 'CERTIFICATES_DOWNLOADED')->count());
    }

    public function test_one_foreign_certificate_refuses_the_whole_zip(): void
    {
        $mine = $this->issued(['location' => 'DOH']);
        $theirs = $this->issued(['location' => 'MANILA']);

        $this->actingAs($this->fieldOffice('DOH'))->get(route('certificates.zip', ['ids' => [$mine->id, $theirs->id]]))->assertForbidden();
        $this->assertSame(0, DB::table('audit_log')->where('action', 'CERTIFICATES_DOWNLOADED')->count());
    }

    public function test_a_missing_file_is_named_not_left_out(): void
    {
        $certificate = $this->issued();
        File::delete((string) SecureStorage::resolveCertificatePath($certificate->file_path));

        $this->actingAs($this->hrdAdmin())->get(route('certificates.zip', ['ids' => [$certificate->id]]))
            ->assertSessionHasErrors(['ids' => 'The file for JUAN D. SANTOS is missing. Regenerate it first.']);
    }

    public function test_the_limits(): void
    {
        $this->actingAs($this->hrdAdmin());

        $this->get(route('certificates.zip', ['ids' => range(1, 201)]))->assertSessionHasErrors('ids');
        $this->post(route('certificates.email'), ['ids' => range(1, 51)])->assertSessionHasErrors('ids');
        $this->post(route('certificates.regenerate'), ['ids' => range(1, 201)])->assertSessionHasErrors('ids');
        $this->post(route('certificates.email'), ['ids' => []])->assertSessionHasErrors('ids');
    }

    public function test_a_field_office_cannot_email_or_regenerate(): void
    {
        Mail::fake();
        $certificate = $this->issued(['location' => 'DOH']);
        $this->actingAs($this->fieldOffice('DOH'));

        $this->post(route('certificates.email'), ['ids' => [$certificate->id]])->assertForbidden();
        $this->post(route('certificates.regenerate'), ['ids' => [$certificate->id]])->assertForbidden();
        Mail::assertNothingSent();
    }

    public function test_email_sends_each_person_their_pdf(): void
    {
        Mail::fake();
        $a = $this->issued(['email' => 'a@example.ph']);
        $b = $this->issued(['email' => 'b@example.ph']);

        $this->actingAs($this->hrdAdmin())->post(route('certificates.email'), ['ids' => [$a->id, $b->id]])->assertSessionHasNoErrors();

        Mail::assertSent(CertificateIssued::class, 2);
        Mail::assertSent(CertificateIssued::class, fn (CertificateIssued $mail) => $mail->hasTo('a@example.ph') && count($mail->attachments()) === 1
            && $mail->attachments()[0]->as === 'CSCNCR-2026-00001 JUAN D. SANTOS.pdf');
        $this->assertNotNull($a->fresh()->emailed_at);
        $this->assertSame(1, DB::table('audit_log')->where('action', 'CERTIFICATES_EMAILED')->count());
    }

    public function test_the_email_reads_properly(): void
    {
        $html = (new CertificateIssued($this->issued()))->render();

        $this->assertStringContainsString('JUAN D. SANTOS', $html);
        $this->assertStringContainsString('Records Management Course', $html);
        $this->assertStringContainsString('Certificate of Completion', $html);
    }

    public function test_email_stops_after_three_failures_in_a_row(): void
    {
        $ids = array_map(fn (int $n) => $this->issued(['email' => "p{$n}@example.ph"])->id, range(1, 5));
        Mail::shouldReceive('to')->times(3)->andThrow(new RuntimeException('SMTP unavailable'));

        $this->actingAs($this->hrdAdmin());
        $result = app(CertificateService::class)->email(IssuedCertificate::query()->findMany($ids), $this->hrdAdmin());

        $this->assertSame(0, $result['sent']);
        $this->assertCount(5, $result['failed']);
        $this->assertSame(0, IssuedCertificate::query()->whereNotNull('emailed_at')->count());
    }

    public function test_regenerating_several_changes_only_what_was_filled_in(): void
    {
        $a = $this->issued();
        $b = $this->issued();
        Participant::query()->whereKey($a->participant_id)->update(['lname' => 'Reyes']);

        $this->actingAs($this->hrdAdmin())
            ->post(route('certificates.regenerate'), ['ids' => [$a->id, $b->id], 'hours' => 40, 'venue' => '', 'hour_type' => null])
            ->assertSessionHasNoErrors();

        $this->assertSame('JUAN D. REYES', $a->fresh()->recipient_name);
        $this->assertSame([40, 40], [$a->fresh()->hours, $b->fresh()->hours]);
        $this->assertSame(['Zoom', 'Technical'], [$a->fresh()->venue, $a->fresh()->hour_type]);
    }

    public function test_a_registered_persons_training_is_not_corrected_here(): void
    {
        $certificate = $this->issued();

        $this->actingAs($this->hrdAdmin())
            ->post(route('certificates.regenerate'), ['ids' => [$certificate->id], 'training_name' => 'Another Course'])
            ->assertSessionHasErrors('training_name');
        $this->assertSame('Records Management Course', $certificate->fresh()->training_name);
    }

    public function test_a_registered_persons_name_is_corrected_on_the_registration_not_here(): void
    {
        $certificate = $this->issued();

        $this->actingAs($this->hrdAdmin())
            ->post(route('certificates.regenerate'), ['ids' => [$certificate->id], 'recipient_name' => 'Somebody Else'])
            ->assertSessionHasErrors('recipient_name');
        $this->assertSame('JUAN D. SANTOS', $certificate->fresh()->recipient_name);
    }
}
