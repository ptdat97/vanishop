<?php

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Identity\Contracts\AdminNavigation;
use Modules\Identity\Persistence\Models\StaffUser;

/*
| Trang con của mục menu là tab (`AdminNavigation::tab`): layout vẽ thanh tab, sidebar sáng mục chứa trang. Tab lọc theo quyền;
| trang tạo/sửa thuộc tab của danh sách; nhiều mẫu cùng khớp thì mẫu dài nhất thắng.
*/

$tabs = fn (string $url, array $permissions): array => test()->actingAs(StaffUser::factory()->withPermissions(['admin.access', ...$permissions])->create(), 'staff')
    ->get($url)->assertOk()->viewData('page')['props']['navigationTabs'];

it('trang tạo phiếu nhập thuộc tab Phiếu nhập của mục Kho; tab theo thứ tự khai báo', function () use ($tabs) {
    $result = $tabs('/admin/inventory/receipts/create', ['inventory.view', 'inventory.adjust']);

    expect($result['menu'])->toBe('inventory')
        ->and(array_column($result['tabs'], 'key'))->toBe(['stock', 'receipts', 'counts', 'reconciliations'])
        ->and(collect($result['tabs'])->firstWhere('current', true)['key'])->toBe('receipts');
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

it('tab thiếu quyền bị ẩn; trang không thuộc tab nào không có tab', function () use ($tabs) {
    app(AdminNavigation::class)->tab('inventory', 'secret', 'Bí mật', 'admin.inventory.counts.index', 'khong.co.quyen', 99, routes: ['admin.khong-co.*']);

    expect(array_column($tabs('/admin/inventory/stock', ['inventory.view'])['tabs'], 'key'))->not->toContain('secret')
        ->and($tabs('/admin', []))->toBe(['menu' => null, 'tabs' => []]);
});

it('tab Catalog: dùng hằng ngày trước, cấu hình sau', function () use ($tabs) {
    expect(array_column($tabs('/admin/catalog/products', ['catalog.view'])['tabs'], 'key'))
        ->toBe(['products', 'categories', 'collections', 'brands', 'option-types', 'attributes', 'filters', 'link-types']);
});
