<?php

use App\Http\Controllers\Report\AdminReportController;
use Illuminate\Support\Facades\Route;

Route::controller(AdminReportController::class)
    ->prefix('reports')
    ->name('reports.')
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/export', 'export')->name('export');
    });
