<?php

use App\Http\Controllers\Blog\BlogController;
use Illuminate\Support\Facades\Route;

Route::controller(BlogController::class)->group(function () {
    Route::get('blog', 'index')->name('blog');
    Route::get('blog/{slug}', 'show')->name('blog.show');
});
