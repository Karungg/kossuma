<?php

namespace Database\Factories\ReturnOrder;

use App\Enums\ReturnOrder\ReturnReasonCategory;
use App\Enums\ReturnOrder\ReturnResolutionType;
use App\Enums\ReturnOrder\ReturnStatus;
use App\Models\Order\Order;
use App\Models\ReturnOrder\ReturnRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReturnRequest>
 */
class ReturnRequestFactory extends Factory
{
    protected $model = ReturnRequest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'return_number' => 'RET/'.now()->format('Ymd').'/'.str_pad((string) fake()->unique()->numberBetween(1, 9999), 4, '0', STR_PAD_LEFT),
            'order_id' => Order::factory(),
            'user_id' => User::factory(),
            'reason_category' => ReturnReasonCategory::Damaged,
            'resolution_type' => ReturnResolutionType::Refund,
            'status' => ReturnStatus::Requested,
            'customer_description' => 'Kemasan produk bocor dan rusak saat diterima.',
            'evidence_files' => [
                [
                    'path' => '/storage/returns/sample-evidence.webp',
                    'original_name' => 'bukti-kerusakan.jpg',
                    'mime_type' => 'image/webp',
                    'type' => 'image',
                ],
            ],
            'admin_decision_notes' => null,
            'resolved_by' => null,
            'refund_amount' => 35000,
            'requires_return_shipment' => true,
            'return_courier_name' => null,
            'return_tracking_number' => null,
            'exchange_courier_name' => null,
            'exchange_tracking_number' => null,
            'approved_at' => null,
            'shipped_back_at' => null,
            'resolved_at' => null,
        ];
    }

    public function approved(bool $requiresShipment = true): static
    {
        return $this->state(fn (): array => [
            'status' => ReturnStatus::Approved,
            'requires_return_shipment' => $requiresShipment,
            'admin_decision_notes' => 'Pengajuan retur disetujui oleh Head Office Kossuma.',
            'approved_at' => now(),
        ]);
    }

    public function exchange(): static
    {
        return $this->state(fn (): array => [
            'resolution_type' => ReturnResolutionType::Exchange,
        ]);
    }
}
