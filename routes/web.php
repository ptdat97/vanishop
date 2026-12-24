<?php

use App\Http\ContentSecurityPolicy;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\CspReportController;
use App\Http\Controllers\HealthController;
use App\Http\Middleware\ThrottleHealthRequests;
use Illuminate\Support\Facades\Route;
use Modules\Shared\Support\AdminPath;

Route::middleware(['vani.admin', 'auth:staff', 'vani.staff-context'])
    ->prefix(AdminPath::prefix())
    ->name('admin.')
    ->group(function (): void {
        Route::get('/', DashboardController::class)->name('dashboard');
    });

// Health tổng hợp (Phase 6): LB/giám sát. /up (Laravel) chỉ kiểm tra app boot được.
Route::get('/health', HealthController::class)
    ->withoutMiddleware('web')
    ->middleware(ThrottleHealthRequests::using('health'))
    ->name('health');

// Trình duyệt gửi báo cáo CSP (không phiên, không CSRF).
Route::post(ContentSecurityPolicy::REPORT_PATH, CspReportController::class)
    ->withoutMiddleware('web')
    ->middleware('throttle:60,1,csp-report')
    ->name('csp-report');
