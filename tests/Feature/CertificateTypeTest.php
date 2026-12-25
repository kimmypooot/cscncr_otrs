<?php

namespace Tests\Feature;

use App\Enums\CertificateType;
use App\Models\IssuedCertificate;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CertificateTypeTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_an_appearance_does_not_prove_completion(): void
    {
        $not = array_filter(CertificateType::cases(), fn (CertificateType $type) => ! $type->provesCompletion());

        $this->assertSame([CertificateType::Appearance], array_values($not));
    }

    public function test_combined_sheets_are_for_face_to_face_only(): void
    {
        foreach (['Online', 'Hybrid'] as $mode) {
            $this->assertFalse(CertificateType::Merged->allowedFor($mode));
            $this->assertFalse(CertificateType::MergedCertification->allowedFor($mode));
            $this->assertTrue(CertificateType::Completion->allowedFor($mode));
        }

        $this->assertTrue(CertificateType::Merged->allowedFor('Face to Face'));
        $this->assertSame([CertificateType::Certification, CertificateType::Appearance], CertificateType::MergedCertification->sheets());
    }

    public function test_a_participant_has_one_certificate_per_format(): void
    {
        $this->certificate(CertificateType::Completion);
        $this->certificate(CertificateType::Certification);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->certificate(CertificateType::Completion);
    }

    public function test_the_qr_address_is_the_permanent_one(): void
    {
        config(['otrs.legacy_base_url' => 'https://example.test/']);
        $certificate = $this->certificate(CertificateType::Completion);

        $this->assertSame('https://example.test/verify/' . $certificate->token, $certificate->verifyUrl());
    }

    private function certificate(CertificateType $type): IssuedCertificate
    {
        return IssuedCertificate::query()->create([
            'type'           => $type,
            'participant_id' => 7,
            'recipient_name' => 'JUAN SANTOS',
            'token'          => bin2hex(random_bytes(32)),
            'training_name'  => 'Records Management Course',
            'date_text'      => 'March 2-4, 2026',
            'mode'           => 'Online',
            'venue'          => 'Zoom',
            'issued_by'      => 'cscncr.hrd',
            'issued_at'      => now(),
        ]);
    }
}
