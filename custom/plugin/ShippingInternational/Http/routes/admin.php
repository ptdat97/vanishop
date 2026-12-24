<?php

use Illuminate\Support\Facades\Route;
use Plugin\ShippingInternational\Http\Controllers\Admin\RateController;

Route::get('/', [RateController::class, 'index'])->name('index');
Route::put('{country}', [RateController::class, 'update'])->where('country', '[A-Z]{2}')->name('update');
