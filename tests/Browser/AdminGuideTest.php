<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;

require_once __DIR__.'/../../modules/Catalog/Tests/Feature/CatalogTestHelpers.php';

/*
| Admin → Hướng dẫn trên trình duyệt thật: tìm không dấu, chuyển mục không tải lại trang, bảng không đẩy vỡ màn điện thoại.
*/
it('tìm không dấu, mở mục và theo link trong bài', function () {
    $this->actingAs(T::staff(['admin.access', 'system.monitor', 'orders.view']), 'staff');

    $page = visit('/admin/guide');
    $page->assertSee('1. Vai trò và quyền')
        ->type('[name="guide-search"]', 'kiem ke')
        ->assertSeeIn('[data-guide-contents]', '8. Tồn kho')
        ->assertDontSeeIn('[data-guide-contents]', '4. Đơn chuyển khoản')
        ->clear('[name="guide-search"]')
        ->click('5. Sửa và huỷ đơn')
        ->assertPathIs('/admin/guide/sua-va-huy-don')
        ->screenshot(filename: 'guide-desktop')
        ->click('[data-guide-article] li:nth-child(2) a[href$="/hoan-tien-owner-quan-ly"]')
        ->assertSeeIn('[data-guide-article]', '7. Hoàn tiền')
        ->assertNoJavaScriptErrors();
});

it('điện thoại thu gọn mục lục và không cuộn ngang cả trang', function () {
    $this->actingAs(T::staff(['admin.access', 'system.monitor']), 'staff');

    visit('/admin/guide/tac-vu-van-hanh')->resize(390, 844)
        ->assertSee('Trễ lịch')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->screenshot(filename: 'guide-mobile')
        ->assertMissing('#guide-contents')
        ->click('[data-guide-toggle]')
        ->click('#guide-contents a[href$="/viec-nen-bi-loi"]')
        ->assertSeeIn('[data-guide-article]', '4. Việc nền bị lỗi')
        ->assertMissing('#guide-contents')
        ->assertNoJavaScriptErrors();
});
