<?php

use Illuminate\Support\Facades\Route;
use Plugin\StoreContents\Http\Controllers\Admin\BannerController;

// Banner đầu trang danh mục / thương hiệu / bộ sưu tập.
Route::redirect('/', 'banners')->name('index');
Route::get('banners', [BannerController::class, 'index'])->name('banners.index');
Route::get('banners/create', [BannerController::class, 'create'])->name('banners.create');
Route::get('banners/subjects', [BannerController::class, 'subjects'])->name('banners.subjects');
Route::post('banners', [BannerController::class, 'store'])->name('banners.store');
Route::get('banners/{banner}', [BannerController::class, 'edit'])->whereNumber('banner')->name('banners.edit');
Route::put('banners/{banner}', [BannerController::class, 'update'])->whereNumber('banner')->name('banners.update');
Route::delete('banners/{banner}', [BannerController::class, 'destroy'])->whereNumber('banner')->name('banners.destroy');
