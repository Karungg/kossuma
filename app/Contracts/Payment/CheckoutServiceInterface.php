<?php

namespace App\Contracts\Payment;

use App\Models\Order\Order;
use App\Models\Payment\PaymentAttempt;
use App\Models\User;

interface CheckoutServiceInterface
{
    /**
     * @return array<string, mixed>
     */
    public function getCheckoutPageData(?User $user, ?string $guestToken = null): array;

    /**
     * @param  array<string, mixed>  $data
     */
    public function placeOrder(User $user, array $data): Order;

    public function ensureActivePaymentAttempt(Order $order, bool $forceNew = false): PaymentAttempt;

    /**
     * @return array<string, mixed>
     */
    public function getPaymentPageData(Order $order): array;

    public function syncPaymentStatusFromProvider(Order $order): Order;

    /**
     * @param  array<string, mixed>  $payload
     * @return array{http_status: int, result: string, message: string}
     */
    public function handleMidtransNotification(array $payload): array;

    public function restoreOrderStockOnce(Order $order): bool;

    public function cancelProviderTransactionIfPresent(Order $order): void;

    public function expireOverdueOrders(): int;
}
