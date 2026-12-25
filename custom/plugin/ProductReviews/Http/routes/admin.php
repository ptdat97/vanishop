<?php

use Illuminate\Support\Facades\Route;
use Plugin\ProductReviews\Http\Controllers\Admin\ReviewController;

Route::get('/', [ReviewController::class, 'index'])->name('index');
Route::post('approve', [ReviewController::class, 'approve'])->name('approve');
Route::get('{review}', [ReviewController::class, 'show'])->whereNumber('review')->name('show');
Route::post('{review}/publish', [ReviewController::class, 'publish'])->whereNumber('review')->name('publish');
Route::post('{review}/reject', [ReviewController::class, 'reject'])->whereNumber('review')->name('reject');
Route::post('{review}/hide', [ReviewController::class, 'hide'])->whereNumber('review')->name('hide');
Route::post('{review}/reply', [ReviewController::class, 'reply'])->whereNumber('review')->name('reply');
Route::delete('{review}/photos/{photo}', [ReviewController::class, 'removePhoto'])->whereNumber(['review', 'photo'])->name('photo');
