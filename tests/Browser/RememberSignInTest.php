<?php

use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;

require_once __DIR__.'/../../modules/Customer/Tests/Feature/CustomerTestHelpers.php';

/*
| Ô "Ghi nhớ đăng nhập" trên form đăng nhập (JS gửi JSON): ô không tích sẵn, bấm vào chữ cũng tích, vùng chạm đủ 44px; đã tích thì mất
| cookie phiên vẫn còn đăng nhập.
*/

it('chỉ khách tích ô mới còn đăng nhập sau khi mất phiên', function (bool $remember) {
    $customer = H::account('0912345678');
    $form = 'form[data-vani-login]:has(#vani-page-login-email)';
    $page = visit('/tai-khoan/dang-nhap')->on()->mobile()
        ->assertScript("document.querySelector('{$form} [name=remember]').checked", false)
        ->assertScript("document.querySelector('{$form} label:has([name=remember])').getBoundingClientRect().height >= 44", true)
        ->fill('email', $customer->email)->fill('password', H::PASSWORD);
    if ($remember) {
        $page->click("{$form} label:has([name=remember]) span");
    }
    $page->click("{$form} button[type=\"submit\"]")->assertPathIs('/tai-khoan');

    app('session')->driver()->getHandler()->destroy(app('session')->driver()->getId());
    app('session')->driver()->flush();

    $page->navigate('/tai-khoan')->assertPathIs($remember ? '/tai-khoan' : '/tai-khoan/dang-nhap');
})->with(['tích' => true, 'không tích' => false]);
