<?php

namespace App\Services\Payment\Drivers;

use App\Contracts\Payment\PaymentGatewayInterface;
use App\Enums\Payment\NormalizedPaymentStatus;
use App\Enums\Payment\PaymentDisplayMode;
use App\Exceptions\Payment\PaymentGatewayException;
use App\Services\Payment\DTO\NormalizedPaymentEvent;
use App\Services\Payment\DTO\PaymentCheckoutPayload;
use App\Services\Payment\DTO\PaymentSessionResult;
use App\Services\Payment\DTO\WebhookVerificationResult;
use Illuminate\Support\Str;

class MockPaymentGateway implements PaymentGatewayInterface
{
    public function key(): string
    {
        return 'mock';
    }

    public function displayName(): string
    {
        $label = config('payment.drivers.mock.label', 'Simulasi Pembayaran Lokal');

        return is_string($label) && trim($label) !== '' ? trim($label) : 'Simulasi Pembayaran Lokal';
    }

    public function displayMode(): PaymentDisplayMode
    {
        return PaymentDisplayMode::Simulated;
    }

    public function supportedChannels(): array
    {
        return [];
    }

    public function isConfigured(): bool
    {
        return ! app()->isProduction();
    }

    public function isProduction(): bool
    {
        return false;
    }

    public function frontendConfig(): array
    {
        return [
            'driver' => $this->key(),
            'label' => $this->displayName(),
            'displayMode' => $this->displayMode()->value,
            'configured' => $this->isConfigured(),
            'isProduction' => false,
            'isSimulated' => true,
            'clientKey' => null,
            'scriptUrl' => null,
        ];
    }

    public function createPaymentSession(PaymentCheckoutPayload $payload): PaymentSessionResult
    {
        $this->assertNonProduction();

        return new PaymentSessionResult(
            provider: $this->key(),
            displayMode: $this->displayMode(),
            providerOrderId: $payload->providerOrderId,
            providerTransactionId: 'mock-tx-'.Str::lower(Str::random(10)),
            clientToken: null,
            redirectUrl: null,
            metadata: [
                'simulated' => true,
                'gross_amount' => $payload->grossAmount,
            ],
        );
    }

    public function getPaymentStatus(string $providerOrderId): ?NormalizedPaymentEvent
    {
        $this->assertNonProduction();

        return null;
    }

    public function cancelPayment(string $providerOrderId): bool
    {
        $this->assertNonProduction();

        return trim($providerOrderId) !== '';
    }

    public function expirePayment(string $providerOrderId): bool
    {
        $this->assertNonProduction();

        return trim($providerOrderId) !== '';
    }

    /**
     * @return array{order_id: string, transaction_id: string, gross_amount: int, outcome: string, payment_type: string, status_code: string, signature: string}
     */
    public function buildSignedSimulationPayload(string $providerOrderId, int $grossAmount, string $outcome): array
    {
        $this->assertNonProduction();

        $normalizedOutcome = strtolower(trim($outcome));
        $statusCode = match ($normalizedOutcome) {
            'paid' => '200',
            'pending' => '201',
            default => '202',
        };

        return [
            'order_id' => $providerOrderId,
            'transaction_id' => 'mock-tx-'.Str::lower(Str::random(12)),
            'gross_amount' => $grossAmount,
            'outcome' => $normalizedOutcome,
            'payment_type' => 'mock_qris',
            'status_code' => $statusCode,
            'signature' => $this->computeSignature($providerOrderId, $grossAmount, $normalizedOutcome),
        ];
    }

    public function parseAndVerifyWebhook(array $headers, string $rawBody, array $payload): WebhookVerificationResult
    {
        $this->assertNonProduction();

        $providerOrderId = is_string($payload['order_id'] ?? null) ? trim($payload['order_id']) : '';
        $grossAmount = is_numeric($payload['gross_amount'] ?? null) ? (int) round((float) $payload['gross_amount']) : 0;
        $outcome = is_string($payload['outcome'] ?? null) ? strtolower(trim($payload['outcome'])) : '';
        $signature = is_string($payload['signature'] ?? null) ? trim($payload['signature']) : '';
        $transactionId = is_string($payload['transaction_id'] ?? null) && trim($payload['transaction_id']) !== ''
            ? trim($payload['transaction_id'])
            : 'mock-tx-'.Str::lower(Str::random(10));
        $paymentType = is_string($payload['payment_type'] ?? null) && trim($payload['payment_type']) !== ''
            ? trim($payload['payment_type'])
            : 'mock_qris';
        $statusCode = is_string($payload['status_code'] ?? null) || is_int($payload['status_code'] ?? null)
            ? (string) $payload['status_code']
            : null;

        $sanitizedPayload = [
            'order_id' => $providerOrderId !== '' ? $providerOrderId : null,
            'transaction_id' => $transactionId,
            'gross_amount' => $grossAmount,
            'outcome' => $outcome !== '' ? $outcome : null,
            'payment_type' => $paymentType,
            'status_code' => $statusCode,
        ];

        $signatureValid = $providerOrderId !== ''
            && $outcome !== ''
            && $signature !== ''
            && hash_equals($this->computeSignature($providerOrderId, $grossAmount, $outcome), $signature);

        if (! $signatureValid) {
            return new WebhookVerificationResult(
                signatureValid: false,
                event: null,
                providerOrderId: $providerOrderId !== '' ? $providerOrderId : null,
                providerTransactionId: $transactionId,
                transactionStatus: $outcome !== '' ? $outcome : null,
                fraudStatus: null,
                statusCode: $statusCode,
                sanitizedPayload: $sanitizedPayload,
            );
        }

        $status = match ($outcome) {
            'paid' => NormalizedPaymentStatus::Paid,
            'pending' => NormalizedPaymentStatus::Pending,
            'expired' => NormalizedPaymentStatus::Expired,
            'cancelled' => NormalizedPaymentStatus::Cancelled,
            'failed' => NormalizedPaymentStatus::Failed,
            default => NormalizedPaymentStatus::Unknown,
        };

        $event = new NormalizedPaymentEvent(
            provider: $this->key(),
            providerOrderId: $providerOrderId,
            providerTransactionId: $transactionId,
            status: $status,
            grossAmount: $grossAmount > 0 ? $grossAmount : null,
            paymentChannelLabel: $this->displayName(),
            paymentType: $paymentType,
            providerStatus: $outcome,
            fraudStatus: null,
            statusCode: $statusCode,
            isTestNotification: false,
            sanitizedPayload: $sanitizedPayload,
        );

        return new WebhookVerificationResult(
            signatureValid: true,
            event: $event,
            providerOrderId: $providerOrderId,
            providerTransactionId: $transactionId,
            transactionStatus: $outcome,
            fraudStatus: null,
            statusCode: $statusCode,
            sanitizedPayload: $sanitizedPayload,
        );
    }

    public function formatWebhookResponse(int $httpStatus, string $result, string $message): array
    {
        return [
            'status' => $result,
            'message' => $message,
        ];
    }

    private function assertNonProduction(): void
    {
        if (app()->isProduction()) {
            throw new PaymentGatewayException(
                'Driver simulasi pembayaran tidak diizinkan pada lingkungan production.',
                403,
            );
        }
    }

    private function computeSignature(string $providerOrderId, int $grossAmount, string $outcome): string
    {
        $appKey = (string) config('app.key', 'kossuma-mock-payment');

        return hash_hmac('sha256', "{$providerOrderId}|{$grossAmount}|{$outcome}", $appKey);
    }
}
