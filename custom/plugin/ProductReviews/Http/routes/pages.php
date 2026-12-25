<?php

use Illuminate\Support\Facades\Route;
use Plugin\ProductReviews\Http\Controllers\ReviewPageController;

// /danh-gia-don-hang?token=…, /en/review-order?token=… — link trong tin mời, không cần đăng nhập.
Route::get('/', [ReviewPageController::class, 'write'])->name('write');
