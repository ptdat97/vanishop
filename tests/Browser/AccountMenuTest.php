<?php

use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;

require_once __DIR__.'/../../modules/Customer/Tests/Feature/CustomerTestHelpers.php';

/*
| Menu trang tài khoản (<details>): điện thoại — <summary> "Điều hướng tài khoản" mở/đóng danh sách (bấm lại, Escape trả focus về nút, bấm ra
| ngoài); máy tính — danh sách luôn hiện, không có nút.
*/

$button = '[data-vani-account-menu-root] > summary';
$expanded = "document.querySelector('[data-vani-account-menu-root]').open";
$links = '[data-vani-account-menu-root] [data-vani-account-menu-links]';

function accountMenuPage(bool $mobile): mixed
{
    $customer = H::account('0912345678');
    $page = visit('/tai-khoan/dang-nhap');
    if ($mobile) {
        $page = $page->on()->mobile();
    }

    return $page->fill('email', $customer->email)->fill('password', H::PASSWORD)
        ->click('form[data-vani-login]:has(#vani-page-login-email) button[type="submit"]')
        ->assertPathIs('/tai-khoan')
        ->wait(0.5);
}

it('điện thoại: nút mở/đóng danh sách tài khoản, Escape trả focus về nút, bấm ra ngoài thì đóng', function () use ($button, $links, $expanded) {
    $page = accountMenuPage(mobile: true);

    $page->assertVisible($button)
        ->assertSeeIn($button, 'Điều hướng tài khoản')
        ->assertScript($expanded, false)
        ->assertMissing($links)
        ->click($button)
        ->assertScript($expanded, true)
        ->assertVisible($links)
        ->assertSeeIn($links, 'Đăng xuất')
        ->keys($button, 'Escape')
        ->assertMissing($links)
        ->assertScript($expanded, false)
        ->assertScript("document.activeElement?.matches('{$button}')", true)
        ->click($button)
        ->assertVisible($links)
        ->click($button)
        ->assertMissing($links)
        ->click($button)
        ->assertVisible($links)
        ->click('footer >> text=/©/')
        ->assertMissing($links)
        ->assertNoJavaScriptErrors();
});

it('máy tính: danh sách tài khoản luôn hiện, không có nút mở', function () use ($button, $links) {
    $page = accountMenuPage(mobile: false);

    $page->assertVisible($links)
        ->assertSeeIn($links, 'Đăng xuất')
        ->assertMissing($button)
        ->assertNoJavaScriptErrors();
});
