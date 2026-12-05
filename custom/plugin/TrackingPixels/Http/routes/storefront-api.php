<?php

use Illuminate\Support\Facades\Route;
use Plugin\TrackingPixels\Http\Controllers\ConfigController;

// /api/storefront/v1/x/vani-tracking-pixels/…
Route::get('config', ConfigController::class)->name('config');
