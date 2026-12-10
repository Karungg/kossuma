<?php

use App\Http\Controllers\ReturnOrder\AdminReturnController;
use Illuminate\Support\Facades\Route;

Route::middleware('role:Admin')
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::controller(AdminReturnController::class)
            ->prefix('returns')
            ->name('returns.')
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/{returnRequest}', 'show')->whereNumber('returnRequest')->name('show');
                Route::post('/{returnRequest}/approve', 'approve')->whereNumber('returnRequest')->name('approve');
                Route::post('/{returnRequest}/reject', 'reject')->whereNumber('returnRequest')->name('reject');
                Route::post('/{returnRequest}/resolve', 'resolve')->whereNumber('returnRequest')->name('resolve');
                Route::post('/{returnRequest}/close', 'close')->whereNumber('returnRequest')->name('close');
            });
    });
