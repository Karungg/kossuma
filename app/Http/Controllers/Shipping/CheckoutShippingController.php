<?php

namespace App\Http\Controllers\Shipping;

use App\Contracts\Shipping\ShippingServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shipping\CalculateShippingRatesRequest;
use App\Models\Cart\Cart;
use App\Models\Cart\CartItem;
use App\Models\User;
use App\Models\UserAddress;
use App\Services\Shipping\ShippingGatewayManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Throwable;

class CheckoutShippingController extends Controller
{
    public function __construct(
        public readonly ShippingServiceInterface $shippingService,
        public readonly ShippingGatewayManager $gatewayManager,
    ) {}

    public function rates(CalculateShippingRatesRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $addressId = $request->validated('user_address_id');
        $address = null;

        if (is_numeric($addressId)) {
            $address = UserAddress::query()
                ->where('user_id', $user->id)
                ->where('id', (int) $addressId)
                ->first();
        } else {
            $address = UserAddress::query()
                ->where('user_id', $user->id)
                ->orderByDesc('is_default')
                ->latest('id')
                ->first();
        }

        $cart = Cart::query()
            ->where('user_id', $user->id)
            ->first();

        /** @var Collection<int, CartItem> $selectedItems */
        $selectedItems = $cart instanceof Cart
            ? $cart->items()
                ->where('is_selected', true)
                ->with(['product'])
                ->get()
            : collect();

        $options = $this->shippingService->getCheckoutShippingOptions(
            user: $user,
            address: $address,
            cartItems: $selectedItems,
        );

        $gatewayMeta = [
            'driver' => $this->gatewayManager->defaultDriverName(),
            'label' => 'Kurir Pengiriman',
            'isSimulated' => false,
        ];

        try {
            $gateway = $this->gatewayManager->driver();
            $gatewayMeta = [
                'driver' => $gateway->key(),
                'label' => $gateway->label(),
                'isSimulated' => $gateway->isSimulated(),
            ];
        } catch (Throwable) {
        }

        return response()->json([
            'shippingOptions' => $options,
            'gateway' => $gatewayMeta,
        ]);
    }
}
