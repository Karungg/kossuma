<?php

namespace App\Services\Payment\DTO;

use App\Enums\Payment\NormalizedPaymentStatus;

readonly class NormalizedPaymentEvent
{
    /**
     * @param  array<string, mixed>  $sanitizedPayload
     */
    public function __construct(
        public string $provider,
        public string $providerOrderId,
        public ?string $providerTransactionId,
        public NormalizedPaymentStatus $status,
        public ?int $grossAmount,
        public ?string $paymentChannelLabel,
        public ?string $paymentType,
        public string $providerStatus,
        public ?string $fraudStatus,
        public ?string $statusCode,
        public bool $isTestNotification = false,
        public array $sanitizedPayload = [],
    ) {}
}
