<?php

declare(strict_types=1);

namespace App\Services\Payment\Doku;

use Illuminate\Support\Facades\Cache;

class DokuWebhookReplayGuard
{
    private const string CACHE_KEY_PREFIX = 'payment:webhook:replay';

    public function hasProcessed(string $requestId, string $provider = 'doku'): bool
    {
        $normalizedRequestId = trim($requestId);

        if ($normalizedRequestId === '') {
            return false;
        }

        return Cache::has($this->cacheKey($normalizedRequestId, $provider));
    }

    public function markProcessed(string $requestId, string $provider = 'doku'): bool
    {
        $normalizedRequestId = trim($requestId);

        if ($normalizedRequestId === '') {
            return false;
        }

        return Cache::add(
            $this->cacheKey($normalizedRequestId, $provider),
            now()->toIso8601String(),
            $this->ttlSeconds(),
        );
    }

    private function cacheKey(string $requestId, string $provider): string
    {
        $normalizedProvider = strtolower(trim($provider));

        if ($normalizedProvider === '') {
            $normalizedProvider = 'doku';
        }

        return sprintf(
            '%s:%s:%s',
            self::CACHE_KEY_PREFIX,
            $normalizedProvider,
            hash('sha256', $requestId),
        );
    }

    private function ttlSeconds(): int
    {
        return max(60, (int) config('payment.drivers.doku.replay_ttl_seconds', 86400));
    }
}
