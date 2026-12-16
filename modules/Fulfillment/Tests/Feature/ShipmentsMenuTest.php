<?php

use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;

require_once __DIR__.'/../../../Inventory/Tests/Feature/InventoryTestHelpers.php';

/*
| Menu Admin "Giao hàng" (ADR-043, sửa đổi 2026-12-16): không ẩn theo quy mô cửa hàng — một kho, hãng nhập tay vẫn thấy
| menu như mọi mục khác; chỉ quyền `fulfillment.view` quyết định.
*/

$menu = fn (StaffUser $staff): bool => collect(test()->actingAs($staff, 'staff')->get('/admin')->viewData('page')['props']['navigation'])
    ->flatMap(fn (array $entry): array => [$entry, ...($entry['items'] ?? [])])->pluck('key')->contains('fulfillment');

it('cửa hàng một kho, hãng nhập tay: menu "Giao hàng" hiện với nhân viên có quyền', function () use ($menu) {
    I::location(['code' => 'MAIN']);

    expect($menu(StaffUser::factory()->withPermissions(['admin.access', 'orders.view', 'fulfillment.view'])->create()))->toBeTrue();
    $this->get('/admin/fulfillment/shipments')->assertOk();
});

it('nhân viên không có quyền xem vận đơn không thấy menu "Giao hàng"', function () use ($menu) {
    I::location(['code' => 'MAIN']);

    expect($menu(StaffUser::factory()->withPermissions(['admin.access', 'orders.view'])->create()))->toBeFalse();
});
