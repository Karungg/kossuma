<?php

namespace App\Enums\ReturnOrder;

enum ReturnStatus: string
{
    case Requested = 'requested';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case ShippedBack = 'shipped_back';
    case Refunded = 'refunded';
    case Exchanged = 'exchanged';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Menunggu Tinjauan',
            self::Approved => 'Disetujui',
            self::Rejected => 'Ditolak',
            self::ShippedBack => 'Barang Dikirim Balik',
            self::Refunded => 'Dana Dikembalikan',
            self::Exchanged => 'Barang Pengganti Dikirim',
            self::Closed => 'Selesai & Ditutup',
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Rejected, self::Closed], true);
    }

    public function isResolved(): bool
    {
        return in_array($this, [self::Refunded, self::Exchanged, self::Closed], true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $case): string => $case->value,
            self::cases(),
        );
    }
}
