<?php

namespace App\Services\Payment\Drivers;

use App\Contracts\Payment\PaymentGatewayInterface;
use App\Enums\Payment\NormalizedPaymentStatus;
use App\Enums\Payment\PaymentChannel;
use App\Enums\Payment\PaymentDisplayMode;
use App\Exceptions\Payment\PaymentGatewayException;
use App\Services\Payment\DTO\NormalizedPaymentEvent;
use App\Services\Payment\DTO\PaymentCheckoutPayload;
use App\Services\Payment\DTO\PaymentSessionResult;
use App\Services\Payment\DTO\WebhookVerificationResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MidtransGateway implements PaymentGatewayInterface
{
    private const string SANDBOX_SNAP_BASE_URL = 'https://app.sandbox.midtrans.com';

    private const string PRODUCTION_SNAP_BASE_URL = 'https://app.midtrans.com';

    private const string SANDBOX_CORE_API_BASE_URL = 'https://api.sandbox.midtrans.com';

    private const string PRODUCTION_CORE_API_BASE_URL = 'https://api.midtrans.com';

    public function key(): string
    {
        return 'midtrans';
    }

    public function displayName(): string
    {
        return 'Midtrans';
    }

    public function displayMode(): PaymentDisplayMode
    {
        return PaymentDisplayMode::Popup;
    }

    public function supportedChannels(): array
    {
        $configured = $this->getConfiguredEnabledPayments();

        if ($configured === []) {
            return PaymentChannel::cases();
        }

        $supported = [];

        foreach (PaymentChannel::cases() as $channel) {
            $providerCode = $this->mapChannelToMidtransMethod($channel);

            if (in_array($providerCode, $configured, true)) {
                $supported[] = $channel;
            }
        }

        return $supported;
    }

    public function isConfigured(): bool
    {
        $serverKey = $this->getServerKey();
        $clientKey = $this->getClientKey();

        return $serverKey !== null && $serverKey !== '' && $clientKey !== null && $clientKey !== '';
    }

    public function isProduction(): bool
    {
        return filter_var(config('payment.drivers.midtrans.is_production', false), FILTER_VALIDATE_BOOL);
    }

    public function frontendConfig(): array
    {
        return [
            'driver' => $this->key(),
            'label' => $this->displayName(),
            'displayMode' => $this->displayMode()->value,
            'configured' => $this->isConfigured(),
            'isProduction' => $this->isProduction(),
            'isSimulated' => false,
            'clientKey' => $this->getClientKey(),
            'scriptUrl' => $this->getSnapJsUrl(),
        ];
    }

    public function createPaymentSession(PaymentCheckoutPayload $payload): PaymentSessionResult
    {
        $serverKey = $this->requireValidServerKey();
        $endpoint = $this->getSnapBaseUrl().'/snap/v1/transactions';
        $snapPayload = $this->buildSnapPayload($payload);

        try {
            $response = $this->buildRequest($serverKey)->post($endpoint, $snapPayload);
        } catch (ConnectionException $exception) {
            Log::warning('Midtrans Snap request timed out or failed to connect.', [
                'order_id' => $payload->providerOrderId,
                'environment' => $this->environmentLabel(),
                'reason' => $exception->getMessage(),
            ]);

            throw new PaymentGatewayException(
                'Koneksi ke layanan pembayaran sedang lambat atau terputus. Silakan coba muat ulang pembayaran.',
                null,
                $exception,
            );
        }

        if (! $response->successful()) {
            $errorMessages = $this->extractErrorMessage($response, 'Midtrans rejected the Snap transaction request.');

            Log::warning('Midtrans Snap transaction creation failed.', array_filter([
                'order_id' => $payload->providerOrderId,
                'status' => $response->status(),
                'error' => $errorMessages,
                'hint' => $this->resolveDiagnosticHint($response->status()),
                'environment' => $this->environmentLabel(),
            ], static fn (mixed $value): bool => $value !== null));

            throw new PaymentGatewayException(
                'Layanan pembayaran belum dapat menyiapkan transaksi saat ini. Silakan coba lagi beberapa saat.',
                $response->status(),
            );
        }

        $data = $response->json();
        $token = is_array($data) && is_string($data['token'] ?? null) ? trim($data['token']) : '';
        $redirectUrl = is_array($data) && is_string($data['redirect_url'] ?? null) ? trim($data['redirect_url']) : '';

        if ($token === '' || $redirectUrl === '') {
            Log::warning('Midtrans Snap returned incomplete payload.', [
                'order_id' => $payload->providerOrderId,
                'environment' => $this->environmentLabel(),
            ]);

            throw new PaymentGatewayException(
                'Respons layanan pembayaran tidak lengkap. Silakan coba muat ulang pembayaran.',
                $response->status(),
            );
        }

        return new PaymentSessionResult(
            provider: $this->key(),
            displayMode: $this->displayMode(),
            providerOrderId: $payload->providerOrderId,
            providerTransactionId: null,
            clientToken: $token,
            redirectUrl: $redirectUrl,
        );
    }

    public function getPaymentStatus(string $providerOrderId): ?NormalizedPaymentEvent
    {
        $serverKey = $this->requireValidServerKey();
        $encodedId = rawurlencode($providerOrderId);
        $endpoint = $this->getCoreApiBaseUrl()."/v2/{$encodedId}/status";

        try {
            $response = $this->buildRequest($serverKey)->get($endpoint);
        } catch (ConnectionException $exception) {
            Log::warning('Midtrans status check timed out or failed to connect.', [
                'provider_order_id' => $providerOrderId,
                'environment' => $this->environmentLabel(),
                'reason' => $exception->getMessage(),
            ]);

            throw new PaymentGatewayException(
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

            throw new PaymentGatewayException(
                'Status pembayaran tidak dapat dibaca saat ini.',
                $response->status(),
            );
        }

        if ((string) ($data['status_code'] ?? '') === '404') {
            return null;
        }

        if (! $response->successful()) {
            Log::warning('Midtrans status check returned non-success response.', array_filter([
                'provider_order_id' => $providerOrderId,
                'status' => $response->status(),
                'status_code' => $data['status_code'] ?? null,
                'error' => $this->extractErrorMessage($response, 'Midtrans rejected the transaction status request.'),
                'hint' => $this->resolveDiagnosticHint($response->status()),
                'environment' => $this->environmentLabel(),
            ], static fn (mixed $value): bool => $value !== null));

            throw new PaymentGatewayException(
                'Gagal memeriksa status pembayaran saat ini. Silakan coba lagi.',
                $response->status(),
            );
        }

        /** @var array<string, mixed> $data */
        return $this->normalizePayload($data, $providerOrderId);
    }

    public function cancelPayment(string $providerOrderId): bool
    {
        return $this->postCoreAction($providerOrderId, 'cancel');
    }

    public function expirePayment(string $providerOrderId): bool
    {
        return $this->postCoreAction($providerOrderId, 'expire');
    }

    public function parseAndVerifyWebhook(array $headers, string $rawBody, array $payload): WebhookVerificationResult
    {
        $providerOrderId = is_string($payload['order_id'] ?? null) ? trim($payload['order_id']) : '';
        $statusCode = is_string($payload['status_code'] ?? null) || is_int($payload['status_code'] ?? null)
            ? (string) $payload['status_code']
            : '';
        $rawGrossAmount = is_string($payload['gross_amount'] ?? null) || is_numeric($payload['gross_amount'] ?? null)
            ? (string) $payload['gross_amount']
            : '';
        $signatureKey = is_string($payload['signature_key'] ?? null) ? trim($payload['signature_key']) : '';
        $transactionId = is_string($payload['transaction_id'] ?? null) ? trim($payload['transaction_id']) : null;
        $transactionStatus = is_string($payload['transaction_status'] ?? null)
            ? strtolower(trim($payload['transaction_status']))
            : null;
        $fraudStatus = is_string($payload['fraud_status'] ?? null)
            ? strtolower(trim($payload['fraud_status']))
            : null;

        $sanitizedPayload = $this->sanitizePayloadForStorage($payload);
        $signatureValid = $this->verifyNotificationSignature(
            $providerOrderId,
            $statusCode,
            $rawGrossAmount,
            $signatureKey,
        );

        if (! $signatureValid) {
            return new WebhookVerificationResult(
                signatureValid: false,
                event: null,
                providerOrderId: $providerOrderId !== '' ? $providerOrderId : null,
                providerTransactionId: $transactionId,
                transactionStatus: $transactionStatus,
                fraudStatus: $fraudStatus,
                statusCode: $statusCode !== '' ? $statusCode : null,
                sanitizedPayload: $sanitizedPayload,
            );
        }

        $event = $this->normalizePayload($payload, $providerOrderId);

        return new WebhookVerificationResult(
            signatureValid: true,
            event: $event,
            providerOrderId: $providerOrderId !== '' ? $providerOrderId : null,
            providerTransactionId: $transactionId,
            transactionStatus: $transactionStatus,
            fraudStatus: $fraudStatus,
            statusCode: $statusCode !== '' ? $statusCode : null,
            sanitizedPayload: $sanitizedPayload,
        );
    }

    public function verifyNotificationSignature(
        string $orderId,
        string $statusCode,
        string $rawGrossAmount,
        string $signatureKey,
    ): bool {
        $verificationKey = $this->getSignatureVerificationKey();

        if (
            $verificationKey === null
            || $verificationKey === ''
            || $orderId === ''
            || $statusCode === ''
            || $rawGrossAmount === ''
            || $signatureKey === ''
        ) {
            return false;
        }

        $expected = hash('sha512', $orderId.$statusCode.$rawGrossAmount.$verificationKey);

        return hash_equals($expected, $signatureKey);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSnapPayload(PaymentCheckoutPayload $payload): array
    {
        $itemDetails = array_map(
            static fn (array $item): array => [
                'id' => $item['id'],
                'price' => $item['price'],
                'quantity' => $item['quantity'],
                'name' => Str::limit($item['name'], 47, '...'),
            ],
            $payload->items,
        );

        // Mathematical guarantee: sum(price * qty) === gross_amount to prevent Midtrans HTTP 400.
        $itemsSum = array_reduce(
            $itemDetails,
            static fn (int $carry, array $row): int => $carry + ($row['price'] * $row['quantity']),
            0,
        );

        if ($itemsSum !== $payload->grossAmount) {
            $itemDetails = [[
                'id' => $payload->orderNumber,
                'price' => $payload->grossAmount,
                'quantity' => 1,
                'name' => Str::limit("Pesanan {$payload->orderNumber}", 47, '...'),
            ]];
        }

        $nowJakarta = now('Asia/Jakarta');
        $remainingMinutes = max(15, (int) ceil($nowJakarta->diffInSeconds($payload->expiryAt, false) / 60));

        $snapPayload = [
            'transaction_details' => [
                'order_id' => $payload->providerOrderId,
                'gross_amount' => $payload->grossAmount,
            ],
            'item_details' => $itemDetails,
            'customer_details' => [
                'first_name' => Str::limit($payload->customerName, 45, ''),
                'email' => $payload->customerEmail,
                'phone' => Str::limit($payload->customerPhone, 20, ''),
                'shipping_address' => [
                    'first_name' => Str::limit($payload->shippingAddress['recipientName'], 45, ''),
                    'phone' => Str::limit($payload->shippingAddress['phone'], 20, ''),
                    'address' => Str::limit($payload->shippingAddress['fullAddress'], 190, ''),
                    'city' => Str::limit($payload->shippingAddress['city'], 50, ''),
                    'postal_code' => Str::limit($payload->shippingAddress['postalCode'], 10, ''),
                    'country_code' => 'IDN',
                ],
            ],
            'expiry' => [
                'start_time' => $nowJakarta->format('Y-m-d H:i:s O'),
                'unit' => 'minutes',
                'duration' => $remainingMinutes,
            ],
            'callbacks' => [
                'finish' => $payload->finishUrl,
            ],
        ];

        $selectedMethodCode = $payload->selectedChannel instanceof PaymentChannel
            ? $this->mapChannelToMidtransMethod($payload->selectedChannel)
            : null;
        $normalizedEnabled = $selectedMethodCode !== null
            ? [$selectedMethodCode]
            : $this->getConfiguredEnabledPayments();

        if ($normalizedEnabled !== []) {
            $snapPayload['enabled_payments'] = $normalizedEnabled;
        }

        if ($normalizedEnabled === [] || in_array('credit_card', $normalizedEnabled, true)) {
            $snapPayload['credit_card'] = ['secure' => true];
        }

        return $snapPayload;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function normalizePayload(array $payload, string $fallbackOrderId): NormalizedPaymentEvent
    {
        $providerOrderId = is_string($payload['order_id'] ?? null) && trim($payload['order_id']) !== ''
            ? trim($payload['order_id'])
            : $fallbackOrderId;
        $transactionId = is_string($payload['transaction_id'] ?? null) && trim($payload['transaction_id']) !== ''
            ? trim($payload['transaction_id'])
            : null;
        $transactionStatus = is_string($payload['transaction_status'] ?? null)
            ? strtolower(trim($payload['transaction_status']))
            : '';
        $fraudStatus = is_string($payload['fraud_status'] ?? null)
            ? strtolower(trim($payload['fraud_status']))
            : null;
        $paymentType = is_string($payload['payment_type'] ?? null) && trim($payload['payment_type']) !== ''
            ? trim($payload['payment_type'])
            : null;
        $statusCode = is_string($payload['status_code'] ?? null) || is_int($payload['status_code'] ?? null)
            ? (string) $payload['status_code']
            : null;
        $rawGrossAmount = is_string($payload['gross_amount'] ?? null) || is_numeric($payload['gross_amount'] ?? null)
            ? (string) $payload['gross_amount']
            : null;

        return new NormalizedPaymentEvent(
            provider: $this->key(),
            providerOrderId: $providerOrderId,
            providerTransactionId: $transactionId,
            status: $this->mapTransactionStatus($transactionStatus, $fraudStatus),
            grossAmount: $rawGrossAmount !== null ? (int) round((float) $rawGrossAmount) : null,
            paymentChannelLabel: $this->formatPaymentChannel($paymentType, $payload),
            paymentType: $paymentType,
            providerStatus: $transactionStatus,
            fraudStatus: $fraudStatus,
            statusCode: $statusCode,
            isTestNotification: str_starts_with($providerOrderId, 'payment_notif_test_'),
            sanitizedPayload: $this->sanitizePayloadForStorage($payload),
        );
    }

    private function mapTransactionStatus(string $transactionStatus, ?string $fraudStatus): NormalizedPaymentStatus
    {
        return match ($transactionStatus) {
            'settlement' => NormalizedPaymentStatus::Paid,
            'capture' => match ($fraudStatus) {
                'challenge' => NormalizedPaymentStatus::Challenge,
                'deny' => NormalizedPaymentStatus::Failed,
                default => NormalizedPaymentStatus::Paid,
            },
            'pending' => NormalizedPaymentStatus::Pending,
            'expire' => NormalizedPaymentStatus::Expired,
            'cancel' => NormalizedPaymentStatus::Cancelled,
            'deny', 'failure' => NormalizedPaymentStatus::Failed,
            'refund' => NormalizedPaymentStatus::Refunded,
            'partial_refund' => NormalizedPaymentStatus::PartialRefunded,
            default => NormalizedPaymentStatus::Unknown,
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function formatPaymentChannel(?string $paymentType, array $payload): ?string
    {
        if ($paymentType === null || $paymentType === '') {
            return null;
        }

        if ($paymentType === 'bank_transfer') {
            $vaNumbers = $payload['va_numbers'] ?? null;

            if (is_array($vaNumbers) && isset($vaNumbers[0]['bank']) && is_string($vaNumbers[0]['bank'])) {
                $bank = strtoupper(trim($vaNumbers[0]['bank']));

                return "Virtual Account {$bank}";
            }

            if (isset($payload['permata_va_number'])) {
                return 'Virtual Account Permata';
            }

            return 'Transfer Virtual Account';
        }

        return match ($paymentType) {
            'qris' => 'QRIS',
            'gopay' => 'GoPay',
            'shopeepay' => 'ShopeePay',
            'echannel' => 'Mandiri Bill Payment',
            'permata' => 'Virtual Account Permata',
            'credit_card' => 'Kartu Kredit / Debit',
            'cstore' => is_string($payload['store'] ?? null)
                ? ucfirst($payload['store'])
                : 'Gerai Retail',
            'akulaku' => 'Akulaku',
            'kredivo' => 'Kredivo',
            default => ucwords(str_replace('_', ' ', $paymentType)),
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function sanitizePayloadForStorage(array $payload): array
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

            Log::warning("Midtrans Core API {$action} returned unexpected status.", array_filter([
                'provider_order_id' => $providerOrderId,
                'status' => $response->status(),
                'error' => $this->extractErrorMessage($response, "Midtrans rejected the Core API {$action} request."),
                'hint' => $this->resolveDiagnosticHint($response->status()),
                'environment' => $this->environmentLabel(),
            ], static fn (mixed $value): bool => $value !== null));

            return false;
        } catch (ConnectionException|PaymentGatewayException $exception) {
            Log::warning("Midtrans Core API {$action} failed.", [
                'provider_order_id' => $providerOrderId,
                'reason' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    private function buildRequest(string $serverKey): PendingRequest
    {
        $connectTimeout = max(3, (int) config('payment.drivers.midtrans.connect_timeout', 10));
        $timeout = max(5, (int) config('payment.drivers.midtrans.timeout', 25));

        return Http::withBasicAuth($serverKey, '')
            ->acceptJson()
            ->asJson()
            ->connectTimeout($connectTimeout)
            ->timeout($timeout);
    }

    private function extractErrorMessage(Response $response, string $fallback): string
    {
        $body = $response->json();

        if (! is_array($body)) {
            return $fallback;
        }

        if (is_array($body['error_messages'] ?? null)) {
            $messages = [];

            foreach ($body['error_messages'] as $message) {
                if (is_scalar($message)) {
                    $trimmed = trim((string) $message);

                    if ($trimmed !== '') {
                        $messages[] = $trimmed;
                    }
                }
            }

            if ($messages !== []) {
                return implode('; ', $messages);
            }
        }

        foreach (['status_message', 'error', 'message'] as $field) {
            $value = $body[$field] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return $fallback;
    }

    private function resolveDiagnosticHint(int $status): ?string
    {
        return match ($status) {
            401 => 'Server Key ditolak pada tahap autentikasi. Pastikan kunci sesuai environment (Sandbox/Production), tidak terpotong, dan belum di-revoke.',
            403 => 'Server Key dikenali tetapi kekurangan Permissions di Midtrans Dashboard (aktifkan Snap Checkout Write, Core API Read, serta Capability Cancel/Expire).',
            default => null,
        };
    }

    private function getClientKey(): ?string
    {
        $value = config('payment.drivers.midtrans.client_key');

        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function getServerKey(): ?string
    {
        $value = config('payment.drivers.midtrans.server_key');

        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function getSignatureVerificationKey(): ?string
    {
        $signatureSecretKey = config('payment.drivers.midtrans.signature_secret_key');

        if (is_string($signatureSecretKey) && trim($signatureSecretKey) !== '') {
            return trim($signatureSecretKey);
        }

        return $this->getServerKey();
    }

    private function requireValidServerKey(): string
    {
        $serverKey = $this->getServerKey();

        if ($serverKey === null || $serverKey === '') {
            throw new PaymentGatewayException(
                'Kunci server Midtrans belum dikonfigurasi. Silakan lengkapi pengaturan Midtrans terlebih dahulu.',
            );
        }

        $this->assertEnvironmentMatchesKey($serverKey);

        return $serverKey;
    }

    private function assertEnvironmentMatchesKey(string $serverKey): void
    {
        $isProduction = $this->isProduction();

        if ($isProduction && str_starts_with($serverKey, 'SB-')) {
            throw new PaymentGatewayException(
                'Konfigurasi Midtrans tidak cocok: server key sandbox terdeteksi pada mode production.',
            );
        }

        $clientKey = $this->getClientKey();

        if ($clientKey !== null && $isProduction && str_starts_with($clientKey, 'SB-')) {
            throw new PaymentGatewayException(
                'Konfigurasi Midtrans tidak cocok: client key sandbox terdeteksi pada mode production.',
            );
        }
    }

    public function formatWebhookResponse(int $httpStatus, string $result, string $message): array
    {
        return [
            'status' => $result,
            'message' => $message,
        ];
    }

    private function getSnapJsUrl(): string
    {
        return $this->getSnapBaseUrl().'/snap/snap.js';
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

    private function environmentLabel(): string
    {
        return $this->isProduction() ? 'production' : 'sandbox';
    }

    private function mapChannelToMidtransMethod(PaymentChannel $channel): string
    {
        return match ($channel) {
            PaymentChannel::Qris => 'qris',
            PaymentChannel::VaBca => 'bca_va',
            PaymentChannel::VaMandiri => 'echannel',
            PaymentChannel::VaBri => 'bri_va',
            PaymentChannel::VaBni => 'bni_va',
            PaymentChannel::VaBsi => 'bsi_va',
            PaymentChannel::VaPermata => 'permata_va',
            PaymentChannel::EmoneyDana => 'dana',
            PaymentChannel::EmoneyOvo => 'ovo',
            PaymentChannel::EmoneyShopeepay => 'shopeepay',
        };
    }

    /**
     * @return list<string>
     */
    private function getConfiguredEnabledPayments(): array
    {
        $enabledPayments = config('payment.drivers.midtrans.enabled_payments', []);

        if (! is_array($enabledPayments)) {
            return [];
        }

        $normalized = [];

        foreach ($enabledPayments as $channel) {
            if (is_scalar($channel)) {
                $trimmed = strtolower(trim((string) $channel));

                if ($trimmed !== '') {
                    $normalized[] = $trimmed;
                }
            }
        }

        return $normalized;
    }
}
