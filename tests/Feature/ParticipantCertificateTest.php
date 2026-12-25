<?php

namespace Tests\Feature;

use App\Enums\CertificateType;
use App\Models\IssuedCertificate;
use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Services\CertificateService;
use App\Services\SecureStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\Concerns\CreatesLegacyTables;
use Tests\Concerns\CreatesStaffUsers;
use Tests\Concerns\PreparesCertificates;
use Tests\TestCase;

/** The Certificates page of the participant's own account. */
class ParticipantCertificateTest extends TestCase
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

    private function issued(Participant $participant, CertificateType $type = CertificateType::Completion): IssuedCertificate
    {
        return app(CertificateService::class)->issueFor($participant, $type, 'Zoom', 24, 'Technical', $this->hrdAdmin());
    }

    private function signIn(string $email): void
    {
        ParticipantProfile::store($email, ['pwd' => 'No']);
        ParticipantProfile::setPassword($email, 'a-sufficiently-long-password');
        $this->withSession(['participant_email' => $email, 'participant_key' => ParticipantProfile::sessionKey($email)]);
    }

    public function test_every_format_is_listed_and_opens(): void
    {
        $participant = $this->participant();
        $completion = $this->issued($participant);
        $appearance = $this->issued($participant, CertificateType::Appearance);
        $this->signIn('juan@example.ph');

        $response = $this->get(route('my-trainings.section', 'certificates'))->assertOk()->assertInertia(fn ($page) => $page
            ->where('registrations.0.certificates', [
                ['id' => $completion->id, 'label' => 'Certificate of Completion', 'number' => 'CSCNCR-2026-00001'],
                ['id' => $appearance->id, 'label' => 'Certificate of Appearance', 'number' => null],
            ])
            ->where('registrations.0.earlierCertificate', false));
        $this->assertStringNotContainsString($completion->token, (string) $response->getContent());

        foreach ([$completion, $appearance] as $certificate) {
            $file = $this->get(route('my-trainings.certificate', $certificate))->assertOk();
            $this->assertStringContainsString('no-store', (string) $file->headers->get('Cache-Control'));
            $this->assertStringContainsString('private', (string) $file->headers->get('Cache-Control'));
        }
    }

    public function test_an_earlier_certificate_is_listed_beside_a_new_appearance(): void
    {
        $stored = 'admin/hrd/certificates/Old Course/2024-01-01/A.pdf';
        File::put(SecureStorage::writeTargetForCertificate($stored), '%PDF-1.4 legacy');
        $participant = $this->participant(['cert_file' => $stored]);
        $this->issued($participant, CertificateType::Appearance);
        $this->signIn('juan@example.ph');

        $this->get(route('my-trainings.section', 'certificates'))->assertInertia(fn ($page) => $page
            ->where('registrations.0.earlierCertificate', true)->has('registrations.0.certificates', 1));
        $this->get(route('my-trainings.file', [$participant->id, 'certificate']))->assertOk();
    }

    public function test_an_earlier_certificate_opens_beside_a_new_certification(): void
    {
        $stored = 'admin/hrd/certificates/Old Course/2024-01-01/A.pdf';
        File::put(SecureStorage::writeTargetForCertificate($stored), '%PDF-1.4 legacy');
        $participant = $this->participant(['cert_file' => $stored]);
        $this->issued($participant, CertificateType::Certification);
        $this->signIn('juan@example.ph');

        $response = $this->get(route('my-trainings.section', 'certificates'))
            ->assertInertia(fn ($page) => $page->where('registrations.0.earlierCertificate', true));
        $this->assertStringNotContainsString('Old Course', (string) $response->getContent());
        $file = $this->get(route('my-trainings.file', [$participant->id, 'earlier-certificate']))->assertOk();
        $this->assertSame('%PDF-1.4 legacy', $file->baseResponse->getFile()->getContent());
    }

    public function test_nobody_else_can_open_it(): void
    {
        $certificate = $this->issued($this->participant());

        $this->get(route('my-trainings.certificate', $certificate))->assertRedirect(route('my-trainings.index'));

        $this->signIn('someone@example.ph');
        $this->get(route('my-trainings.certificate', $certificate))->assertNotFound();
    }
}
