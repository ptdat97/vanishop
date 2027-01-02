<?php

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Identity\Contracts\AdminNavigation;
use Modules\Identity\Persistence\Models\StaffUser;

/*
| Trang con của mục menu là tab (`AdminNavigation::tab`): layout vẽ thanh tab ở trang danh sách, sidebar sáng mục chứa trang.
| Tab lọc theo quyền; trang tạo/sửa/chi tiết chỉ sáng mục, không có thanh tab; nhiều mẫu cùng khớp thì mẫu dài nhất thắng.
*/

$tabs = fn (string $url, array $permissions): array => test()->actingAs(StaffUser::factory()->withPermissions(['admin.access', ...$permissions])->create(), 'staff')
    ->get($url)->assertOk()->viewData('page')['props']['navigationTabs'];

it('danh sách phiếu nhập có thanh tab của mục Kho theo thứ tự khai báo', function () use ($tabs) {
    $result = $tabs('/admin/inventory/receipts', ['inventory.view']);

    expect($result['menu'])->toBe('inventory')
        ->and(array_column($result['tabs'], 'key'))->toBe(['stock', 'receipts', 'counts', 'reconciliations'])
        ->and(collect($result['tabs'])->firstWhere('current', true)['key'])->toBe('receipts');
});

it('trang tạo phiếu nhập sáng mục Kho nhưng không có thanh tab', function () use ($tabs) {
    expect($tabs('/admin/inventory/receipts/create', ['inventory.view', 'inventory.adjust']))->toBe(['menu' => 'inventory', 'tabs' => []]);
});

it('mẫu dài nhất thắng: /admin/staff/roles thuộc tab Vai trò, không phải Nhân viên', function () use ($tabs) {
    $result = $tabs('/admin/staff/roles', ['staff.manage']);

    expect($result['menu'])->toBe('staff')
        ->and(collect($result['tabs'])->firstWhere('current', true)['key'])->toBe('roles');
});

it('trang có đường dẫn khác mục menu vẫn sáng đúng mục (Nhóm khách hàng thuộc Khách hàng)', function () {
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'customers.view'])->create(), 'staff')
        ->get('/admin/customer-groups')->assertInertia(fn (Assert $page) => $page
        ->where('navigationTabs.menu', 'customers')
        ->where('navigationTabs.tabs', fn (mixed $items) => collect($items)->pluck('current', 'key')->all() === ['customers' => false, 'groups' => true]));
});

it('Link giỏ hàng là tab của Khách hàng, không còn là mục riêng trên sidebar', function () {
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'customers.view', 'storefront.cart_links'])->create(), 'staff')
        ->get('/admin/storefront/cart-links')->assertInertia(fn (Assert $page) => $page
        ->where('navigation', fn (mixed $items) => collect($items)->pluck('key')->contains('customers') && ! collect($items)->pluck('key')->contains('cart-links'))
        ->where('navigationTabs.menu', 'customers')
        ->where('navigationTabs.tabs', fn (mixed $items) => collect($items)->pluck('current', 'key')->all() === ['customers' => false, 'groups' => false, 'cart-links' => true]));
});

it('tab thiếu quyền bị ẩn; trang không thuộc tab nào không có tab', function () use ($tabs) {
    app(AdminNavigation::class)->tab('inventory', 'secret', 'Bí mật', 'admin.inventory.counts.index', 'khong.co.quyen', 99, routes: ['admin.khong-co.*']);

    expect(array_column($tabs('/admin/inventory/stock', ['inventory.view'])['tabs'], 'key'))->not->toContain('secret')
        ->and($tabs('/admin', []))->toBe(['menu' => null, 'tabs' => []]);
});

it('tab Catalog: dùng hằng ngày trước, cấu hình sau', function () use ($tabs) {
    expect(array_column($tabs('/admin/catalog/products', ['catalog.view'])['tabs'], 'key'))
        ->toBe(['products', 'categories', 'collections', 'brands', 'option-types', 'attributes', 'filters', 'search', 'link-types']);
});
