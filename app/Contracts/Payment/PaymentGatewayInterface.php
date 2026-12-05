<?php

namespace App\Contracts\Payment;

use App\Enums\Payment\PaymentDisplayMode;
use App\Services\Payment\DTO\NormalizedPaymentEvent;
use App\Services\Payment\DTO\PaymentCheckoutPayload;
use App\Services\Payment\DTO\PaymentSessionResult;
use App\Services\Payment\DTO\WebhookVerificationResult;

interface PaymentGatewayInterface
{
    public function key(): string;

    public function displayName(): string;

    public function displayMode(): PaymentDisplayMode;

    public function isConfigured(): bool;

    public function isProduction(): bool;

    /**
     * Public-safe configuration exposed to frontend and Blade layout.
     *
     * @return array{driver: string, label: string, displayMode: string, configured: bool, isProduction: bool, isSimulated: bool, clientKey: ?string, scriptUrl: ?string}
     */
    public function frontendConfig(): array;

    public function createPaymentSession(PaymentCheckoutPayload $payload): PaymentSessionResult;

    public function getPaymentStatus(string $providerOrderId): ?NormalizedPaymentEvent;

    public function cancelPayment(string $providerOrderId): bool;

    public function expirePayment(string $providerOrderId): bool;

    /**
     * @param  array<string, mixed>  $headers
     * @param  array<string, mixed>  $payload
     */
    public function parseAndVerifyWebhook(array $headers, string $rawBody, array $payload): WebhookVerificationResult;
}
