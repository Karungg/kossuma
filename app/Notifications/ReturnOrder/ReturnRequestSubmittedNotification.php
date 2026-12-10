<?php

namespace App\Notifications\ReturnOrder;

use App\Enums\Notification\NotificationCategory;
use App\Enums\Notification\NotificationLevel;
use App\Models\ReturnOrder\ReturnRequest;
use App\Notifications\BaseAppNotification;

class ReturnRequestSubmittedNotification extends BaseAppNotification
{
    public function __construct(
        public readonly ReturnRequest $returnRequest,
        public readonly string $eventType = 'submitted',
    ) {}

    protected function title(): string
    {
        if ($this->eventType === 'shipped_back') {
            return "Barang Retur {$this->returnRequest->return_number} Dikirim Balik";
        }

        return "Pengajuan Retur Baru {$this->returnRequest->return_number}";
    }

    protected function message(): string
    {
        if ($this->eventType === 'shipped_back') {
            return "Pembeli telah mengirim balik barang melalui {$this->returnRequest->return_courier_name} (Resi: {$this->returnRequest->return_tracking_number}).";
        }

        return "Pelanggan mengajukan {$this->returnRequest->resolution_type->label()} dengan alasan: {$this->returnRequest->reason_category->label()}.";
    }

    protected function category(): NotificationCategory
    {
        return NotificationCategory::Order;
    }

    protected function level(): NotificationLevel
    {
        return NotificationLevel::Warning;
    }

    protected function actionUrl(): ?string
    {
        return route('admin.returns.show', ['returnRequest' => $this->returnRequest->id]);
    }

    protected function actionLabel(): ?string
    {
        return 'Tinjau Pengajuan Retur';
    }

    /**
     * @return array<string, mixed>
     */
    protected function meta(): array
    {
        return [
            'return_request_id' => $this->returnRequest->id,
            'return_number' => $this->returnRequest->return_number,
            'order_id' => $this->returnRequest->order_id,
            'status' => $this->returnRequest->status->value,
        ];
    }
}
