<?php

use Illuminate\Support\Facades\Route;
use Plugin\ZaloZns\Http\Controllers\ConnectionController;

Route::get('/', [ConnectionController::class, 'index'])->name('index');
Route::post('connect', [ConnectionController::class, 'connect'])->name('connect');
Route::get('callback', [ConnectionController::class, 'callback'])->name('callback');
Route::delete('connection', [ConnectionController::class, 'disconnect'])->name('disconnect');
Route::post('sync', [ConnectionController::class, 'sync'])->name('sync');
