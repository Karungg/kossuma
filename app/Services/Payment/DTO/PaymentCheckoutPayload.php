<?php

namespace App\Services\Payment\DTO;

use App\Enums\Payment\PaymentChannel;
use Carbon\CarbonInterface;

readonly class PaymentCheckoutPayload
{
    /**
     * @param  list<array{id: string, name: string, price: int, quantity: int}>  $items
     * @param  array{recipientName: string, phone: string, fullAddress: string, city: string, postalCode: string}  $shippingAddress
     */
    public function __construct(
        public int $orderId,
        public string $orderNumber,
        public string $providerOrderId,
        public int $grossAmount,
        public array $items,
        public string $customerName,
        public string $customerEmail,
        public string $customerPhone,
        public array $shippingAddress,
        public CarbonInterface $expiryAt,
        public string $finishUrl,
        public ?PaymentChannel $selectedChannel = null,
    ) {}
}
