<?php

namespace App\Services\Payment;

use App\Contracts\Payment\PaymentGatewayInterface;
use App\Exceptions\Payment\PaymentGatewayException;
use App\Services\Payment\Drivers\DokuGateway;
use App\Services\Payment\Drivers\MidtransGateway;
use App\Services\Payment\Drivers\MockPaymentGateway;
use Illuminate\Contracts\Container\Container;

class PaymentGatewayManager
{
    /**
     * @var array<string, class-string<PaymentGatewayInterface>>
     */
    private const array DRIVERS = [
        'midtrans' => MidtransGateway::class,
        'doku' => DokuGateway::class,
        'mock' => MockPaymentGateway::class,
    ];

    /**
     * @var array<string, PaymentGatewayInterface>
     */
    private array $resolved = [];

    public function __construct(
        private readonly Container $container,
    ) {}

    public function defaultDriverName(): string
    {
        $configured = config('payment.default', 'midtrans');
        $normalized = is_string($configured) ? strtolower(trim($configured)) : 'midtrans';

        return $normalized !== '' ? $normalized : 'midtrans';
    }

    public function driver(?string $name = null): PaymentGatewayInterface
    {
        $driverName = $name !== null && trim($name) !== ''
            ? strtolower(trim($name))
            : $this->defaultDriverName();

        if ($driverName === 'mock' && app()->isProduction()) {
            throw new PaymentGatewayException(
                'Driver simulasi pembayaran tidak diizinkan pada lingkungan production.',
                403,
            );
        }

        if (! array_key_exists($driverName, self::DRIVERS)) {
            throw new PaymentGatewayException(
                "Payment gateway [{$driverName}] tidak dikenali.",
                404,
            );
        }

        if (! isset($this->resolved[$driverName])) {
            /** @var PaymentGatewayInterface $instance */
            $instance = $this->container->make(self::DRIVERS[$driverName]);
            $this->resolved[$driverName] = $instance;
        }

        return $this->resolved[$driverName];
    }

    public function hasDriver(string $name): bool
    {
        $normalized = strtolower(trim($name));

        if ($normalized === 'mock' && app()->isProduction()) {
            return false;
        }

        return array_key_exists($normalized, self::DRIVERS);
    }
}
