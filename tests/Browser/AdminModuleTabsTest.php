<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;

/*
| Thanh tab trang con (AdminNavigation::tab): layout vẽ ở đầu trang, tab đang mở có aria-current, sidebar sáng mục chứa
| trang kể cả khi đường dẫn khác mục menu (Nhóm khách hàng → Khách hàng); bấm tab chuyển trang. Trang tạo/sửa không có
| thanh tab: quay lại bằng mũi tên ở PageHeader, lưu bằng FormSaveBar.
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

it('trang tạo/sửa: không có thanh tab, mũi tên quay lại danh sách, thanh lưu dính đáy', function () {
    $this->actingAs(T::staff(['admin.access', 'staff.manage']), 'staff');

    $page = visit('/admin/staff/roles/create')
        ->assertNotPresent('[data-module-tabs]')
        ->assertPresent('#admin-navigation a[aria-current="page"][href$="/admin/staff"]')
        ->assertPresent('[data-form-save-bar] [data-form-save]')
        ->assertNotPresent('[data-form-delete]');

    $page->click('[data-page-back]')
        ->assertPathIs('/admin/staff/roles')
        ->assertPresent('[data-module-tab="roles"][aria-current="page"]')
        ->assertNoJavaScriptErrors();
});
