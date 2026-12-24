<?php

use Illuminate\Support\Facades\Route;
use Plugin\BackInStock\Http\Controllers\SubscriptionPageController;

// /huy-bao-co-hang?token=…, /en/back-in-stock-unsubscribe?token=… — link huỷ trong tin.
Route::get('/', [SubscriptionPageController::class, 'unsubscribe'])->name('unsubscribe');
