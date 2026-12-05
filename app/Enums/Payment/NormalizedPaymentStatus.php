<?php

namespace App\Enums\Payment;

enum NormalizedPaymentStatus: string
{
    case Paid = 'paid';
    case Challenge = 'challenge';
    case Pending = 'pending';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
    case Failed = 'failed';
    case Refunded = 'refunded';
    case PartialRefunded = 'partial_refunded';
    case Unknown = 'unknown';
}
