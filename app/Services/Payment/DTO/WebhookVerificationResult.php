<?php

namespace App\Services\Payment\DTO;

readonly class WebhookVerificationResult
{
    /**
     * @param  array<string, mixed>  $sanitizedPayload
     */
    public function __construct(
        public bool $signatureValid,
        public ?NormalizedPaymentEvent $event,
        public ?string $providerOrderId,
        public ?string $providerTransactionId,
        public ?string $transactionStatus,
        public ?string $fraudStatus,
        public ?string $statusCode,
        public array $sanitizedPayload = [],
        public bool $isReplay = false,
        public ?int $httpStatusOverride = null,
    ) {}
}
