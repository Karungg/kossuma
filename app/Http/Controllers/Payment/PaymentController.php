<?php

namespace App\Http\Controllers\Payment;

use App\Contracts\Payment\CheckoutServiceInterface;
use App\Enums\Order\OrderStatus;
use App\Exceptions\Payment\MidtransApiException;
use App\Http\Controllers\Controller;
use App\Models\Order\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PaymentController extends Controller
{
    public function __construct(
        public readonly CheckoutServiceInterface $checkoutService,
    ) {}

    public function show(Request $request, Order $order): Response
    {
        Gate::authorize('view', $order);

        if (
            $request->query('from') === 'midtrans'
            && $order->payment_method === 'midtrans'
            && $order->status === OrderStatus::PendingPayment
        ) {
            try {
                $order = $this->checkoutService->syncPaymentStatusFromProvider($order);
            } catch (MidtransApiException) {
                // Keep page render resilient even if Midtrans status API is temporarily slow.
            }
        }

        return Inertia::render(
            'customer/payment/index',
            $this->checkoutService->getPaymentPageData($order),
        );
    }

    public function retry(Request $request, Order $order): RedirectResponse
    {
        Gate::authorize('view', $order);

        try {
            $this->checkoutService->ensureActivePaymentAttempt($order, true);
        } catch (MidtransApiException $exception) {
            return redirect()
                ->route('checkout.payment.show', ['order' => $order->id])
                ->withErrors(['payment' => $exception->getMessage()]);
        }

        return redirect()->route('checkout.payment.show', ['order' => $order->id]);
    }

    public function sync(Request $request, Order $order): RedirectResponse
    {
        Gate::authorize('view', $order);

        try {
            $this->checkoutService->syncPaymentStatusFromProvider($order);
        } catch (MidtransApiException $exception) {
            return redirect()
                ->route('checkout.payment.show', ['order' => $order->id])
                ->withErrors(['payment' => $exception->getMessage()]);
        }

        return redirect()->route('checkout.payment.show', ['order' => $order->id]);
    }
}
