<?php

namespace App\Enums;

enum OrderStatus: string
{
    case PendingPayment = 'pending_payment';
    case PaymentReview = 'payment_review';
    case Paid = 'paid';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case HandedOver = 'handed_over';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    /** @return list<self> */
    public function next(): array
    {
        return match ($this) {
            self::PendingPayment => [self::PaymentReview, self::Paid, self::Expired, self::Cancelled],
            self::PaymentReview => [self::Paid, self::PendingPayment, self::Cancelled],
            self::Expired => [self::Paid],
            self::Paid => [self::Preparing, self::Cancelled],
            self::Preparing => [self::Ready, self::Cancelled],
            self::Ready => [self::HandedOver],
            self::HandedOver, self::Cancelled => [],
        };
    }

    public function canBecome(self $to): bool
    {
        return in_array($to, $this->next(), true);
    }

    /** @return list<self> */
    public static function active(): array
    {
        return [self::PendingPayment, self::PaymentReview, self::Paid, self::Preparing, self::Ready];
    }
}
