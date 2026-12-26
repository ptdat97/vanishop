<?php

use Modules\Customer\Application\AuthService;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Customer\Tests\Feature\Fixtures\FakeOtpSender;
use Modules\Shared\Contracts\Settings;

require_once __DIR__.'/../../modules/Customer/Tests/Feature/CustomerTestHelpers.php';

/*
| Khách đăng nhập bằng mã gửi tới số điện thoại: nhập số, đếm ngược gửi lại, nhập sai rồi nhập đúng.
*/

it('điện thoại: từ trang đăng nhập tới tài khoản mới bằng mã gửi tới số điện thoại', function () {
    H::fakeOtp();
    H::requireTerms();
    app(Settings::class)->set('core', AuthService::PHONE_LOGIN_SETTING, true);

    $page = visit('/tai-khoan/dang-nhap')->on()->mobile();
    $page->click('.vani-auth [data-vani-phone-login]')
        ->assertPathIs('/tai-khoan/dang-nhap/so-dien-thoai')
        ->fill('#phone', '0912345678')
        ->click('.vani-auth form button[type="submit"]')
        ->assertVisible('#code')
        ->assertDisabled('[data-vani-resend]')
        ->wait(1.5)
        ->assertScript("/sau 5\\d giây/.test(document.querySelector('[data-vani-resend]').textContent)", true)
        ->fill('#code', 'abc')
        ->click('.vani-auth form:has(#code) button[type="submit"]')
        ->assertSee('Mã xác thực không đúng')
        ->fill('#code', FakeOtpSender::$codes['+84912345678|login'])
        ->click('.vani-auth form:has(#code) button[type="submit"]')
        ->assertVisible('[name="accept_terms"]')
        ->assertNotChecked('[name="accept_terms"]')
        ->check('[name="accept_terms"]')
        ->click('.vani-auth form:has(#code) button[type="submit"]')
        ->assertPathIs('/tai-khoan')
        ->assertNoJavaScriptErrors();
});
