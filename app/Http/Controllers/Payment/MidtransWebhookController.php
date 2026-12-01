<?php

namespace App\Http\Controllers\Payment;

use App\Contracts\Payment\CheckoutServiceInterface;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MidtransWebhookController extends Controller
{
    public function __construct(
        public readonly CheckoutServiceInterface $checkoutService,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $jsonPayload = $request->json()->all();
        /** @var array<string, mixed> $payload */
        $payload = $jsonPayload !== []
            ? $jsonPayload
            : $request->all();

        $outcome = $this->checkoutService->handleMidtransNotification($payload);

        return response()->json([
            'status' => $outcome['result'],
            'message' => $outcome['message'],
        ], $outcome['http_status']);
    }
}
