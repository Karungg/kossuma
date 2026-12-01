<?php

use App\Http\Controllers\Payment\MidtransWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('webhooks/midtrans', MidtransWebhookController::class)
    ->name('webhooks.midtrans');
