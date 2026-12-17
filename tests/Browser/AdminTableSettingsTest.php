<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;

require_once __DIR__.'/../../modules/Customer/Tests/Feature/CustomerTestHelpers.php';

/*
| Cài đặt bảng của DataTable (ADR-039, 2026-12-17) trên trình duyệt thật — danh sách khách hàng làm mẫu: ẩn cột, chọn mật
| độ gọn, tải lại trang vẫn giữ; "Hiện cột mặc định" hiện lại; cột đầu luôn hiện và cố định khi cuộn ngang.
*/

it('ẩn cột và mật độ gọn được nhớ sau khi tải lại; khôi phục cột mặc định', function () {
    H::account('0912345678')->update(['full_name' => 'Minh An']);
    $this->actingAs(T::staff(['admin.access', 'customers.view']), 'staff');
    $headers = "Array.from(document.querySelectorAll('thead th')).map((th) => th.textContent.trim()).filter(Boolean).join('|')";

    $page = visit('/admin/customers')->assertSee('M. An')->assertSee('Email');
    expect($page->script("getComputedStyle(document.querySelector('thead th')).position"))->toBe('sticky');

    $page->click('[data-table-settings]')
        ->assertNotPresent('[data-column-toggle="full_name"]')
        ->click('[data-column-toggle="email"]')
        ->click('[data-density="compact"]')
        ->keys('[data-density="compact"]', 'Escape');
    expect($page->script($headers))->not->toContain('Email');

    $page->refresh()->assertSee('M. An');
    expect($page->script($headers))->not->toContain('Email')
        ->and($page->script("document.querySelector('tbody td').classList.contains('py-1')"))->toBeTrue();

    $page->click('[data-table-settings]')->click('[data-columns-reset]');
    expect($page->script($headers))->toContain('Email');
    $page->assertNoJavaScriptErrors();
});
