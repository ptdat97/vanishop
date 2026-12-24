<?php

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Controllers\Admin\ProfileController;
use Modules\Identity\Http\Controllers\Admin\SavedFilterController;

// Hồ sơ của tôi (reference-parity §3.3-3): mọi nhân viên đăng nhập Admin, không cần quyền riêng.
Route::get('ho-so', [ProfileController::class, 'edit'])->name('profile.edit');
Route::put('ho-so', [ProfileController::class, 'update'])->name('profile.update');
Route::put('ho-so/mat-khau', [ProfileController::class, 'updatePassword'])->middleware('throttle:10,1,admin-password')->name('profile.password');

// Bộ lọc danh sách của tôi (L116).
Route::post('bo-loc', [SavedFilterController::class, 'store'])->middleware('throttle:60,1,admin-saved-filters')->name('saved-filters.store');
Route::delete('bo-loc/{filter}', [SavedFilterController::class, 'destroy'])->whereNumber('filter')->name('saved-filters.destroy');
