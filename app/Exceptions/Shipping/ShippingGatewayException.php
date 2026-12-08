<?php

namespace App\Exceptions\Shipping;

use RuntimeException;

class ShippingGatewayException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 502,
        public readonly ?string $provider = null,
    ) {
        parent::__construct($message);
    }
}
