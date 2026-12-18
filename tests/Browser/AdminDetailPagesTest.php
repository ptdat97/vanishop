<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Ordering\Persistence\Models\Order;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Trang chi tiết Admin (ADR-039, 2026-12-18) trên trình duyệt thật: lịch sử đơn mới nhất trước, nhóm theo ngày, lọc theo
| loại; thẻ "Đã bán 30 ngày" trên trang sửa sản phẩm; tổng chi tiêu và biểu đồ chi tiêu theo tháng trên trang khách.
*/

beforeEach(function () {
    ['s' => $s] = C::store();
    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $this->postJson("/api/storefront/v1/carts/{$created->json('data.id')}/lines", ['variant_id' => $s->id, 'quantity' => 1], $headers)->assertOk();
    $this->postJson("/api/storefront/v1/checkout/{$created->json('data.id')}/orders", C::orderPayload(['expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'k-detail'])->assertCreated();
    $this->order = Order::query()->withoutGlobalScopes()->sole();
    $this->productId = $s->product_id;
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage', 'catalog.view', 'catalog.manage', 'customers.view']), 'staff');
});

it('lịch sử đơn: ghi chú mới lên đầu; lọc "Ghi chú" chỉ còn ghi chú, "Tất cả" hiện lại', function () {
    $page = visit("/admin/orders/orders/{$this->order->id}")->assertNoJavaScriptErrors();
    $page->type('[data-order-history] input', 'Khách hẹn giao sau 18h')->press('[data-order-history] button[type=submit]')
        ->assertSeeIn('[data-activity-timeline] li[data-timeline-kind="note"]', 'Khách hẹn giao sau 18h');
    expect($page->script('() => document.querySelector("[data-activity-timeline] li[data-timeline-kind]")?.dataset.timelineKind'))->toBe('note');

    $page->click('[data-timeline-filter="note"]')->assertMissing('[data-activity-timeline] li[data-timeline-kind="status"]');
    $page->click('[data-activity-timeline] button[aria-pressed="false"] >> nth=0')->assertPresent('[data-activity-timeline] li[data-timeline-kind="status"]')
        ->assertNoJavaScriptErrors();
});

it('trang sửa sản phẩm có thẻ đã bán 30 ngày; trang khách có tổng chi tiêu và biểu đồ theo tháng', function () {
    visit("/admin/catalog/products/{$this->productId}/edit")
        ->assertSeeIn('[data-insights]', 'Đã bán 30 ngày')->assertSeeIn('[data-insights]', '1 đơn')->assertNoJavaScriptErrors();

    $customer = Customer::query()->whereKey($this->order->customer_id)->sole();
    $page = visit("/admin/customers/{$customer->public_id}")
        ->assertSeeIn('[data-insights]', 'Tổng chi tiêu')->assertSeeIn('[data-insights]', 'Chi tiêu theo tháng (12 tháng gần nhất)')
        ->assertPresent('[data-insights] [_echarts_instance_]')->assertNoJavaScriptErrors();
});
