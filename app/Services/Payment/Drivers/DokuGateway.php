<?php

declare(strict_types=1);

namespace App\Services\Payment\Drivers;

use App\Contracts\Payment\PaymentGatewayInterface;
use App\Enums\Payment\NormalizedPaymentStatus;
use App\Enums\Payment\PaymentChannel;
use App\Enums\Payment\PaymentDisplayMode;
use App\Exceptions\Payment\PaymentGatewayException;
use App\Models\Payment\PaymentAttempt;
use App\Services\Payment\Doku\DokuCheckoutClient;
use App\Services\Payment\Doku\DokuSignatureService;
use App\Services\Payment\Doku\DokuWebhookReplayGuard;
use App\Services\Payment\DTO\NormalizedPaymentEvent;
use App\Services\Payment\DTO\PaymentCheckoutPayload;
use App\Services\Payment\DTO\PaymentSessionResult;
use App\Services\Payment\DTO\WebhookVerificationResult;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class DokuGateway implements PaymentGatewayInterface
{
    public function __construct(
        private readonly DokuCheckoutClient $client,
        private readonly DokuSignatureService $signatureService,
        private readonly DokuWebhookReplayGuard $replayGuard,
    ) {}

    public function key(): string
    {
        return 'doku';
    }

    public function displayName(): string
    {
        return 'DOKU';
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
            $providerCode = $this->mapChannelToDokuMethod($channel);

            if (in_array($providerCode, $configured, true)) {
                $supported[] = $channel;
            }
        }

        return $supported;
    }

    public function isConfigured(): bool
    {
        $clientId = $this->getConfiguredString('payment.drivers.doku.client_id');
        $secretKey = $this->getConfiguredString('payment.drivers.doku.secret_key');

        return $clientId !== null && $secretKey !== null;
    }

    public function isProduction(): bool
    {
        return filter_var(config('payment.drivers.doku.is_production', false), FILTER_VALIDATE_BOOL);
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
            'clientKey' => null,
            'scriptUrl' => null,
        ];
    }

    public function createPaymentSession(PaymentCheckoutPayload $payload): PaymentSessionResult
    {
        $requestBody = $this->buildCheckoutRequestPayload($payload);
        $result = $this->client->createPayment($requestBody);
        $data = $result['data'];
        $requestId = $result['request_id'];

        $responseNode = is_array($data['response'] ?? null) ? $data['response'] : [];
        $paymentNode = is_array($responseNode['payment'] ?? null) ? $responseNode['payment'] : [];
        $orderNode = is_array($responseNode['order'] ?? null) ? $responseNode['order'] : [];

        $paymentUrl = is_string($paymentNode['url'] ?? null) ? trim($paymentNode['url']) : '';
        $tokenId = is_string($paymentNode['token_id'] ?? null) && trim($paymentNode['token_id']) !== ''
            ? trim($paymentNode['token_id'])
            : null;
        $sessionId = is_string($orderNode['session_id'] ?? null) && trim($orderNode['session_id']) !== ''
            ? trim($orderNode['session_id'])
            : null;
        $expiredDate = is_string($paymentNode['expired_date'] ?? null) && trim($paymentNode['expired_date']) !== ''
            ? trim($paymentNode['expired_date'])
            : null;

        if ($paymentUrl === '') {
            Log::warning('DOKU Checkout returned incomplete payment URL payload.', [
                'order_id' => $payload->providerOrderId,
                'request_id' => $requestId,
                'environment' => $this->environmentLabel(),
            ]);

            throw new PaymentGatewayException(
                'Respons layanan pembayaran tidak lengkap. Silakan coba muat ulang pembayaran.',
            );
        }

        $metadata = array_filter([
            'original_request_id' => $requestId,
            'session_id' => $sessionId,
            'expired_date' => $expiredDate,
        ], static fn (mixed $value): bool => $value !== null && $value !== '');

        return new PaymentSessionResult(
            provider: $this->key(),
            displayMode: $this->displayMode(),
            providerOrderId: $payload->providerOrderId,
            providerTransactionId: $requestId,
            clientToken: $tokenId,
            redirectUrl: $paymentUrl,
            metadata: $metadata,
        );
    }

    public function getPaymentStatus(string $providerOrderId): ?NormalizedPaymentEvent
    {
        $data = $this->client->checkStatus($providerOrderId);

        if ($data === null) {
            return null;
        }

        return $this->normalizeEventPayload($data, $providerOrderId);
    }

    public function cancelPayment(string $providerOrderId): bool
    {
        $trimmedOrderId = trim($providerOrderId);

        if ($trimmedOrderId === '') {
            return false;
        }

        $attempt = PaymentAttempt::query()
            ->where('provider', $this->key())
            ->where('provider_order_id', $trimmedOrderId)
            ->latest('id')
            ->first();

        $originalRequestId = $this->resolveOriginalRequestId($attempt);

        if ($originalRequestId === null) {
            return false;
        }

        try {
            return $this->client->cancelOrder($trimmedOrderId, $originalRequestId, 'Pesanan dibatalkan oleh sistem');
        } catch (PaymentGatewayException $exception) {
            Log::info('DOKU Checkout order cancellation skipped or unsupported.', [
                'provider_order_id' => $trimmedOrderId,
                'status' => $exception->statusCode,
                'environment' => $this->environmentLabel(),
            ]);

            return false;
        }
    }

    public function expirePayment(string $providerOrderId): bool
    {
        return $this->cancelPayment($providerOrderId);
    }

    public function parseAndVerifyWebhook(array $headers, string $rawBody, array $payload): WebhookVerificationResult
    {
        $requestId = $this->extractHeaderValue($headers, 'Request-Id');
        $clientId = $this->extractHeaderValue($headers, 'Client-Id');
        $requestTimestamp = $this->extractHeaderValue($headers, 'Request-Timestamp');
        $signature = $this->extractHeaderValue($headers, 'Signature');

        $eventPreview = $this->normalizeEventPayload($payload);

        if (
            $requestId === null
            || $clientId === null
            || $requestTimestamp === null
            || $signature === null
        ) {
            return new WebhookVerificationResult(
                signatureValid: false,
                event: null,
                providerOrderId: $eventPreview->providerOrderId !== '' ? $eventPreview->providerOrderId : null,
                providerTransactionId: $eventPreview->providerTransactionId,
                transactionStatus: $eventPreview->providerStatus !== '' ? $eventPreview->providerStatus : null,
                fraudStatus: null,
                statusCode: $eventPreview->statusCode,
                sanitizedPayload: $eventPreview->sanitizedPayload,
                isReplay: false,
                httpStatusOverride: 400,
            );
        }

        if ($this->replayGuard->hasProcessed($requestId, $this->key())) {
            return new WebhookVerificationResult(
                signatureValid: true,
                event: null,
                providerOrderId: $eventPreview->providerOrderId !== '' ? $eventPreview->providerOrderId : null,
                providerTransactionId: $requestId,
                transactionStatus: $eventPreview->providerStatus !== '' ? $eventPreview->providerStatus : null,
                fraudStatus: null,
                statusCode: $eventPreview->statusCode,
                sanitizedPayload: [
                    ...$eventPreview->sanitizedPayload,
                    'request_id' => $requestId,
                ],
                isReplay: true,
            );
        }

        /** @var array<string, string|array<int, string|null>|null> $typedHeaders */
        $typedHeaders = $headers;

        if (! $this->signatureService->verifyInboundNotification($typedHeaders, $rawBody)) {
            return new WebhookVerificationResult(
                signatureValid: false,
                event: null,
                providerOrderId: $eventPreview->providerOrderId !== '' ? $eventPreview->providerOrderId : null,
                providerTransactionId: $requestId,
                transactionStatus: $eventPreview->providerStatus !== '' ? $eventPreview->providerStatus : null,
                fraudStatus: null,
                statusCode: $eventPreview->statusCode,
                sanitizedPayload: [
                    ...$eventPreview->sanitizedPayload,
                    'request_id' => $requestId,
                ],
                isReplay: false,
                httpStatusOverride: 403,
            );
        }

        if (! $this->replayGuard->markProcessed($requestId, $this->key())) {
            return new WebhookVerificationResult(
                signatureValid: true,
                event: null,
                providerOrderId: $eventPreview->providerOrderId !== '' ? $eventPreview->providerOrderId : null,
                providerTransactionId: $requestId,
                transactionStatus: $eventPreview->providerStatus !== '' ? $eventPreview->providerStatus : null,
                fraudStatus: null,
                statusCode: $eventPreview->statusCode,
                sanitizedPayload: [
                    ...$eventPreview->sanitizedPayload,
                    'request_id' => $requestId,
                ],
                isReplay: true,
            );
        }

        $sanitizedPayload = [
            ...$eventPreview->sanitizedPayload,
            'request_id' => $requestId,
        ];

        $event = new NormalizedPaymentEvent(
            provider: $eventPreview->provider,
            providerOrderId: $eventPreview->providerOrderId,
            providerTransactionId: $eventPreview->providerTransactionId ?? $requestId,
            status: $eventPreview->status,
            grossAmount: $eventPreview->grossAmount,
            paymentChannelLabel: $eventPreview->paymentChannelLabel,
            paymentType: $eventPreview->paymentType,
            providerStatus: $eventPreview->providerStatus,
            fraudStatus: null,
            statusCode: $eventPreview->statusCode,
            isTestNotification: false,
            sanitizedPayload: $sanitizedPayload,
        );

        return new WebhookVerificationResult(
            signatureValid: true,
            event: $event,
            providerOrderId: $event->providerOrderId !== '' ? $event->providerOrderId : null,
            providerTransactionId: $event->providerTransactionId,
            transactionStatus: $event->providerStatus !== '' ? $event->providerStatus : null,
            fraudStatus: null,
            statusCode: $event->statusCode,
            sanitizedPayload: $sanitizedPayload,
        );
    }

    public function formatWebhookResponse(int $httpStatus, string $result, string $message): array
    {
        if ($httpStatus >= 200 && $httpStatus < 300) {
            return [
                'responseCode' => '2000000',
                'responseMessage' => 'Successful',
            ];
        }

        return [
            'status' => $result,
            'message' => $message,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildCheckoutRequestPayload(PaymentCheckoutPayload $payload): array
    {
        $dueMinutes = max(15, min(999999, (int) ceil(max(60, now()->diffInSeconds($payload->expiryAt, false)) / 60)));

        $orderData = [
            'amount' => $payload->grossAmount,
            'invoice_number' => Str::limit(trim($payload->providerOrderId), 64, ''),
            'currency' => 'IDR',
            'callback_url' => $payload->finishUrl,
            'callback_url_result' => $payload->finishUrl,
            'language' => 'ID',
            'auto_redirect' => true,
        ];

        $lineItems = $this->buildBalancedLineItems($payload);

        if ($lineItems !== null) {
            $orderData['line_items'] = $lineItems;
        }

        $paymentData = [
            'payment_due_date' => $dueMinutes,
        ];

        $selectedMethodCode = $payload->selectedChannel instanceof PaymentChannel
            ? $this->mapChannelToDokuMethod($payload->selectedChannel)
            : null;

        if ($selectedMethodCode !== null) {
            $paymentData['payment_method_types'] = [$selectedMethodCode];
        } else {
            $filteredChannels = $this->getConfiguredEnabledPayments();

            if ($filteredChannels !== []) {
                $paymentData['payment_method_types'] = $filteredChannels;
            }
        }

        $normalizedPhone = $this->normalizePhone($payload->customerPhone !== '' ? $payload->customerPhone : $payload->shippingAddress['phone']);

        $customerData = $this->pruneEmptyValues([
            'id' => 'CUST-'.$payload->orderId,
            'name' => Str::limit(trim($payload->customerName), 255, ''),
            'email' => filter_var(trim($payload->customerEmail), FILTER_VALIDATE_EMAIL) !== false
                ? Str::limit(trim($payload->customerEmail), 128, '')
                : null,
            'phone' => $normalizedPhone,
            'address' => Str::limit(trim($payload->shippingAddress['fullAddress']), 400, ''),
            'postcode' => Str::limit(trim($payload->shippingAddress['postalCode']), 16, ''),
            'city' => Str::limit(trim($payload->shippingAddress['city']), 64, ''),
            'country' => 'ID',
        ]);

        $shippingData = $this->pruneEmptyValues([
            'first_name' => Str::limit(trim($payload->shippingAddress['recipientName'] ?: $payload->customerName), 100, ''),
            'address' => Str::limit(trim($payload->shippingAddress['fullAddress']), 255, ''),
            'city' => Str::limit(trim($payload->shippingAddress['city']), 64, ''),
            'postal_code' => Str::limit(trim($payload->shippingAddress['postalCode']), 16, ''),
            'phone' => $normalizedPhone,
            'country_code' => 'IDN',
        ]);

        $requestBody = [
            'order' => $this->pruneEmptyValues($orderData),
            'payment' => $paymentData,
        ];

        if ($customerData !== []) {
            $requestBody['customer'] = $customerData;
        }

        if ($shippingData !== []) {
            $requestBody['shipping_address'] = $shippingData;
        }

        $overrideNotificationUrl = $this->resolveOverrideNotificationUrl();

        if ($overrideNotificationUrl !== null) {
            $requestBody['additional_info'] = [
                'override_notification_url' => $overrideNotificationUrl,
            ];
        }

        return $requestBody;
    }

    /**
     * @return list<array{id: string, name: string, price: int, quantity: int}>|null
     */
    private function buildBalancedLineItems(PaymentCheckoutPayload $payload): ?array
    {
        if ($payload->items === []) {
            return null;
        }

        $lineItems = [];
        $sum = 0;

        foreach ($payload->items as $item) {
            $price = (int) $item['price'];
            $quantity = (int) $item['quantity'];

            if ($price <= 0 || $quantity <= 0) {
                return null;
            }

            $sum += $price * $quantity;
            $lineItems[] = [
                'id' => Str::limit(trim($item['id']), 64, ''),
                'name' => Str::limit(trim($item['name']), 255, ''),
                'price' => $price,
                'quantity' => $quantity,
            ];
        }

        if ($sum !== $payload->grossAmount) {
            return null;
        }

        return $lineItems;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function normalizeEventPayload(array $data, ?string $fallbackOrderId = null): NormalizedPaymentEvent
    {
        $orderNode = is_array($data['order'] ?? null) ? $data['order'] : [];
        $transactionNode = is_array($data['transaction'] ?? null) ? $data['transaction'] : [];
        $channelNode = is_array($data['channel'] ?? null) ? $data['channel'] : [];
        $acquirerNode = is_array($data['acquirer'] ?? null) ? $data['acquirer'] : [];
        $serviceNode = is_array($data['service'] ?? null) ? $data['service'] : [];

        $invoiceNumber = is_string($orderNode['invoice_number'] ?? null) && trim($orderNode['invoice_number']) !== ''
            ? trim($orderNode['invoice_number'])
            : ($fallbackOrderId !== null ? trim($fallbackOrderId) : '');

        $rawAmount = $orderNode['amount'] ?? null;
        $grossAmount = is_numeric($rawAmount) ? (int) round((float) $rawAmount) : null;

        $transactionStatus = is_string($transactionNode['status'] ?? null)
            ? strtoupper(trim($transactionNode['status']))
            : '';
        $orderStatus = is_string($orderNode['status'] ?? null)
            ? strtoupper(trim($orderNode['status']))
            : '';

        $originalRequestId = is_string($transactionNode['original_request_id'] ?? null) && trim($transactionNode['original_request_id']) !== ''
            ? trim($transactionNode['original_request_id'])
            : null;

        $channelId = is_string($channelNode['id'] ?? null) && trim($channelNode['id']) !== ''
            ? strtoupper(trim($channelNode['id']))
            : null;
        $acquirerId = is_string($acquirerNode['id'] ?? null) && trim($acquirerNode['id']) !== ''
            ? strtoupper(trim($acquirerNode['id']))
            : null;
        $serviceId = is_string($serviceNode['id'] ?? null) && trim($serviceNode['id']) !== ''
            ? strtoupper(trim($serviceNode['id']))
            : null;

        $normalizedStatus = $this->mapStatus($transactionStatus, $orderStatus);
        $providerStatus = $transactionStatus !== '' ? $transactionStatus : $orderStatus;
        $channelLabel = $this->formatChannelLabel($channelId, $acquirerId, $serviceId);

        $sanitizedPayload = array_filter([
            'invoice_number' => $invoiceNumber !== '' ? $invoiceNumber : null,
            'amount' => $grossAmount,
            'order_status' => $orderStatus !== '' ? $orderStatus : null,
            'transaction_status' => $transactionStatus !== '' ? $transactionStatus : null,
            'original_request_id' => $originalRequestId,
            'service_id' => $serviceId,
            'acquirer_id' => $acquirerId,
            'channel_id' => $channelId,
        ], static fn (mixed $value): bool => $value !== null);

        return new NormalizedPaymentEvent(
            provider: $this->key(),
            providerOrderId: $invoiceNumber,
            providerTransactionId: $originalRequestId,
            status: $normalizedStatus,
            grossAmount: $grossAmount !== null && $grossAmount > 0 ? $grossAmount : null,
            paymentChannelLabel: $channelLabel,
            paymentType: $channelId !== null ? strtolower($channelId) : ($serviceId !== null ? strtolower($serviceId) : null),
            providerStatus: $providerStatus,
            fraudStatus: null,
            statusCode: null,
            isTestNotification: false,
            sanitizedPayload: $sanitizedPayload,
        );
    }

    private function mapStatus(string $transactionStatus, string $orderStatus): NormalizedPaymentStatus
    {
        if ($transactionStatus === 'SUCCESS') {
            return NormalizedPaymentStatus::Paid;
        }

        if ($transactionStatus === 'EXPIRED' || $orderStatus === 'ORDER_EXPIRED') {
            return NormalizedPaymentStatus::Expired;
        }

        if ($transactionStatus === 'CANCELLED' || $transactionStatus === 'CANCELED' || $orderStatus === 'CANCELLED') {
            return NormalizedPaymentStatus::Cancelled;
        }

        if ($transactionStatus === 'REFUNDED') {
            return NormalizedPaymentStatus::Refunded;
        }

        if (in_array($transactionStatus, ['PENDING', 'REDIRECT', 'TIMEOUT', 'FAILED'], true)) {
            return NormalizedPaymentStatus::Pending;
        }

        if (in_array($orderStatus, ['ORDER_GENERATED', 'ORDER_GENERATE', 'ORDER_RECOVERED'], true)) {
            return NormalizedPaymentStatus::Pending;
        }

        return NormalizedPaymentStatus::Unknown;
    }

    private function formatChannelLabel(?string $channelId, ?string $acquirerId, ?string $serviceId): ?string
    {
        if ($channelId === null) {
            return $serviceId !== null ? Str::headline(strtolower($serviceId)) : null;
        }

        $knownLabels = [
            'VIRTUAL_ACCOUNT_BCA' => 'BCA Virtual Account',
            'VIRTUAL_ACCOUNT_BNI' => 'BNI Virtual Account',
            'VIRTUAL_ACCOUNT_BRI' => 'BRI Virtual Account',
            'VIRTUAL_ACCOUNT_BANK_MANDIRI' => 'Mandiri Virtual Account',
            'VIRTUAL_ACCOUNT_BANK_SYARIAH_MANDIRI' => 'BSI Virtual Account',
            'VIRTUAL_ACCOUNT_BANK_PERMATA' => 'Permata Virtual Account',
            'VIRTUAL_ACCOUNT_BANK_CIMB' => 'CIMB Niaga Virtual Account',
            'VIRTUAL_ACCOUNT_BANK_DANAMON' => 'Danamon Virtual Account',
            'VIRTUAL_ACCOUNT_DOKU' => 'DOKU Virtual Account',
            'VIRTUAL_ACCOUNT_BNC' => 'BNC Virtual Account',
            'VIRTUAL_ACCOUNT_BTN' => 'BTN Virtual Account',
            'QRIS' => 'QRIS',
            'CREDIT_CARD' => 'Kartu Kredit',
            'EMONEY_OVO' => 'OVO',
            'EMONEY_DANA' => 'DANA',
            'EMONEY_SHOPEEPAY' => 'ShopeePay',
            'EMONEY_SHOPEE_PAY' => 'ShopeePay',
            'EMONEY_LINKAJA' => 'LinkAja',
            'EMONEY_DOKU' => 'DOKU e-Wallet',
            'ONLINE_TO_OFFLINE_ALFA' => 'Alfamart',
            'ONLINE_TO_OFFLINE_INDOMARET' => 'Indomaret',
        ];

        if (isset($knownLabels[$channelId])) {
            return $knownLabels[$channelId];
        }

        if ($acquirerId !== null) {
            return Str::headline(strtolower($acquirerId));
        }

        return Str::headline(strtolower($channelId));
    }

    private function resolveOriginalRequestId(?PaymentAttempt $attempt): ?string
    {
        if (! $attempt instanceof PaymentAttempt) {
            return null;
        }

        $metadata = $attempt->metadata;

        if (is_array($metadata) && is_string($metadata['original_request_id'] ?? null) && trim($metadata['original_request_id']) !== '') {
            return trim($metadata['original_request_id']);
        }

        if (is_string($attempt->provider_transaction_id) && trim($attempt->provider_transaction_id) !== '') {
            return trim($attempt->provider_transaction_id);
        }

        return null;
    }

    private function resolveOverrideNotificationUrl(): ?string
    {
        $appUrl = config('app.url');

        if (! is_string($appUrl) || ! str_starts_with(strtolower(trim($appUrl)), 'https://')) {
            return null;
        }

        $path = $this->getConfiguredString('payment.drivers.doku.notification_path') ?? '/api/webhooks/payments/doku';

        return rtrim(trim($appUrl), '/').'/'.ltrim($path, '/');
    }

    private function normalizePhone(string $phone): ?string
    {
        $digits = preg_replace('/[^0-9]/', '', $phone);

        if (! is_string($digits) || strlen($digits) < 6) {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        }

        return Str::limit($digits, 16, '');
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function pruneEmptyValues(array $values): array
    {
        return array_filter(
            $values,
            static fn (mixed $value): bool => $value !== null && $value !== '' && $value !== [],
        );
    }

    /**
     * @param  array<string, mixed>  $headers
     */
    private function extractHeaderValue(array $headers, string $headerName): ?string
    {
        $target = strtolower($headerName);

        foreach ($headers as $key => $value) {
            if (strtolower((string) $key) !== $target) {
                continue;
            }

            if (is_array($value)) {
                $first = $value[0] ?? null;

                return is_string($first) && trim($first) !== '' ? trim($first) : null;
            }

            return is_string($value) && trim($value) !== '' ? trim($value) : null;
        }

        return null;
    }

    private function getConfiguredString(string $key): ?string
    {
        $value = config($key);

        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function environmentLabel(): string
    {
        return $this->isProduction() ? 'production' : 'sandbox';
    }

    private function mapChannelToDokuMethod(PaymentChannel $channel): string
    {
        return match ($channel) {
            PaymentChannel::Qris => 'QRIS',
            PaymentChannel::VaBca => 'VIRTUAL_ACCOUNT_BCA',
            PaymentChannel::VaMandiri => 'VIRTUAL_ACCOUNT_BANK_MANDIRI',
            PaymentChannel::VaBri => 'VIRTUAL_ACCOUNT_BRI',
            PaymentChannel::VaBni => 'VIRTUAL_ACCOUNT_BNI',
            PaymentChannel::VaBsi => 'VIRTUAL_ACCOUNT_BANK_SYARIAH_MANDIRI',
            PaymentChannel::VaPermata => 'VIRTUAL_ACCOUNT_BANK_PERMATA',
            PaymentChannel::EmoneyDana => 'EMONEY_DANA',
            PaymentChannel::EmoneyOvo => 'EMONEY_OVO',
            PaymentChannel::EmoneyShopeepay => 'EMONEY_SHOPEE_PAY',
        };
    }

    /**
     * @return list<string>
     */
    private function getConfiguredEnabledPayments(): array
    {
        $enabledPayments = config('payment.drivers.doku.enabled_payments', []);

        if (! is_array($enabledPayments)) {
            return [];
        }

        return array_values(array_filter(
            array_map(
                static fn (mixed $channel): string => is_string($channel) ? strtoupper(trim($channel)) : '',
                $enabledPayments,
            ),
            static fn (string $channel): bool => $channel !== '',
        ));
    }
}
