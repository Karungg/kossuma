<?php

namespace App\Notifications\ReturnOrder;

use App\Enums\Notification\NotificationCategory;
use App\Enums\Notification\NotificationLevel;
use App\Enums\ReturnOrder\ReturnStatus;
use App\Models\ReturnOrder\ReturnRequest;
use App\Notifications\BaseAppNotification;

class ReturnRequestUpdatedNotification extends BaseAppNotification
{
    public function __construct(
        public readonly ReturnRequest $returnRequest,
    ) {}

    protected function title(): string
    {
        return "Status Retur {$this->returnRequest->return_number}: {$this->returnRequest->status->label()}";
    }

    protected function message(): string
    {
        return match ($this->returnRequest->status) {
            ReturnStatus::Approved => $this->returnRequest->requires_return_shipment
                ? 'Pengajuan retur Anda disetujui. Silakan kirim balik barang dan masukkan nomor resi pengiriman.'
                : 'Pengajuan retur Anda disetujui tanpa perlu mengirim balik barang. Tim Kossuma sedang memproses penyelesaiannya.',
            ReturnStatus::Rejected => 'Maaf, pengajuan retur Anda ditolak. '.($this->returnRequest->admin_decision_notes ?? ''),
            ReturnStatus::Refunded => 'Pengembalian dana sebesar Rp'.number_format($this->returnRequest->refund_amount, 0, ',', '.').' telah selesai diproses oleh Kossuma Bogor.',
            ReturnStatus::Exchanged => "Barang pengganti Anda telah dikirim melalui {$this->returnRequest->exchange_courier_name} (Resi: {$this->returnRequest->exchange_tracking_number}).",
            ReturnStatus::Closed => 'Kasus pengembalian barang Anda telah selesai dan ditutup.',
            default => 'Status pengajuan retur Anda telah diperbarui oleh tim Kossuma Bogor.',
        };
    }

    protected function category(): NotificationCategory
    {
        return NotificationCategory::Order;
    }

    protected function level(): NotificationLevel
    {
        return match ($this->returnRequest->status) {
            ReturnStatus::Rejected => NotificationLevel::Danger,
            ReturnStatus::Refunded, ReturnStatus::Exchanged, ReturnStatus::Closed => NotificationLevel::Success,
            default => NotificationLevel::Info,
        };
    }

    protected function actionUrl(): ?string
    {
        return route('customer.returns.index');
    }

    protected function actionLabel(): ?string
    {
        return 'Lihat Status Retur';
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
