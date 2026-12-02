<?php

namespace App\Enums\Payment;

enum PaymentAttemptStatus: string
{
    case CreatingPayment = 'creating_payment';
    case AwaitingPayment = 'awaiting_payment';
    case Paid = 'paid';
    case Failed = 'failed';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::CreatingPayment => 'Menyiapkan Pembayaran',
            self::AwaitingPayment => 'Menunggu Pembayaran',
            self::Paid => 'Lunas',
            self::Failed => 'Gagal Diproses',
            self::Expired => 'Kedaluwarsa',
            self::Cancelled => 'Dibatalkan',
            self::Refunded => 'Dana Dikembalikan',
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [
            self::Paid,
            self::Failed,
            self::Expired,
            self::Cancelled,
            self::Refunded,
        ], true);
    }
}
