<?php

use App\Http\Controllers\Chat\AdminChatController;
use App\Http\Controllers\Chat\CustomerChatController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])
    ->prefix('chat')
    ->name('customer.chat.')
    ->controller(CustomerChatController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/widget', 'widget')->name('widget');
        Route::post('/messages', 'storeMessage')->name('messages.store');
    });

Route::middleware(['admin.access', 'verified'])
    ->prefix(((string) config('admin.path_prefix', 'admin')).'/chat')
    ->name('admin.chat.')
    ->controller(AdminChatController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/{conversation}/messages', 'storeMessage')->name('messages.store');
        Route::post('/quick-replies', 'storeQuickReply')->name('quick-replies.store');
        Route::put('/quick-replies/{quickReply}', 'updateQuickReply')->name('quick-replies.update');
        Route::delete('/quick-replies/{quickReply}', 'destroyQuickReply')->name('quick-replies.destroy');
    });
