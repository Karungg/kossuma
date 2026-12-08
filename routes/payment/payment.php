<?php

use App\Http\Controllers\Payment\CheckoutController;
use App\Http\Controllers\Payment\PaymentController;
use App\Http\Controllers\Shipping\CheckoutShippingController;
use Illuminate\Support\Facades\Route;

Route::get('checkout', [CheckoutController::class, 'index'])->name('checkout');

Route::middleware(['auth'])->group(function () {
    Route::post('checkout', [CheckoutController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('checkout.store');

    Route::post('checkout/shipping/rates', [CheckoutShippingController::class, 'rates'])
        ->middleware('throttle:30,1')
        ->name('checkout.shipping.rates');

    Route::get('checkout/payment/{order}', [PaymentController::class, 'show'])
        ->whereNumber('order')
        ->name('checkout.payment.show');

    Route::post('checkout/payment/{order}/retry', [PaymentController::class, 'retry'])
        ->whereNumber('order')
        ->middleware('throttle:12,1')
        ->name('checkout.payment.retry');

    Route::post('checkout/payment/{order}/sync', [PaymentController::class, 'sync'])
        ->whereNumber('order')
        ->middleware('throttle:20,1')
        ->name('checkout.payment.sync');

    Route::post('checkout/payment/{order}/simulate', [PaymentController::class, 'simulate'])
        ->whereNumber('order')
        ->middleware('throttle:20,1')
        ->name('checkout.payment.simulate');
});
