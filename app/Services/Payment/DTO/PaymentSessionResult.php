<?php

namespace App\Services\Payment\DTO;

use App\Enums\Payment\PaymentDisplayMode;

readonly class PaymentSessionResult
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public string $provider,
        public PaymentDisplayMode $displayMode,
        public string $providerOrderId,
        public ?string $providerTransactionId = null,
        public ?string $clientToken = null,
        public ?string $redirectUrl = null,
        public array $metadata = [],
    ) {}
}
