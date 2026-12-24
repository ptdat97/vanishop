<?php

use Illuminate\Support\Facades\Route;
use Plugin\BackInStock\Http\Controllers\Admin\WaitingController;

Route::get('/', [WaitingController::class, 'index'])->name('index');
Route::get('export', [WaitingController::class, 'export'])->name('export');
Route::get('{variant}', [WaitingController::class, 'show'])->whereNumber('variant')->name('show');
Route::post('{variant}/notify', [WaitingController::class, 'notify'])->whereNumber('variant')->name('notify');
Route::delete('subscriptions/{subscription}', [WaitingController::class, 'cancel'])->whereNumber('subscription')->name('cancel');
