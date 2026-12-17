<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Ordering\Persistence\Models\Order;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Bảng lệnh Ctrl+K và phím tắt (ADR-039, 2026-12-18) trên trình duyệt thật: mở bằng phím, tìm trang và đơn rồi Enter mở;
| phím tắt của trang đơn (N, Ctrl/⌘ + Enter hỏi lại); "?" liệt kê phím tắt; widget Tổng quan tải sau.
*/

beforeEach(function () {
    ['s' => $s] = C::store();
    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $this->postJson("/api/storefront/v1/carts/{$created->json('data.id')}/lines", ['variant_id' => $s->id, 'quantity' => 1], $headers)->assertOk();
    $this->postJson("/api/storefront/v1/checkout/{$created->json('data.id')}/orders", C::orderPayload(['expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'k-palette'])->assertCreated();
    $this->order = Order::query()->withoutGlobalScopes()->sole();
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage', 'catalog.view', 'customers.view']), 'staff');
});

it('Ctrl/⌘ + K mở bảng lệnh; tìm trang con và đơn; Enter mở trang', function () {
    $page = visit('/admin')->assertNoJavaScriptErrors();
    $page->keys('[data-admin-topbar]', 'ControlOrMeta+k')->assertPresent('[data-command-palette]');

    $page->type('[data-command-palette] input', 'danh muc')->assertSee('Danh mục')->assertSee('Sản phẩm');
    $page->type('[data-command-palette] input', $this->order->number)
        ->assertSeeIn('[data-command-palette] [role=listbox]', 'Đơn hàng')
        ->keys('[data-command-palette] input', 'ArrowDown');
    // Không có trang khớp số đơn → kết quả đầu là đơn; ↓ quay vòng về chính nó.
    $page->keys('[data-command-palette] input', 'Enter')
        ->assertPathIs("/admin/orders/orders/{$this->order->id}")
        ->assertNoJavaScriptErrors();
});

it('trang đơn: N tới ô ghi chú; Ctrl/⌘ + Enter hỏi lại trước bước tiếp theo; ? liệt kê phím tắt', function () {
    $page = visit("/admin/orders/orders/{$this->order->id}")->assertSee('Xác nhận đơn');

    $page->keys('[data-admin-topbar]', 'n');
    expect($page->script('() => document.activeElement?.getAttribute("maxlength")'))->toBe('2000');

    $page->keys('[data-admin-topbar]', 'Escape')->script('() => document.activeElement?.blur()');
    $page->keys('[data-admin-topbar]', 'ControlOrMeta+Enter')->assertSee('Chạy bước "Xác nhận đơn" cho đơn này?');
    $page->keys('[data-admin-topbar]', 'Escape')->assertPathIs("/admin/orders/orders/{$this->order->id}");

    $page->keys('[data-admin-topbar]', '?')->assertSee('Phím tắt')->assertSee('Viết ghi chú nội bộ')->assertSee('Tìm nhanh')->assertNoJavaScriptErrors();
});

it('Tổng quan: khung chờ rồi widget tải sau', function () {
    visit('/admin')->assertSee('Tổng quan')->assertNotPresent('[data-widgets-loading]')->assertNoJavaScriptErrors();
});
