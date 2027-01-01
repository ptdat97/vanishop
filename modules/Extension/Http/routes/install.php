<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Extension\Http\Controllers\InstallController;

// Trang cài đặt của bản chưa có `.env`, ngoài nhóm `web`; 404 khi cửa hàng đã cài (Shared\Support\InstallState).
Route::get('/install', [InstallController::class, 'show'])->name('install');
Route::post('/install', [InstallController::class, 'run'])->name('install.run');
