<?php

namespace App\Enums\Promotion;

enum DiscountType: string
{
    case Percentage = 'percentage';
    case FixedAmount = 'fixed_amount';

    public function label(): string
    {
        return match ($this) {
            self::Percentage => 'Persentase (%)',
            self::FixedAmount => 'Nominal Tetap (Rp)',
        };
    }
}
