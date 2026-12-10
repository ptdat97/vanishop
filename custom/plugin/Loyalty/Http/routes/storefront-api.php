<?php

use Illuminate\Support\Facades\Route;
use Plugin\Loyalty\Http\Controllers\Storefront\LoyaltyApiController;

// /api/storefront/v1/x/vani-loyalty/… — khách đăng nhập: Bearer (app) hoặc phiên web cùng nguồn.
Route::middleware('vani.customer')->group(function (): void {
    Route::get('me', [LoyaltyApiController::class, 'show'])->name('me');
    Route::get('me/ledger', [LoyaltyApiController::class, 'ledger'])->name('me.ledger');
});
