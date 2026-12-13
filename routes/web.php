<?php

use App\Http\Controllers\Home\HomeController;
use App\Http\Controllers\Location\LocationLookupController;
use App\Http\Controllers\Product\ProductController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
require __DIR__.'/cart/cart.php';
require __DIR__.'/customer/account.php';
require __DIR__.'/payment/payment.php';
require __DIR__.'/promotion/promotion.php';

Route::middleware(['auth', 'throttle:30,1'])->prefix('locations')->name('locations.')->group(function () {
    Route::get('search', [LocationLookupController::class, 'search'])->name('search');
    Route::get('reverse', [LocationLookupController::class, 'reverse'])->name('reverse');
    Route::get('resolve-link', [LocationLookupController::class, 'resolveLink'])->name('resolve-link');
});

Route::get('products/{slug}', [ProductController::class, 'show'])->name('products.show');
Route::inertia('about', 'home/about')->name('about');
Route::inertia('blog', 'home/blog')->name('blog');

Route::middleware(['admin.access', 'verified'])
    ->prefix((string) config('admin.path_prefix', 'admin'))
    ->name('admin.')
    ->group(function () {
        require __DIR__.'/dashboard/dashboard.php';
        require __DIR__.'/report/report.php';
        require __DIR__.'/category/category.php';
        require __DIR__.'/product/product.php';
        require __DIR__.'/order/order.php';
        require __DIR__.'/return/return.php';
        require __DIR__.'/review/review.php';
        require __DIR__.'/office/office.php';
    });

require __DIR__.'/notification/notification.php';
require __DIR__.'/chat/chat.php';
require __DIR__.'/settings.php';
