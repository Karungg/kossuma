<?php

namespace App\Services\Payment;

use App\Contracts\Payment\MidtransClientInterface;
use App\Exceptions\Payment\MidtransApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MidtransClient implements MidtransClientInterface
{
    private const string SANDBOX_SNAP_BASE_URL = 'https://app.sandbox.midtrans.com';

    private const string PRODUCTION_SNAP_BASE_URL = 'https://app.midtrans.com';

    private const string SANDBOX_CORE_API_BASE_URL = 'https://api.sandbox.midtrans.com';

    private const string PRODUCTION_CORE_API_BASE_URL = 'https://api.midtrans.com';

    public function isConfigured(): bool
    {
        $serverKey = $this->getServerKey();
        $clientKey = $this->getClientKey();

        return $serverKey !== null && $serverKey !== '' && $clientKey !== null && $clientKey !== '';
    }

    public function isProduction(): bool
    {
        return (bool) config('services.midtrans.is_production', false);
    }

    public function getClientKey(): ?string
    {
        $value = config('services.midtrans.client_key');

        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    public function getSnapJsUrl(): string
    {
        return $this->getSnapBaseUrl().'/snap/snap.js';
    }

    public function createSnapTransaction(array $payload): array
    {
        $serverKey = $this->requireValidServerKey();
        $endpoint = $this->getSnapBaseUrl().'/snap/v1/transactions';

        try {
            $response = $this->buildRequest($serverKey)->post($endpoint, $payload);
        } catch (ConnectionException $exception) {
            Log::warning('Midtrans Snap request timed out or failed to connect.', [
                'order_id' => $payload['transaction_details']['order_id'] ?? null,
                'environment' => $this->isProduction() ? 'production' : 'sandbox',
            ]);

            throw new MidtransApiException(
                'Koneksi ke layanan pembayaran Midtrans sedang lambat atau terputus. Silakan coba muat ulang pembayaran.',
                null,
                $exception,
            );
        }

        if (! $response->successful()) {
            $body = $response->json();
            $errorMessages = is_array($body) && is_array($body['error_messages'] ?? null)
                ? implode('; ', array_map('strval', $body['error_messages']))
                : 'Midtrans rejected the Snap transaction request.';

            Log::warning('Midtrans Snap transaction creation failed.', [
                'order_id' => $payload['transaction_details']['order_id'] ?? null,
                'status' => $response->status(),
                'error' => $errorMessages,
                'environment' => $this->isProduction() ? 'production' : 'sandbox',
            ]);

            throw new MidtransApiException(
                'Layanan pembayaran belum dapat menyiapkan transaksi saat ini. Silakan coba lagi beberapa saat.',
                $response->status(),
            );
        }

        $data = $response->json();
        $token = is_array($data) && is_string($data['token'] ?? null) ? trim($data['token']) : '';
        $redirectUrl = is_array($data) && is_string($data['redirect_url'] ?? null) ? trim($data['redirect_url']) : '';

        if ($token === '' || $redirectUrl === '') {
            Log::warning('Midtrans Snap returned incomplete payload.', [
                'order_id' => $payload['transaction_details']['order_id'] ?? null,
                'environment' => $this->isProduction() ? 'production' : 'sandbox',
            ]);

            throw new MidtransApiException(
                'Respons layanan pembayaran tidak lengkap. Silakan coba muat ulang pembayaran.',
                $response->status(),
            );
        }

        return [
            'token' => $token,
            'redirect_url' => $redirectUrl,
        ];
    }

    public function getTransactionStatus(string $providerOrderId): ?array
    {
        $serverKey = $this->requireValidServerKey();
        $encodedId = rawurlencode($providerOrderId);
        $endpoint = $this->getCoreApiBaseUrl()."/v2/{$encodedId}/status";

        try {
            $response = $this->buildRequest($serverKey)->get($endpoint);
        } catch (ConnectionException $exception) {
            Log::warning('Midtrans status check timed out or failed to connect.', [
                'provider_order_id' => $providerOrderId,
                'environment' => $this->isProduction() ? 'production' : 'sandbox',
            ]);

            throw new MidtransApiException(
                'Gagal menghubungi layanan pembayaran untuk memeriksa status transaksi.',
                null,
                $exception,
            );
        }

        if ($response->status() === 404) {
            return null;
        }

        $data = $response->json();

        if (! is_array($data)) {
            if ($response->successful()) {
                return null;
            }

            throw new MidtransApiException(
                'Status pembayaran tidak dapat dibaca saat ini.',
                $response->status(),
            );
        }

        if ((string) ($data['status_code'] ?? '') === '404') {
            return null;
        }

        if (! $response->successful()) {
            Log::warning('Midtrans status check returned non-success response.', [
                'provider_order_id' => $providerOrderId,
                'status' => $response->status(),
                'status_code' => $data['status_code'] ?? null,
            ]);

            throw new MidtransApiException(
                'Gagal memeriksa status pembayaran saat ini. Silakan coba lagi.',
                $response->status(),
            );
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    public function cancelTransaction(string $providerOrderId): bool
    {
        return $this->postCoreAction($providerOrderId, 'cancel');
    }

    public function expireTransaction(string $providerOrderId): bool
    {
        return $this->postCoreAction($providerOrderId, 'expire');
    }

    public function verifyNotificationSignature(
        string $orderId,
        string $statusCode,
        string $rawGrossAmount,
        string $signatureKey,
    ): bool {
        $serverKey = $this->getServerKey();

        if (
            $serverKey === null
            || $serverKey === ''
            || $orderId === ''
            || $statusCode === ''
            || $rawGrossAmount === ''
            || $signatureKey === ''
        ) {
            return false;
        }

        $expected = hash('sha512', $orderId.$statusCode.$rawGrossAmount.$serverKey);

        return hash_equals($expected, $signatureKey);
    }

    public function sanitizePayloadForStorage(array $payload): array
    {
        $allowedKeys = [
            'order_id',
            'transaction_id',
            'transaction_status',
            'fraud_status',
            'status_code',
            'status_message',
            'payment_type',
            'gross_amount',
            'currency',
            'transaction_time',
            'settlement_time',
            'expiry_time',
            'va_numbers',
            'permata_va_number',
            'bill_key',
            'biller_code',
            'payment_code',
            'store',
            'acquirer',
            'issuer',
            'merchant_id',
            'bank',
            'channel_response_code',
            'channel_response_message',
        ];

        $sanitized = [];

        foreach ($allowedKeys as $key) {
            if (array_key_exists($key, $payload)) {
                $sanitized[$key] = $payload[$key];
            }
        }

        return $sanitized;
    }

    private function postCoreAction(string $providerOrderId, string $action): bool
    {
        $serverKey = $this->getServerKey();

        if ($serverKey === null || $serverKey === '' || trim($providerOrderId) === '') {
            return false;
        }

        try {
            $this->assertEnvironmentMatchesKey($serverKey);
            $encodedId = rawurlencode($providerOrderId);
            $endpoint = $this->getCoreApiBaseUrl()."/v2/{$encodedId}/{$action}";
            $response = $this->buildRequest($serverKey)->post($endpoint);

            if ($response->successful()) {
                return true;
            }

            if (in_array($response->status(), [404, 412], true)) {
                return false;
            }

            Log::warning("Midtrans Core API {$action} returned unexpected status.", [
                'provider_order_id' => $providerOrderId,
                'status' => $response->status(),
            ]);

            return false;
        } catch (ConnectionException|MidtransApiException $exception) {
            Log::warning("Midtrans Core API {$action} failed.", [
                'provider_order_id' => $providerOrderId,
                'reason' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    private function buildRequest(string $serverKey): PendingRequest
    {
        return Http::withBasicAuth($serverKey, '')
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(15);
    }

    private function getServerKey(): ?string
    {
        $value = config('services.midtrans.server_key');

        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function requireValidServerKey(): string
    {
        $serverKey = $this->getServerKey();

        if ($serverKey === null || $serverKey === '') {
            throw new MidtransApiException(
                'Kunci server Midtrans belum dikonfigurasi. Silakan lengkapi pengaturan Midtrans terlebih dahulu.',
            );
        }

        $this->assertEnvironmentMatchesKey($serverKey);

        return $serverKey;
    }

    private function assertEnvironmentMatchesKey(string $serverKey): void
    {
        $isProduction = $this->isProduction();

        if (! $isProduction && str_starts_with($serverKey, 'Mid-server-')) {
            throw new MidtransApiException(
                'Konfigurasi Midtrans tidak cocok: server key production terdeteksi pada mode sandbox.',
            );
        }

        if ($isProduction && str_starts_with($serverKey, 'SB-')) {
            throw new MidtransApiException(
                'Konfigurasi Midtrans tidak cocok: server key sandbox terdeteksi pada mode production.',
            );
        }

        $clientKey = $this->getClientKey();

        if ($clientKey !== null) {
            if (! $isProduction && str_starts_with($clientKey, 'Mid-client-')) {
                throw new MidtransApiException(
                    'Konfigurasi Midtrans tidak cocok: client key production terdeteksi pada mode sandbox.',
                );
            }

            if ($isProduction && str_starts_with($clientKey, 'SB-')) {
                throw new MidtransApiException(
                    'Konfigurasi Midtrans tidak cocok: client key sandbox terdeteksi pada mode production.',
                );
            }
        }
    }

    private function getSnapBaseUrl(): string
    {
        return $this->isProduction()
            ? self::PRODUCTION_SNAP_BASE_URL
            : self::SANDBOX_SNAP_BASE_URL;
    }

    private function getCoreApiBaseUrl(): string
    {
        return $this->isProduction()
            ? self::PRODUCTION_CORE_API_BASE_URL
            : self::SANDBOX_CORE_API_BASE_URL;
    }
}
