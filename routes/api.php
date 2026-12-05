<?php

use App\Http\Controllers\Payment\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('webhooks/payments/{provider}', PaymentWebhookController::class)
    ->whereAlphaNumeric('provider')
    ->name('webhooks.payments');
