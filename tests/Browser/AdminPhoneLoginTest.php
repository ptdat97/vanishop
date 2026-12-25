<?php

use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Customer\Tests\Feature\Fixtures\FakeOtpSender;
use Modules\Identity\Persistence\Models\Role;
use Modules\Identity\Persistence\Models\StaffUser;

require_once __DIR__.'/../../modules/Customer/Tests/Feature/CustomerTestHelpers.php';

/*
| Nhân viên: bật ở vai trò, xác minh số ở Hồ sơ, đăng nhập Admin bằng mã.
*/

it('vai trò: ô đăng nhập bằng mã bị khoá khi chọn quyền quản lý nhân viên', function () {
    $this->actingAs(StaffUser::factory()->withPermissions(['*'])->create(), 'staff');

    visit('/admin/staff/roles/create')
        ->assertEnabled('[data-role-phone-login]')
        ->check('[data-role-phone-login]')
        ->check('input[type=checkbox][value="staff.manage"]')
        ->assertDisabled('[data-role-phone-login]')
        ->assertNotChecked('[data-role-phone-login]')
        ->assertNoJavaScriptErrors();
});

it('điện thoại: xác minh số ở Hồ sơ rồi đăng nhập Admin bằng mã', function () {
    H::fakeOtp();
    $staff = StaffUser::factory()->withPermissions(['admin.access'])->create(['password' => 'mat-khau-123']);
    Role::query()->update(['phone_login' => true]);
    $this->actingAs($staff, 'staff');

    visit('/admin/ho-so')->on()->mobile()
        ->fill('#profile-phone', '0912345678')
        ->fill('#phone-current-password', 'mat-khau-123')
        ->click('[data-profile-phone] button[type="submit"]')
        ->assertVisible('#phone-code')
        ->fill('#phone-code', FakeOtpSender::$codes['+84912345678|verify_phone'] ?? '')
        ->click('[data-profile-phone] button[type="submit"]')
        ->assertSee('Đã xác minh: 0912345678')
        ->assertNoJavaScriptErrors();

    app('auth')->forgetGuards();
    $page = visit('/admin/login')->on()->mobile();
    $page->click('[data-staff-login-method]')
        ->fill('#phone', '0912345678')
        ->click('[data-staff-phone-form] button[type="submit"]')
        ->assertVisible('#code')
        ->assertDisabled('[data-staff-resend]')
        ->fill('#code', 'abc')
        ->click('[data-staff-code-form] button[type="submit"]')
        ->assertSee('Mã không đúng hoặc đã hết hạn')
        ->fill('#code', FakeOtpSender::$codes['+84912345678|login'])
        ->click('[data-staff-code-form] button[type="submit"]')
        ->assertPathIs('/admin')
        ->assertNoJavaScriptErrors();
});
