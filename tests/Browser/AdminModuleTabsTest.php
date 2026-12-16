<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;

/*
| Thanh tab trang con (AdminNavigation::tab): layout vẽ ở đầu trang, tab đang mở có aria-current, sidebar sáng mục chứa
| trang kể cả khi đường dẫn khác mục menu (Nhóm khách hàng → Khách hàng); bấm tab chuyển trang.
*/

it('Nhóm khách hàng: tab đang mở, sidebar sáng "Khách hàng", bấm tab về danh sách khách', function () {
    $this->actingAs(T::staff(['admin.access', 'customers.view']), 'staff');

    $page = visit('/admin/customer-groups')
        ->assertPresent('[data-module-tab="groups"][aria-current="page"]')
        ->assertPresent('#admin-navigation a[aria-current="page"][href$="/admin/customers"]');

    $page->click('[data-module-tab="customers"]')
        ->assertPathIs('/admin/customers')
        ->assertPresent('[data-module-tab="customers"][aria-current="page"]')
        ->assertNoJavaScriptErrors();
});

it('mục chỉ có một trang không có thanh tab', function () {
    $this->actingAs(T::staff(['admin.access', 'payments.view']), 'staff');

    visit('/admin/payment/payments')->assertNotPresent('[data-module-tabs]')->assertNoJavaScriptErrors();
});
