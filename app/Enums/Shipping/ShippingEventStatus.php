<?php

namespace App\Enums\Shipping;

enum ShippingEventStatus: string
{
    case Booked = 'booked';
    case DriverAssigned = 'driver_assigned';
    case PickedUp = 'picked_up';
    case InTransit = 'in_transit';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Booked => 'Kurir berhasil dipesan',
            self::DriverAssigned => 'Kurir sedang menuju lokasi penjemputan',
            self::PickedUp => 'Paket telah dijemput kurir',
            self::InTransit => 'Paket dalam perjalanan ke alamat tujuan',
            self::Delivered => 'Paket telah tiba di alamat tujuan',
            self::Cancelled => 'Pengiriman dibatalkan oleh ekspedisi',
        };
    }

    public function defaultDescription(): string
    {
        return match ($this) {
            self::Booked => 'Permintaan penjemputan telah diteruskan ke mitra ekspedisi.',
            self::DriverAssigned => 'Mitra kurir telah ditugaskan untuk menjemput paket di gerai Kossuma.',
            self::PickedUp => 'Paket sudah diserahkan kepada kurir dan mulai dikirim.',
            self::InTransit => 'Kurir sedang mengantarkan paket menuju lokasi penerima.',
            self::Delivered => 'Paket telah diterima di alamat tujuan. Silakan konfirmasi pesanan selesai.',
            self::Cancelled => 'Pemesanan kurir dibatalkan. Tim Kossuma akan menjadwalkan ulang pengiriman.',
        };
    }
}
