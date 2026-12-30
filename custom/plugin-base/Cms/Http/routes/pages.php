<?php

use Illuminate\Support\Facades\Route;
use Plugin\Cms\Http\Controllers\StorefrontController;

// /trang/{slug}, /trang/{slug}/v{number}: đúng nội dung một phiên bản chính sách đã công bố
Route::get('{slug}', [StorefrontController::class, 'page'])->where('slug', '[a-z0-9-]+')->name('page');
Route::get('{slug}/v{number}', [StorefrontController::class, 'policy'])->where('slug', '[a-z0-9-]+')->where('number', '[1-9][0-9]{0,8}')->name('policy');
