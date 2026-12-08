<?php

namespace App\Http\Controllers\Shipping;

use App\Contracts\Shipping\ShippingServiceInterface;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShippingWebhookController extends Controller
{
    public function __construct(
        public readonly ShippingServiceInterface $shippingService,
    ) {}

    public function __invoke(Request $request, string $provider): JsonResponse
    {
        $outcome = $this->shippingService->handleGatewayWebhook($provider, $request);

        return response()->json([
            'status' => $outcome['result'],
            'message' => $outcome['message'],
        ], $outcome['http_status']);
    }
}
