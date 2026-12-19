<?php

declare(strict_types=1);

namespace App\Services\Payment\Doku;

use App\Exceptions\Payment\PaymentGatewayException;
use Illuminate\Support\Str;

class DokuSignatureService
{
    private const string SIGNATURE_PREFIX = 'HMACSHA256=';

    public function generateDigest(string $rawBody): string
    {
        return base64_encode(hash('sha256', $rawBody, true));
    }

    public function buildPostSignature(
        string $clientId,
        string $secretKey,
        string $requestId,
        string $requestTimestamp,
        string $requestTarget,
        string $rawBody,
    ): string {
        $digest = $this->generateDigest($rawBody);
        $componentSignature = implode("\n", [
            "Client-Id:{$clientId}",
            "Request-Id:{$requestId}",
            "Request-Timestamp:{$requestTimestamp}",
            "Request-Target:{$requestTarget}",
            "Digest:{$digest}",
        ]);

        return $this->signComponent($componentSignature, $secretKey);
    }

    public function buildGetSignature(
        string $clientId,
        string $secretKey,
        string $requestId,
        string $requestTimestamp,
        string $requestTarget,
    ): string {
        $componentSignature = implode("\n", [
            "Client-Id:{$clientId}",
            "Request-Id:{$requestId}",
            "Request-Timestamp:{$requestTimestamp}",
            "Request-Target:{$requestTarget}",
        ]);

        return $this->signComponent($componentSignature, $secretKey);
    }

    /**
     * @return array<string, string>
     */
    public function buildRequestHeaders(
        string $method,
        string $requestTarget,
        ?string $rawBody = null,
        ?string $requestId = null,
        ?string $requestTimestamp = null,
    ): array {
        $credentials = $this->requireCredentials();
        $normalizedTarget = trim($requestTarget);

        if ($normalizedTarget === '') {
            throw new PaymentGatewayException(
                'Request target DOKU tidak boleh kosong.',
                422,
            );
        }

        $normalizedMethod = strtoupper(trim($method));
        $resolvedRequestId = ($requestId !== null && trim($requestId) !== '')
            ? trim($requestId)
            : (string) Str::uuid();
        $resolvedTimestamp = ($requestTimestamp !== null && trim($requestTimestamp) !== '')
            ? trim($requestTimestamp)
            : gmdate('Y-m-d\TH:i:s\Z');

        $signature = $normalizedMethod === 'GET'
            ? $this->buildGetSignature(
                $credentials['client_id'],
                $credentials['secret_key'],
                $resolvedRequestId,
                $resolvedTimestamp,
                $normalizedTarget,
            )
            : $this->buildPostSignature(
                $credentials['client_id'],
                $credentials['secret_key'],
                $resolvedRequestId,
                $resolvedTimestamp,
                $normalizedTarget,
                $rawBody ?? '',
            );

        $headers = [
            'Client-Id' => $credentials['client_id'],
            'Request-Id' => $resolvedRequestId,
            'Request-Timestamp' => $resolvedTimestamp,
            'Signature' => $signature,
            'Accept' => 'application/json',
        ];

        if ($normalizedMethod !== 'GET') {
            $headers['Content-Type'] = 'application/json';
        }

        return $headers;
    }

    /**
     * @param  array<string, string|array<int, string|null>|null>  $headers
     */
    public function verifyInboundNotification(
        array $headers,
        string $rawBody,
        ?string $expectedRequestTarget = null,
    ): bool {
        $configuredClientId = $this->getConfiguredClientId();
        $configuredSecretKey = $this->getConfiguredSecretKey();

        if ($configuredClientId === null || $configuredSecretKey === null) {
            return false;
        }

        $receivedClientId = $this->extractHeader($headers, 'Client-Id');
        $requestId = $this->extractHeader($headers, 'Request-Id');
        $requestTimestamp = $this->extractHeader($headers, 'Request-Timestamp');
        $receivedSignature = $this->extractHeader($headers, 'Signature');

        if (
            $receivedClientId === null
            || $requestId === null
            || $requestTimestamp === null
            || $receivedSignature === null
        ) {
            return false;
        }

        if (! hash_equals($configuredClientId, $receivedClientId)) {
            return false;
        }

        $requestTarget = $this->resolveNotificationTarget($expectedRequestTarget);

        if ($requestTarget === null) {
            return false;
        }

        $expectedSignature = $this->buildPostSignature(
            $configuredClientId,
            $configuredSecretKey,
            $requestId,
            $requestTimestamp,
            $requestTarget,
            $rawBody,
        );

        return hash_equals($expectedSignature, $receivedSignature);
    }

    private function signComponent(string $componentSignature, string $secretKey): string
    {
        return self::SIGNATURE_PREFIX.base64_encode(
            hash_hmac('sha256', $componentSignature, $secretKey, true),
        );
    }

    /**
     * @return array{client_id: string, secret_key: string}
     */
    private function requireCredentials(): array
    {
        $clientId = $this->getConfiguredClientId();
        $secretKey = $this->getConfiguredSecretKey();

        if ($clientId === null || $secretKey === null) {
            throw new PaymentGatewayException(
                'Kredensial DOKU belum dikonfigurasi. Silakan lengkapi Client ID dan Secret Key DOKU terlebih dahulu.',
            );
        }

        return [
            'client_id' => $clientId,
            'secret_key' => $secretKey,
        ];
    }

    private function getConfiguredClientId(): ?string
    {
        $value = config('payment.drivers.doku.client_id');

        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function getConfiguredSecretKey(): ?string
    {
        $value = config('payment.drivers.doku.secret_key');

        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function resolveNotificationTarget(?string $expectedRequestTarget): ?string
    {
        if ($expectedRequestTarget !== null && trim($expectedRequestTarget) !== '') {
            return trim($expectedRequestTarget);
        }

        $configuredPath = config('payment.drivers.doku.notification_path', '/api/webhooks/payments/doku');

        if (! is_string($configuredPath)) {
            return null;
        }

        $trimmed = trim($configuredPath);

        return $trimmed !== '' ? $trimmed : null;
    }

    /**
     * @param  array<string, string|array<int, string|null>|null>  $headers
     */
    private function extractHeader(array $headers, string $headerName): ?string
    {
        $target = strtolower($headerName);

        foreach ($headers as $key => $value) {
            if (strtolower((string) $key) !== $target) {
                continue;
            }

            if (is_array($value)) {
                $first = $value[0] ?? null;

                if (! is_string($first)) {
                    return null;
                }

                $trimmed = trim($first);

                return $trimmed !== '' ? $trimmed : null;
            }

            if (! is_string($value)) {
                return null;
            }

            $trimmed = trim($value);

            return $trimmed !== '' ? $trimmed : null;
        }

        return null;
    }
}
