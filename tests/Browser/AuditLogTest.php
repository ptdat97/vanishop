<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Identity\Persistence\Models\AuditLog;

require_once __DIR__.'/../../modules/Catalog/Tests/Feature/CatalogTestHelpers.php';

it('nhật ký thao tác: bấm dòng mở chi tiết, bỏ bộ lọc bằng chip', function () {
    $staff = T::staff(['admin.access', 'audit.view']);
    $row = fn (string $action, array $changes): AuditLog => AuditLog::query()->create(['actor_type' => 'staff', 'actor_id' => $staff->id, 'action' => $action, 'subject_type' => 'product', 'subject_id' => '12', 'changes' => $changes, 'created_at' => now()]);
    $row('catalog.product.updated', ['product_code' => 'AO-THUN-01']);
    $row('catalog.product.deleted', ['product_code' => 'QUAN-02']);
    $this->actingAs($staff, 'staff');

    visit('/admin/audit?action=catalog.product.updated')
        ->assertDontSee('Xoá sản phẩm')
        ->click('tbody tr td:nth-child(2)')
        ->assertSeeIn('[data-audit-detail]', 'AO-THUN-01')
        ->assertSeeIn('[data-audit-detail]', 'catalog.product.updated')
        ->keys('[data-audit-detail]', 'Escape')
        ->click('[data-filter-chip="action"] button')
        ->assertSee('Xoá sản phẩm')
        ->assertNoJavaScriptErrors();
})->group('browser');
