<?php

namespace App\Http\Controllers\Payment;

use App\Contracts\Cart\CartServiceInterface;
use App\Contracts\Payment\CheckoutServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payment\PlaceOrderRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CheckoutController extends Controller
{
    public function __construct(
        public readonly CheckoutServiceInterface $checkoutService,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $rawGuestToken = $request->cookie(CartServiceInterface::GUEST_COOKIE_NAME);
        $guestToken = is_string($rawGuestToken) ? $rawGuestToken : null;

        return Inertia::render(
            'customer/checkout/index',
            $this->checkoutService->getCheckoutPageData(
                $user instanceof User ? $user : null,
                $guestToken,
            ),
        );
    }

    public function store(PlaceOrderRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $order = $this->checkoutService->placeOrder($user, $request->validated());

        if ($order->isOnlinePayment()) {
            $request->session()->flash('payment_auto_open', true);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Pesanan berhasil dibuat. Silakan lanjutkan pembayaran.',
        ]);

        return redirect()->route('checkout.payment.show', ['order' => $order->id]);
    }
}
