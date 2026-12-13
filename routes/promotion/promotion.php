<?php

use App\Http\Controllers\Promotion\AdminScheduledDiscountController;
use App\Http\Controllers\Promotion\AdminVoucherController;
use App\Http\Controllers\Promotion\CheckoutVoucherController;
use Illuminate\Support\Facades\Route;

Route::middleware(['admin.access', 'verified'])
    ->prefix((string) config('admin.path_prefix', 'admin'))
    ->name('admin.')
    ->group(function () {
        Route::prefix('scheduled-discounts')
            ->name('scheduled-discounts.')
            ->group(function () {
                Route::get('/', [AdminScheduledDiscountController::class, 'index'])->name('index');
                Route::get('/create', [AdminScheduledDiscountController::class, 'create'])->name('create');
                Route::post('/', [AdminScheduledDiscountController::class, 'store'])->name('store');
                Route::get('/{scheduledDiscount}/edit', [AdminScheduledDiscountController::class, 'edit'])->name('edit');
                Route::put('/{scheduledDiscount}', [AdminScheduledDiscountController::class, 'update'])->name('update');
                Route::patch('/{scheduledDiscount}/toggle', [AdminScheduledDiscountController::class, 'toggle'])->name('toggle');
                Route::delete('/{scheduledDiscount}', [AdminScheduledDiscountController::class, 'destroy'])->name('destroy');
            });

        Route::prefix('vouchers')
            ->name('vouchers.')
            ->group(function () {
                Route::get('/', [AdminVoucherController::class, 'index'])->name('index');
                Route::get('/create', [AdminVoucherController::class, 'create'])->name('create');
                Route::post('/', [AdminVoucherController::class, 'store'])->name('store');
                Route::get('/{voucher}/edit', [AdminVoucherController::class, 'edit'])->name('edit');
                Route::put('/{voucher}', [AdminVoucherController::class, 'update'])->name('update');
                Route::patch('/{voucher}/toggle', [AdminVoucherController::class, 'toggle'])->name('toggle');
                Route::delete('/{voucher}', [AdminVoucherController::class, 'destroy'])->name('destroy');
            });
    });

Route::middleware(['auth', 'throttle:30,1'])
    ->post('/checkout/vouchers/validate', [CheckoutVoucherController::class, 'validateCode'])
    ->name('checkout.vouchers.validate');
