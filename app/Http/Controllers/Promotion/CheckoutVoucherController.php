<?php

namespace App\Http\Controllers\Promotion;

use App\Contracts\Cart\CartServiceInterface;
use App\Contracts\Promotion\VoucherServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Promotion\ValidateVoucherRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class CheckoutVoucherController extends Controller
{
    /**
     * @var array<string, int>
     */
    private const array SHIPPING_FEES = [
        'sameday' => 12000,
        'instant' => 20000,
        'pickup' => 0,
    ];

    public function __construct(
        public readonly CartServiceInterface $cartService,
        public readonly VoucherServiceInterface $voucherService,
    ) {}

    public function validateCode(ValidateVoucherRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $cartData = $this->cartService->getCartViewData($user, null);
        $subtotal = (int) ($cartData['calculation']['subtotal'] ?? 0);
        $shippingMethod = (string) $validated['shipping_method'];
        $shippingFee = self::SHIPPING_FEES[$shippingMethod] ?? 0;

        $result = $this->voucherService->validateAndCalculate(
            code: (string) $validated['voucher_code'],
            user: $user,
            subtotal: $subtotal,
            shippingFee: $shippingFee,
        );

        return response()->json([
            'voucher' => $result['formatted'],
            'discountAmount' => $result['discountAmount'],
        ]);
    }
}
