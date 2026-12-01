<?php

namespace App\Console\Commands;

use App\Contracts\Payment\CheckoutServiceInterface;
use Illuminate\Console\Command;

class ExpireUnpaidOrdersCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'orders:expire-unpaid';

    /**
     * @var string
     */
    protected $description = 'Memeriksa dan membatalkan pesanan yang melewati batas waktu pembayaran serta mengembalikan stok produk';

    public function handle(CheckoutServiceInterface $checkoutService): int
    {
        $expiredCount = $checkoutService->expireOverdueOrders();

        $this->info("Berhasil memproses {$expiredCount} pesanan yang kedaluwarsa.");

        return self::SUCCESS;
    }
}
