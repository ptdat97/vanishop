<?php

use Illuminate\Support\Facades\Route;
use Plugin\BackInStock\Http\Controllers\SubscriptionPageController;

// /tai-khoan/bao-co-hang, /en/account/back-in-stock — cần đăng nhập (accountRoutes).
Route::get('/', [SubscriptionPageController::class, 'account'])->name('index');
