<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;

/*
| Thanh tab trang con (AdminNavigation::tab): layout vẽ ở đầu trang, tab đang mở có aria-current, sidebar sáng mục chứa
| trang kể cả khi đường dẫn khác mục menu (Vai trò → Nhân viên); bấm tab chuyển trang. Trang tạo/sửa không có
| thanh tab: quay lại bằng mũi tên ở PageHeader, lưu bằng FormSaveBar.
*/

it('Vai trò: tab đang mở, sidebar sáng "Nhân viên", bấm tab về danh sách nhân viên', function () {
    $this->actingAs(T::staff(['admin.access', 'staff.manage']), 'staff');

    $page = visit('/admin/staff/roles')
        ->assertPresent('[data-module-tab="roles"][aria-current="page"]')
        ->assertPresent('#admin-navigation a[aria-current="page"][href$="/admin/staff"]');

    $page->click('[data-module-tab="staff"]')
        ->assertPathIs('/admin/staff')
        ->assertPresent('[data-module-tab="staff"][aria-current="page"]')
        ->assertNoJavaScriptErrors();
});

it('nhóm Khách hàng trên sidebar tự mở ở trang con và chỉ sáng đúng trang đang xem', function () {
    $this->actingAs(T::staff(['admin.access', 'customers.view', 'storefront.cart_links']), 'staff');

    $page = visit('/admin/customer-groups')
        ->assertNotPresent('[data-module-tabs]')
        ->assertVisible('#nav-group-customers a[aria-current="page"][href$="/admin/customer-groups"]')
        ->assertNotPresent('#nav-group-customers a[aria-current="page"][href$="/admin/customers"]');

    $page->click('#nav-group-customers a[href$="/admin/storefront/cart-links"]')
        ->assertPathIs('/admin/storefront/cart-links')
        ->assertVisible('#nav-group-customers a[aria-current="page"][href$="/admin/storefront/cart-links"]')
        ->assertNoJavaScriptErrors();
    $page->screenshot(filename: 'admin-customers-group');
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
