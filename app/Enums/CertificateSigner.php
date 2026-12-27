<?php

namespace App\Enums;

/** Who signs which certificates, as NCR confirmed on 27 December 2026. */
enum CertificateSigner: string
{
    case Director = 'director';
    case Chief = 'chief';

    public function label(): string
    {
        return match ($this) {
            self::Director => 'Regional Director',
            self::Chief    => 'Chief Human Resource Specialist',
        };
    }

    /** @return list<string> The formats this person signs. */
    public function signs(): array
    {
        return array_values(array_map(
            fn (CertificateType $type): string => $type->label(),
            array_filter(CertificateType::cases(), fn (CertificateType $type): bool => $type->signers() === [$this]),
        ));
    }
}
