<?php

use App\Http\Controllers\Payment\PaymentWebhookController;
use App\Http\Controllers\Shipping\ShippingWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('webhooks/payments/{provider}', PaymentWebhookController::class)
    ->whereAlphaNumeric('provider')
    ->name('webhooks.payments');

Route::post('webhooks/shipping/{provider}', ShippingWebhookController::class)
    ->whereAlphaNumeric('provider')
    ->name('webhooks.shipping');
