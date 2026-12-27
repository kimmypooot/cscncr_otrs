<?php

namespace App\Enums;

/** The certificate formats. The merged ones are one landscape sheet holding two certificates. */
enum CertificateType: string
{
    case Completion = 'completion';
    case Certification = 'certification';
    case Appearance = 'appearance';
    case Merged = 'merged';
    case MergedCertification = 'merged_certification';

    public function label(): string
    {
        return match ($this) {
            self::Completion          => 'Certificate of Completion',
            self::Certification       => 'Certification',
            self::Appearance          => 'Certificate of Appearance',
            self::Merged              => 'Completion + Appearance',
            self::MergedCertification => 'Certification + Appearance',
        };
    }

    /** An Appearance says only that somebody was there: no number, no QR code, and no wait for the fee. */
    public function provesCompletion(): bool
    {
        return $this !== self::Appearance;
    }

    /** @return list<self> The sheets drawn, left to right. */
    public function sheets(): array
    {
        return match ($this) {
            self::Merged              => [self::Completion, self::Appearance],
            self::MergedCertification => [self::Certification, self::Appearance],
            default                   => [$this],
        };
    }

    /** @return list<CertificateSigner> One for each sheet. */
    public function signers(): array
    {
        return array_map(
            fn (self $sheet): CertificateSigner => $sheet === self::Completion ? CertificateSigner::Director : CertificateSigner::Chief,
            $this->sheets(),
        );
    }

    /** @param  string  $mode  One of Training::ENTRY_MODES. */
    public function allowedFor(string $mode): bool
    {
        return count($this->sheets()) === 1 || $mode === 'Face to Face';
    }
}
