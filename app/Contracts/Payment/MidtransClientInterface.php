<?php

namespace App\Contracts\Payment;

interface MidtransClientInterface
{
    public function isConfigured(): bool;

    public function isProduction(): bool;

    public function getClientKey(): ?string;

    public function getSnapJsUrl(): string;

    /**
     * @param  array<string, mixed>  $payload
     * @return array{token: string, redirect_url: string}
     */
    public function createSnapTransaction(array $payload): array;

    /**
     * @return array<string, mixed>|null
     */
    public function getTransactionStatus(string $providerOrderId): ?array;

    public function cancelTransaction(string $providerOrderId): bool;

    public function expireTransaction(string $providerOrderId): bool;

    public function verifyNotificationSignature(
        string $orderId,
        string $statusCode,
        string $rawGrossAmount,
        string $signatureKey,
    ): bool;

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function sanitizePayloadForStorage(array $payload): array;
}
