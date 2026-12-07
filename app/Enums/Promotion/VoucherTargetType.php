<?php

namespace App\Enums\Promotion;

enum VoucherTargetType: string
{
    case ProductPrice = 'product_price';
    case ShippingCost = 'shipping_cost';

    public function label(): string
    {
        return match ($this) {
            self::ProductPrice => 'Potongan Belanja',
            self::ShippingCost => 'Potongan Ongkos Kirim',
        };
    }
}
