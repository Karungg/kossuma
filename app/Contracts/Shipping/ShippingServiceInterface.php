<?php

namespace App\Contracts\Shipping;

use App\Models\Cart\CartItem;
use App\Models\Order\Order;
use App\Models\User;
use App\Models\UserAddress;
use App\Services\Shipping\DTO\ShippingBookingResult;
use App\Services\Shipping\DTO\ShippingRateData;
use Illuminate\Http\Request;

interface ShippingServiceInterface
{
    /**
     * @param  iterable<int, CartItem>  $cartItems
     * @return list<array{
     *     id: string,
     *     provider: string,
     *     courierCode: string,
     *     serviceCode: string,
     *     name: string,
     *     courier: string,
     *     estimate: string,
     *     price: int,
     *     description: string,
     *     distanceKm: float|null,
     *     isSimulated: bool
     * }>
     */
    public function getCheckoutShippingOptions(?User $user, ?UserAddress $address, iterable $cartItems): array;

    /**
     * @param  iterable<int, CartItem>  $cartItems
     */
    public function resolveRateForCheckout(
        User $user,
        ?UserAddress $address,
        iterable $cartItems,
        string $shippingMethodId,
    ): ShippingRateData;

    public function bookCourierForOrder(Order $order): ShippingBookingResult;

    public function cancelCourierBookingIfPresent(Order $order): bool;

    /**
     * @return array{http_status: int, result: string, message: string}
     */
    public function handleGatewayWebhook(string $provider, Request $request): array;
}
