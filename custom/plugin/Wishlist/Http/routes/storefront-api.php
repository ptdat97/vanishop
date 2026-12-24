<?php

use Illuminate\Support\Facades\Route;
use Plugin\Wishlist\Http\Controllers\WishlistApiController;

// /api/storefront/v1/x/vani-wishlist/… — khách đăng nhập: Bearer (app) hoặc phiên web cùng nguồn (JS của theme, ADR-044).
Route::middleware('vani.customer')->group(function (): void {
    Route::get('ids', [WishlistApiController::class, 'ids'])->name('ids');
    Route::post('items/merge', [WishlistApiController::class, 'merge'])->middleware('throttle:60,1,vani-wishlist-merge')->name('items.merge');
    Route::get('items', [WishlistApiController::class, 'index'])->name('items.index');
    Route::post('items', [WishlistApiController::class, 'store'])->name('items.store');
    Route::delete('items/{product}', [WishlistApiController::class, 'destroy'])->whereNumber('product')->name('items.destroy');
});
