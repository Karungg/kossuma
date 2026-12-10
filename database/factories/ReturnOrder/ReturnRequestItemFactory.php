<?php

namespace Database\Factories\ReturnOrder;

use App\Models\Order\OrderItem;
use App\Models\Product\Product;
use App\Models\ReturnOrder\ReturnRequest;
use App\Models\ReturnOrder\ReturnRequestItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReturnRequestItem>
 */
class ReturnRequestItemFactory extends Factory
{
    protected $model = ReturnRequestItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $unitPrice = 35000;
        $quantity = 1;

        return [
            'return_request_id' => ReturnRequest::factory(),
            'order_item_id' => OrderItem::factory(),
            'product_id' => Product::factory(),
            'product_name' => 'Risol Mayo Smoked Beef',
            'unit_price' => $unitPrice,
            'quantity' => $quantity,
            'subtotal' => $unitPrice * $quantity,
        ];
    }
}
