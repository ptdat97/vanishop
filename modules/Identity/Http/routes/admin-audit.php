<?php

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Controllers\Admin\AuditLogController;

// Nhật ký thao tác (L155): chỉ đọc — không có route sửa hay xoá.
Route::get('/', [AuditLogController::class, 'index'])->name('index');
