<?php

namespace App\Http\Controllers\Payment;

use App\Contracts\Payment\CheckoutServiceInterface;
use App\Enums\Order\OrderStatus;
use App\Enums\Payment\PaymentChannel;
use App\Exceptions\Payment\PaymentGatewayException;
use App\Http\Controllers\Controller;
use App\Models\Order\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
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
            $request->query('from') === 'gateway'
            && $order->isOnlinePayment()
            && $order->status === OrderStatus::PendingPayment
        ) {
            try {
                $order = $this->checkoutService->syncPaymentStatusFromProvider($order);
            } catch (PaymentGatewayException) {
                // Keep page render resilient even if payment provider status API is temporarily slow.
            }
        }

        return Inertia::render(
            'customer/payment/index',
            [
                ...$this->checkoutService->getPaymentPageData($order),
                'autoOpenPayment' => $request->boolean('pay') || (bool) $request->session()->get('payment_auto_open', false),
            ],
        );
    }

    public function retry(Request $request, Order $order): RedirectResponse
    {
        Gate::authorize('view', $order);

        $validated = $request->validate([
            'payment_channel' => ['nullable', 'string', Rule::in(array_column(PaymentChannel::cases(), 'value'))],
        ]);

        $selectedChannel = is_string($validated['payment_channel'] ?? null)
            ? PaymentChannel::tryFrom(strtolower(trim($validated['payment_channel'])))
            : null;

        try {
            $this->checkoutService->ensureActivePaymentAttempt($order, true, $selectedChannel);
        } catch (PaymentGatewayException $exception) {
            return redirect()
                ->route('checkout.payment.show', ['order' => $order->id])
                ->withErrors(['payment' => $exception->getMessage()]);
        }

        $request->session()->flash('payment_auto_open', true);

        if ($selectedChannel instanceof PaymentChannel) {
            Inertia::flash('toast', [
                'type' => 'success',
                'message' => "Metode pembayaran diganti ke {$selectedChannel->label()}.",
            ]);
        }

        return redirect()->route('checkout.payment.show', ['order' => $order->id]);
    }

    public function sync(Request $request, Order $order): RedirectResponse
    {
        Gate::authorize('view', $order);

        try {
            $this->checkoutService->syncPaymentStatusFromProvider($order);
        } catch (PaymentGatewayException $exception) {
            return redirect()
                ->route('checkout.payment.show', ['order' => $order->id])
                ->withErrors(['payment' => $exception->getMessage()]);
        }

        return redirect()->route('checkout.payment.show', ['order' => $order->id]);
    }

    public function simulate(Request $request, Order $order): RedirectResponse
    {
        Gate::authorize('view', $order);

        abort_if(app()->isProduction(), 403);

        $validated = $request->validate([
            'outcome' => ['required', 'string', 'in:paid,pending,failed,expired'],
        ]);

        try {
            $this->checkoutService->simulateLocalPayment($order, (string) $validated['outcome']);
        } catch (PaymentGatewayException $exception) {
            return redirect()
                ->route('checkout.payment.show', ['order' => $order->id])
                ->withErrors(['payment' => $exception->getMessage()]);
        }

        return redirect()->route('checkout.payment.show', ['order' => $order->id]);
    }
}
