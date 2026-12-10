<?php

namespace App\Enums\ReturnOrder;

enum ReturnReasonCategory: string
{
    case Damaged = 'damaged';
    case WrongItem = 'wrong_item';
    case Incomplete = 'incomplete';
    case ExpiredOrSpoiled = 'expired_or_spoiled';
    case NotAsDescribed = 'not_as_described';

    public function label(): string
    {
        return match ($this) {
            self::Damaged => 'Barang rusak / kemasan bocor',
            self::WrongItem => 'Barang tidak sesuai pesanan',
            self::Incomplete => 'Jumlah barang kurang',
            self::ExpiredOrSpoiled => 'Barang kedaluwarsa / tidak segar',
            self::NotAsDescribed => 'Tidak sesuai deskripsi produk',
        };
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

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $case): array => [
                'value' => $case->value,
                'label' => $case->label(),
            ],
            self::cases(),
        );
    }
}
