<?php

namespace App\Enums;

/** Where a refund is. It moves one step at a time, in this order; declining is possible until it is paid. */
enum RefundStatus: string
{
    case Review = 'review';
    case Processing = 'processing';
    case Forwarded = 'forwarded';
    case Release = 'release';
    case Refunded = 'refunded';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::Review     => 'For Review',
            self::Processing => 'Processing',
            self::Forwarded  => 'Forwarded to MSD',
            self::Release    => 'For Release',
            self::Refunded   => 'Refunded',
            self::Declined   => 'Declined',
        };
    }

    /** The step names are the office's; this is what the participant reads. */
    public function message(): string
    {
        return match ($this) {
            self::Review     => 'We received your refund request and will review it.',
            self::Processing => 'Your refund request is being processed.',
            self::Forwarded  => 'Your refund request is now with the Management Services Division for payment.',
            self::Release    => 'Your refund is ready for release.',
            self::Refunded   => 'Your refund has been paid.',
            self::Declined   => 'Your refund request was declined.',
        };
    }

    public function next(): ?self
    {
        return match ($this) {
            self::Review     => self::Processing,
            self::Processing => self::Forwarded,
            self::Forwarded  => self::Release,
            self::Release    => self::Refunded,
            default          => null,
        };
    }

    /** @return list<self> */
    public static function open(): array
    {
        return array_values(array_filter(self::cases(), fn (self $status): bool => $status->next() !== null));
    }
}
