<?php

use Illuminate\Support\Facades\Route;
use Plugin\Loyalty\Http\Controllers\Storefront\LoyaltyAccountController;

// /tai-khoan/diem-thuong, /en/account/rewards — cần đăng nhập (accountRoutes).
Route::get('/', [LoyaltyAccountController::class, 'index'])->name('index');
