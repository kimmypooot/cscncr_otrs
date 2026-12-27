<?php

namespace App\Enums;

/** The papers HRD and an agency send each other. */
enum AgencyFileKind: string
{
    case Letter = 'letter';
    case Response = 'response';
    case Form = 'form';
    case SignedForm = 'signed_form';
    case Duties = 'duties';
    case Attendance = 'attendance';
    case People = 'people';
    case Payment = 'payment';

    public function label(): string
    {
        return match ($this) {
            self::Letter     => 'Letter of request',
            self::Response   => 'Response letter from HRD',
            self::Form       => 'Confirmation form to sign',
            self::SignedForm => 'Signed confirmation form',
            self::Duties     => 'Certificate of actual duties rendered',
            self::Attendance => 'Signed attendance sheet',
            self::People     => 'List of participants',
            self::Payment    => 'Proof of payment',
        };
    }

    /** @return list<self> What the agency sends after the training. The list of participants is optional. */
    public static function afterTraining(): array
    {
        return [self::Duties, self::Attendance, self::Payment, self::People];
    }

    /** @return list<self> */
    public static function required(): array
    {
        return [self::Duties, self::Attendance, self::Payment];
    }
}
