<?php

use Illuminate\Support\Facades\Route;
use Plugin\BackInStock\Http\Controllers\SubscriptionApiController;

// /api/storefront/v1/x/vani-back-in-stock/… (openapi.json). Đăng ký và huỷ bằng token không cần đăng nhập.
Route::post('subscriptions', [SubscriptionApiController::class, 'store'])->middleware('throttle:10,1,vani-back-in-stock')->name('subscriptions.store');
Route::post('unsubscribe', [SubscriptionApiController::class, 'unsubscribe'])->middleware('throttle:30,1,vani-back-in-stock-unsubscribe')->name('unsubscribe');
Route::middleware('vani.customer')->group(function (): void {
    Route::get('subscriptions', [SubscriptionApiController::class, 'index'])->name('subscriptions.index');
    Route::delete('subscriptions/{subscription}', [SubscriptionApiController::class, 'destroy'])->whereNumber('subscription')->name('subscriptions.destroy');
});
