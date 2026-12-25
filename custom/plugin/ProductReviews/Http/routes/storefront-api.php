<?php

use Illuminate\Support\Facades\Route;
use Plugin\ProductReviews\Http\Controllers\ReviewApiController;

// /api/storefront/v1/x/vani-product-reviews/… (openapi.json). Viết và sửa: token của đơn hoặc đăng nhập.
Route::get('products/{product}/reviews', [ReviewApiController::class, 'index'])->whereNumber('product')->name('products.reviews');
Route::get('invitations/{token}', [ReviewApiController::class, 'invitation'])->middleware('throttle:30,1,vani-product-reviews-invitation')->name('invitations.show');
Route::post('reviews', [ReviewApiController::class, 'store'])->middleware('throttle:10,1,vani-product-reviews')->name('reviews.store');
Route::patch('reviews/{review}', [ReviewApiController::class, 'update'])->whereNumber('review')->middleware('throttle:10,1,vani-product-reviews-edit')->name('reviews.update');
Route::middleware('vani.customer')->group(function (): void {
    Route::get('pending', [ReviewApiController::class, 'pending'])->name('pending');
    Route::get('mine', [ReviewApiController::class, 'mine'])->name('mine');
});
