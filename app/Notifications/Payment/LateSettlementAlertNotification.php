<?php

namespace App\Notifications\Payment;

use App\Enums\Notification\NotificationCategory;
use App\Enums\Notification\NotificationLevel;
use App\Notifications\BaseAppNotification;

class LateSettlementAlertNotification extends BaseAppNotification
{
    public function __construct(
        public readonly int $orderId,
        public readonly string $orderNumber,
        public readonly ?string $providerTransactionId = null,
        public readonly ?string $reason = null,
    ) {}

    protected function title(): string
    {
        return 'Pembayaran masuk perlu tindak lanjut';
    }

    protected function message(): string
    {
        if (is_string($this->reason) && $this->reason !== '') {
            return "Pesanan {$this->orderNumber}: {$this->reason}";
        }

        return "Pembayaran Midtrans untuk pesanan {$this->orderNumber} diterima setelah pesanan berstatus dibatalkan. Segera periksa untuk aktivasi ulang atau pengembalian dana.";
    }

    protected function category(): NotificationCategory
    {
        return NotificationCategory::Order;
    }

    protected function level(): NotificationLevel
    {
        return NotificationLevel::Danger;
    }

    protected function actionUrl(): ?string
    {
        return route('admin.orders.index', ['search' => $this->orderNumber], false);
    }

    protected function actionLabel(): ?string
    {
        return 'Periksa Pesanan';
    }

    /**
     * @return array<string, mixed>
     */
    protected function meta(): array
    {
        return [
            'order_id' => $this->orderId,
            'order_number' => $this->orderNumber,
            'provider_transaction_id' => $this->providerTransactionId,
        ];
    }
}
