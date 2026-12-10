<?php

namespace App\Services\Shipping;

use App\Contracts\Shipping\ShippingGatewayInterface;
use App\Exceptions\Shipping\ShippingGatewayException;
use App\Models\Order\Order;
use App\Services\Shipping\Drivers\KiriminAjaGateway;
use App\Services\Shipping\Drivers\MockShippingGateway;

class ShippingGatewayManager
{
    /**
     * @var array<string, ShippingGatewayInterface>
     */
    private array $resolved = [];

    public function defaultDriverName(): string
    {
        $configured = strtolower(trim((string) config('shipping.default', 'mock')));

        return $configured !== '' ? $configured : 'mock';
    }

    public function driver(?string $name = null): ShippingGatewayInterface
    {
        $key = strtolower(trim((string) ($name ?? $this->defaultDriverName())));

        if ($key === '') {
            $key = $this->defaultDriverName();
        }

        if ($key === 'mock' && app()->isProduction()) {
            throw new ShippingGatewayException(
                'Simulasi kurir lokal tidak diizinkan pada lingkungan produksi.',
                503,
                'mock',
            );
        }

        if (isset($this->resolved[$key])) {
            return $this->resolved[$key];
        }

        $instance = match ($key) {
            'kiriminaja' => app(KiriminAjaGateway::class),
            'mock' => app(MockShippingGateway::class),
            default => throw new ShippingGatewayException(
                "Driver ekspedisi \"{$key}\" tidak terdaftar.",
                422,
                $key,
            ),
        };

        $this->resolved[$key] = $instance;

        return $instance;
    }

    public function resolveForOrder(Order $order): ShippingGatewayInterface
    {
        $provider = is_string($order->shipping_provider) && trim($order->shipping_provider) !== ''
            ? strtolower(trim($order->shipping_provider))
            : null;

        if ($provider === null || $provider === 'pickup') {
            return $this->driver();
        }

        return $this->driver($provider);
    }

    public function hasDriver(string $name): bool
    {
        return in_array(strtolower(trim($name)), ['kiriminaja', 'mock'], true);
    }
}
