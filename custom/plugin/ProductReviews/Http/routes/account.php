<?php

use Illuminate\Support\Facades\Route;
use Plugin\ProductReviews\Http\Controllers\ReviewPageController;

// /tai-khoan/danh-gia, /en/account/reviews — cần đăng nhập (accountRoutes).
Route::get('/', [ReviewPageController::class, 'account'])->name('index');
