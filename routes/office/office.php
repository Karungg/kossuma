<?php

use App\Http\Controllers\OfficeSetting\AdminOfficeSettingController;
use Illuminate\Support\Facades\Route;

Route::middleware('role:Admin')
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('office-settings', [AdminOfficeSettingController::class, 'edit'])
            ->name('office-settings.edit');
        Route::put('office-settings', [AdminOfficeSettingController::class, 'update'])
            ->name('office-settings.update');
    });
