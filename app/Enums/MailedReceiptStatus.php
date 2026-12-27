<?php

namespace App\Enums;

/** Where a mailed receipt is. It moves one step at a time, in this order; declining is possible until it is delivered. */
enum MailedReceiptStatus: string
{
    case Checking = 'checking';
    case Verified = 'verified';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Declined = 'declined';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Checking  => 'Payment Verification',
            self::Verified  => 'Payment Verified',
            self::Preparing => 'Preparing',
            self::Ready     => 'Ready for Shipment',
            self::Shipped   => 'Shipped',
            self::Delivered => 'Delivered',
            self::Declined  => 'Declined',
            self::Cancelled => 'Cancelled',
        };
    }

    /** The step names are the office's; this is what the participant reads. */
    public function message(): string
    {
        return match ($this) {
            self::Checking  => 'We received your request and will check your courier fee payment.',
            self::Verified  => 'Your courier fee payment is confirmed.',
            self::Preparing => 'We are preparing your official receipt for mailing.',
            self::Ready     => 'Your official receipt is ready for the courier.',
            self::Shipped   => 'Your official receipt is with the courier.',
            self::Delivered => 'Your official receipt has been delivered.',
            self::Declined  => 'Your request to have your official receipt mailed was declined.',
            self::Cancelled => 'You cancelled your request to have your official receipt mailed.',
        };
    }

    public function next(): ?self
    {
        return match ($this) {
            self::Checking  => self::Verified,
            self::Verified  => self::Preparing,
            self::Preparing => self::Ready,
            self::Ready     => self::Shipped,
            self::Shipped   => self::Delivered,
            default         => null,
        };
    }

    /** @return list<self> */
    public static function open(): array
    {
        return array_values(array_filter(self::cases(), fn (self $status): bool => $status->next() !== null));
    }
}
