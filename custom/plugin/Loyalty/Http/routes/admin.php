<?php

use Illuminate\Support\Facades\Route;
use Plugin\Loyalty\Http\Controllers\Admin\LoyaltyController;

Route::get('/', [LoyaltyController::class, 'index'])->name('index');
Route::put('tiers', [LoyaltyController::class, 'tiers'])->name('tiers');
