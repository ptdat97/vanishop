<?php

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Controllers\Admin\AdminLocaleController;
use Modules\Identity\Http\Controllers\Admin\StaffPasswordController;
use Modules\Identity\Http\Controllers\Admin\StaffPhoneSessionController;
use Modules\Identity\Http\Controllers\Admin\StaffSessionController;
use Modules\Shared\Support\AdminPath;

Route::prefix(AdminPath::prefix())->name('admin.')->middleware('vani.admin')->group(function (): void {
    Route::middleware('guest:staff')->group(function (): void {
        Route::get('login', [StaffSessionController::class, 'create'])->name('login');
        Route::post('login', [StaffSessionController::class, 'store'])->name('login.store');

        // Mã gửi tới số điện thoại, chỉ vai trò được bật (ADR-020).
        Route::post('login/ma', [StaffPhoneSessionController::class, 'sendCode'])->middleware('throttle:20,1,admin-login-code')->name('login.phone.code');
        Route::post('login/ma/xac-nhan', [StaffPhoneSessionController::class, 'store'])->name('login.phone.store');
        Route::delete('login/ma', [StaffPhoneSessionController::class, 'cancel'])->name('login.phone.cancel');

        // Link một lần qua email (reference-parity §3.3): quên mật khẩu, lời mời đặt mật khẩu lần đầu.
        Route::get('quen-mat-khau', [StaffPasswordController::class, 'forgot'])->name('password.request');
        Route::post('quen-mat-khau', [StaffPasswordController::class, 'sendLink'])->name('password.email');
        Route::get('dat-lai-mat-khau/{token}', [StaffPasswordController::class, 'showReset'])->name('password.reset');
        Route::post('dat-lai-mat-khau', [StaffPasswordController::class, 'reset'])->middleware('throttle:10,1,admin-password-reset')->name('password.update');
        Route::get('loi-moi/{token}', [StaffPasswordController::class, 'showInvitation'])->name('invitation.show');
        Route::post('loi-moi', [StaffPasswordController::class, 'acceptInvitation'])->middleware('throttle:10,1,admin-invitation')->name('invitation.accept');
    });

    // Dropdown ngôn ngữ Admin (ADR-049): cả trang khách lẫn nhân viên đã đăng nhập.
    Route::put('ngon-ngu', [AdminLocaleController::class, 'update'])->middleware('throttle:30,1,admin-locale')->name('locale.update');

    Route::post('logout', [StaffSessionController::class, 'destroy'])
        ->middleware(['auth:staff', 'vani.staff-context'])
        ->name('logout');
});
