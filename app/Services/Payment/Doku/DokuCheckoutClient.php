<?php

declare(strict_types=1);

namespace App\Services\Payment\Doku;

use App\Exceptions\Payment\PaymentGatewayException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use JsonException;

class DokuCheckoutClient
{
    private const string CREATE_PAYMENT_PATH = '/checkout/v1/payment';

    private const string CHECK_STATUS_PATH_PREFIX = '/orders/v1/status/';

    private const string CANCEL_ORDER_PATH = '/checkout/v3/cancellations';

    public function __construct(
        private readonly DokuSignatureService $signatureService,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array{data: array<string, mixed>, request_id: string}
     */
    public function createPayment(array $payload, ?string $requestId = null): array
    {
        $this->validateCreatePaymentPayload($payload);

        $url = $this->getBaseUrl().self::CREATE_PAYMENT_PATH;
        $requestTarget = $this->resolveRequestTarget($url);
        $rawBody = $this->encodePayload($payload);
        $resolvedRequestId = ($requestId !== null && trim($requestId) !== '')
            ? trim($requestId)
            : (string) Str::uuid();
        $requestTimestamp = gmdate('Y-m-d\TH:i:s\Z');

        $response = $this->sendSignedPostRequest(
            $url,
            $requestTarget,
            $rawBody,
            $resolvedRequestId,
            $requestTimestamp,
            'DOKU Checkout payment creation',
            'Koneksi ke layanan pembayaran sedang lambat atau terputus. Silakan coba muat ulang pembayaran.',
            'Layanan pembayaran belum dapat menyiapkan transaksi saat ini. Silakan coba lagi beberapa saat.',
        );

        $data = $this->decodeJsonResponse(
            $response,
            $resolvedRequestId,
            $requestTarget,
            'POST',
            $requestTimestamp,
            'Respons layanan pembayaran tidak valid. Silakan coba muat ulang pembayaran.',
        );

        $echoedRequestId = is_array($data['response'] ?? null) && is_array($data['response']['headers'] ?? null)
            ? ($data['response']['headers']['request_id'] ?? null)
            : null;

        $finalRequestId = is_string($echoedRequestId) && trim($echoedRequestId) !== ''
            ? trim($echoedRequestId)
            : $resolvedRequestId;

        return [
            'data' => $data,
            'request_id' => $finalRequestId,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function checkStatus(string $invoiceNumber): ?array
    {
        $trimmedInvoice = $this->validateInvoiceNumber($invoiceNumber);
        $url = $this->getBaseUrl().self::CHECK_STATUS_PATH_PREFIX.rawurlencode($trimmedInvoice);
        $requestTarget = $this->resolveRequestTarget($url);
        $requestId = (string) Str::uuid();
        $requestTimestamp = gmdate('Y-m-d\TH:i:s\Z');

        $headers = $this->signatureService->buildRequestHeaders(
            'GET',
            $requestTarget,
            null,
            $requestId,
            $requestTimestamp,
        );

        $response = $this->sendGetRequest($url, $headers, $requestId, $requestTarget, $requestTimestamp);

        if ($response->status() === 404) {
            return null;
        }

        if (! $response->successful()) {
            $this->logApiError(
                'DOKU Checkout status check returned non-success response.',
                $response,
                $requestId,
                $requestTarget,
                'GET',
                $requestTimestamp,
            );

            throw new PaymentGatewayException(
                'Gagal memeriksa status pembayaran saat ini. Silakan coba lagi.',
                $response->status(),
            );
        }

        return $this->decodeJsonResponse(
            $response,
            $requestId,
            $requestTarget,
            'GET',
            $requestTimestamp,
            'Status pembayaran tidak dapat dibaca saat ini.',
        );
    }

    public function cancelOrder(
        string $invoiceNumber,
        string $originalRequestId,
        string $note = 'Pesanan dibatalkan',
    ): bool {
        $trimmedInvoice = $this->validateInvoiceNumber($invoiceNumber);
        $trimmedOriginalRequestId = trim($originalRequestId);

        if ($trimmedOriginalRequestId === '' || strlen($trimmedOriginalRequestId) > 128) {
            throw new PaymentGatewayException(
                'Original Request-Id DOKU tidak valid untuk pembatalan transaksi.',
                422,
            );
        }

        $trimmedNote = trim($note);
        $payload = [
            'order' => [
                'invoice_number' => $trimmedInvoice,
            ],
            'payment' => [
                'original_request_id' => $trimmedOriginalRequestId,
            ],
            'note' => $trimmedNote !== '' ? $trimmedNote : 'Pesanan dibatalkan',
        ];

        $url = $this->getBaseUrl().self::CANCEL_ORDER_PATH;
        $requestTarget = $this->resolveRequestTarget($url);
        $rawBody = $this->encodePayload($payload);
        $requestId = (string) Str::uuid();
        $requestTimestamp = gmdate('Y-m-d\TH:i:s\Z');

        $this->sendSignedPostRequest(
            $url,
            $requestTarget,
            $rawBody,
            $requestId,
            $requestTimestamp,
            'DOKU Checkout cancel order',
            'Gagal menghubungi layanan pembayaran untuk membatalkan transaksi.',
            'Gagal membatalkan transaksi pembayaran pada layanan DOKU.',
        );

        return true;
    }

    private function sendSignedPostRequest(
        string $url,
        string $requestTarget,
        string $rawBody,
        string $requestId,
        string $requestTimestamp,
        string $operationName,
        string $connectionErrorMessage,
        string $failureMessage,
    ): Response {
        $headers = $this->signatureService->buildRequestHeaders(
            'POST',
            $requestTarget,
            $rawBody,
            $requestId,
            $requestTimestamp,
        );

        try {
            $response = $this->buildPendingRequest($headers)
                ->withBody($rawBody, 'application/json')
                ->post($url);
        } catch (ConnectionException $exception) {
            Log::warning("{$operationName} request timed out or failed to connect.", [
                'request_id' => $requestId,
                'endpoint' => $requestTarget,
                'http_method' => 'POST',
                'timestamp' => $requestTimestamp,
                'error_code' => 'CONNECTION_ERROR',
            ]);

            throw new PaymentGatewayException($connectionErrorMessage, null, $exception);
        }

        if (! $response->successful()) {
            $errorSummary = $this->extractErrorSummary($response);
            $this->logApiError("{$operationName} failed.", $response, $requestId, $requestTarget, 'POST', $requestTimestamp);

            if (
                $response->status() === 400
                && str_contains(strtoupper($errorSummary), 'PAYMENT CHANNEL IS INACTIVE')
            ) {
                throw new PaymentGatewayException(
                    'Kanal pembayaran yang dipilih belum aktif pada layanan pembayaran. Silakan pilih metode pembayaran lainnya.',
                    $response->status(),
                );
            }

            throw new PaymentGatewayException($failureMessage, $response->status());
        }

        return $response;
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function sendGetRequest(
        string $url,
        array $headers,
        string $requestId,
        string $requestTarget,
        string $requestTimestamp,
    ): Response {
        try {
            return $this->buildPendingRequest($headers)->get($url);
        } catch (ConnectionException $exception) {
            Log::warning('DOKU Checkout status check timed out or failed to connect.', [
                'request_id' => $requestId,
                'endpoint' => $requestTarget,
                'http_method' => 'GET',
                'timestamp' => $requestTimestamp,
                'error_code' => 'CONNECTION_ERROR',
            ]);

            throw new PaymentGatewayException(
                'Gagal menghubungi layanan pembayaran untuk memeriksa status transaksi.',
                null,
                $exception,
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJsonResponse(
        Response $response,
        string $requestId,
        string $requestTarget,
        string $httpMethod,
        string $requestTimestamp,
        string $errorMessage,
    ): array {
        $data = $response->json();

        if (! is_array($data)) {
            Log::warning('DOKU Checkout returned invalid JSON payload.', [
                'request_id' => $requestId,
                'endpoint' => $requestTarget,
                'http_method' => $httpMethod,
                'timestamp' => $requestTimestamp,
                'error_code' => 'INVALID_RESPONSE',
            ]);

            throw new PaymentGatewayException($errorMessage, $response->status());
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function buildPendingRequest(array $headers): PendingRequest
    {
        $connectTimeout = max(3, (int) config('payment.drivers.doku.connect_timeout', 10));
        $timeout = max(5, (int) config('payment.drivers.doku.timeout', 25));

        return Http::connectTimeout($connectTimeout)
            ->timeout($timeout)
            ->withHeaders($headers);
    }

    private function getBaseUrl(): string
    {
        $configured = config('payment.drivers.doku.base_url');

        if (! is_string($configured) || trim($configured) === '') {
            throw new PaymentGatewayException(
                'Base URL DOKU belum dikonfigurasi. Silakan lengkapi pengaturan DOKU terlebih dahulu.',
            );
        }

        return rtrim(trim($configured), '/');
    }

    private function resolveRequestTarget(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);

        if (! is_string($path) || $path === '') {
            throw new PaymentGatewayException('Endpoint DOKU tidak valid.', 422);
        }

        return $path;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function encodePayload(array $payload): string
    {
        try {
            return json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $exception) {
            throw new PaymentGatewayException(
                'Gagal menyiapkan payload transaksi DOKU.',
                422,
                $exception,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function validateCreatePaymentPayload(array $payload): void
    {
        $order = $payload['order'] ?? null;

        if (! is_array($order)) {
            throw new PaymentGatewayException('Payload pesanan DOKU tidak lengkap.', 422);
        }

        $amount = $order['amount'] ?? null;

        if (! is_int($amount) || $amount <= 0 || $amount > 999999999999) {
            throw new PaymentGatewayException('Nominal transaksi DOKU harus berupa bilangan bulat positif.', 422);
        }

        $invoiceNumber = $order['invoice_number'] ?? null;

        if (! is_string($invoiceNumber)) {
            throw new PaymentGatewayException('Nomor invoice DOKU tidak boleh kosong.', 422);
        }

        $this->validateInvoiceNumber($invoiceNumber);

        $currency = $order['currency'] ?? null;

        if ($currency !== null && (! is_string($currency) || preg_match('/^[A-Z]{3}$/', trim($currency)) !== 1)) {
            throw new PaymentGatewayException('Kode mata uang DOKU harus berformat ISO 4217 3 huruf.', 422);
        }

        $this->validateCustomerPayload($payload['customer'] ?? null);
    }

    private function validateCustomerPayload(mixed $customer): void
    {
        if ($customer === null) {
            return;
        }

        if (! is_array($customer)) {
            throw new PaymentGatewayException('Data pelanggan DOKU tidak valid.', 422);
        }

        $email = $customer['email'] ?? null;

        if ($email !== null && $email !== '' && (! is_string($email) || filter_var(trim($email), FILTER_VALIDATE_EMAIL) === false)) {
            throw new PaymentGatewayException('Format email pelanggan DOKU tidak valid.', 422);
        }

        $phone = $customer['phone'] ?? null;

        if ($phone !== null && $phone !== '' && (! is_string($phone) || preg_match('/^[0-9+\-\s()]{6,20}$/', trim($phone)) !== 1)) {
            throw new PaymentGatewayException('Format nomor telepon pelanggan DOKU tidak valid.', 422);
        }
    }

    private function validateInvoiceNumber(string $invoiceNumber): string
    {
        $trimmed = trim($invoiceNumber);

        if ($trimmed === '' || strlen($trimmed) > 64) {
            throw new PaymentGatewayException('Nomor invoice DOKU tidak valid atau melebihi 64 karakter.', 422);
        }

        return $trimmed;
    }

    private function logApiError(
        string $message,
        Response $response,
        string $requestId,
        string $endpoint,
        string $httpMethod,
        string $timestamp,
    ): void {
        Log::warning($message, [
            'request_id' => $requestId,
            'endpoint' => $endpoint,
            'http_method' => $httpMethod,
            'timestamp' => $timestamp,
            'error_code' => (string) $response->status(),
            'error_summary' => $this->extractErrorSummary($response),
        ]);
    }

    private function extractErrorSummary(Response $response): string
    {
        $body = $response->json();

        if (! is_array($body)) {
            return 'Non-JSON error response from DOKU';
        }

        if (is_array($body['error_messages'] ?? null)) {
            $messages = [];

            foreach ($body['error_messages'] as $item) {
                if (is_scalar($item) && trim((string) $item) !== '') {
                    $messages[] = trim((string) $item);
                }
            }

            if ($messages !== []) {
                return implode('; ', $messages);
            }
        }

        if (is_array($body['error'] ?? null) && is_string($body['error']['message'] ?? null)) {
            return trim($body['error']['message']);
        }

        if (is_array($body['message'] ?? null)) {
            $messages = [];

            foreach ($body['message'] as $item) {
                if (is_scalar($item) && trim((string) $item) !== '') {
                    $messages[] = trim((string) $item);
                }
            }

            if ($messages !== []) {
                return implode('; ', $messages);
            }
        }

        if (is_string($body['message'] ?? null) && trim($body['message']) !== '') {
            return trim($body['message']);
        }

        return 'DOKU returned HTTP '.$response->status();
    }
}
