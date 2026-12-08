<?php

namespace App\Http\Controllers\Promotion;

use App\Contracts\Cart\CartServiceInterface;
use App\Contracts\Promotion\VoucherServiceInterface;
use App\Contracts\Shipping\ShippingServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Promotion\ValidateVoucherRequest;
use App\Models\Cart\Cart;
use App\Models\Cart\CartItem;
use App\Models\User;
use App\Models\UserAddress;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

class CheckoutVoucherController extends Controller
{
    public function __construct(
        public readonly CartServiceInterface $cartService,
        public readonly VoucherServiceInterface $voucherService,
        public readonly ShippingServiceInterface $shippingService,
    ) {}

    public function validateCode(ValidateVoucherRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $cartData = $this->cartService->getCartViewData($user, null);
        $subtotal = (int) ($cartData['calculation']['subtotal'] ?? 0);
        $shippingMethod = (string) $validated['shipping_method'];

        $address = null;
        if (isset($validated['user_address_id']) && is_numeric($validated['user_address_id'])) {
            $address = UserAddress::query()
                ->where('user_id', $user->id)
                ->where('id', (int) $validated['user_address_id'])
                ->first();
        } else {
            $address = UserAddress::query()
                ->where('user_id', $user->id)
                ->orderByDesc('is_default')
                ->latest('id')
                ->first();
        }

        $cart = Cart::query()->where('user_id', $user->id)->first();
        /** @var Collection<int, CartItem> $selectedItems */
        $selectedItems = $cart instanceof Cart
            ? $cart->items()->where('is_selected', true)->with(['product'])->get()
            : collect();

        $shippingRate = $this->shippingService->resolveRateForCheckout(
            user: $user,
            address: $address,
            cartItems: $selectedItems,
            shippingMethodId: $shippingMethod,
        );

        $result = $this->voucherService->validateAndCalculate(
            code: (string) $validated['voucher_code'],
            user: $user,
            subtotal: $subtotal,
            shippingFee: $shippingRate->price,
        );

        return response()->json([
            'voucher' => $result['formatted'],
            'discountAmount' => $result['discountAmount'],
        ]);
    }
}
