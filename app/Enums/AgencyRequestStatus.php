<?php

namespace App\Enums;

/** Where an agency's request for its own training is. */
enum AgencyRequestStatus: string
{
    case Pending = 'pending';
    case Review = 'review';
    case Requirements = 'requirements';
    case Confirmed = 'confirmed';
    case Completed = 'completed';
    case Declined = 'declined';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending      => 'Pending',
            self::Review       => 'Under HRD Review',
            self::Requirements => 'Requirements Sent',
            self::Confirmed    => 'Confirmed',
            self::Completed    => 'Completed',
            self::Declined     => 'Declined',
            self::Cancelled    => 'Cancelled',
        };
    }

    /** What the agency reads. */
    public function message(): string
    {
        return match ($this) {
            self::Pending      => 'We received your request. HRD will review it.',
            self::Review       => 'HRD is reviewing your request.',
            self::Requirements => 'HRD sent the requirements. Please return the signed confirmation form.',
            self::Confirmed    => 'Your training is confirmed. After it is held, please send the documents listed here.',
            self::Completed    => 'Your request is complete. HRD has checked your payment and documents.',
            self::Declined     => 'Your request was declined.',
            self::Cancelled    => 'You cancelled this request.',
        };
    }

    /** @return list<self> */
    public static function open(): array
    {
        return [self::Pending, self::Review, self::Requirements, self::Confirmed];
    }
}
