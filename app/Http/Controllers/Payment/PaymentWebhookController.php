<?php

namespace App\Http\Controllers\Payment;

use App\Contracts\Payment\CheckoutServiceInterface;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    public function __construct(
        public readonly CheckoutServiceInterface $checkoutService,
    ) {}

    public function __invoke(Request $request, string $provider): JsonResponse
    {
        $jsonPayload = $request->json()->all();
        /** @var array<string, mixed> $payload */
        $payload = $jsonPayload !== []
            ? $jsonPayload
            : $request->all();

        $outcome = $this->checkoutService->handleGatewayWebhook(
            provider: $provider,
            headers: $request->headers->all(),
            rawBody: $request->getContent(),
            payload: $payload,
        );

        return response()->json(
            $outcome['response_body'] ?? [
                'status' => $outcome['result'],
                'message' => $outcome['message'],
            ],
            $outcome['http_status'],
        );
    }
}
