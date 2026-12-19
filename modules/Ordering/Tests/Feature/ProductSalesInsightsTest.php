<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;

/*
| Trang sửa sản phẩm Admin (2026-12-18): Ordering góp thẻ "Đã bán / Doanh thu 30 ngày" qua AdminScreen::moduleInsights,
| tải sau khung trang; so với 30 ngày trước đó, sparkline theo ngày; chỉ nhân viên xem được đơn.
*/

beforeEach(function () {
    $this->product = T::product();
    $order = fn (string $placedAt, int $quantity, int $amount) => DB::table('order_lines')->insert([
        'order_id' => DB::table('orders')->insertGetId([
            'public_id' => strtoupper((string) Str::ulid()), 'number' => 'PI'.Str::random(6), 'source' => 'web', 'currency_code' => 'VND',
            'order_status' => 'confirmed', 'payment_status' => 'pending', 'fulfillment_status' => 'unfulfilled', 'payment_method' => 'cod',
            'subtotal_amount' => $amount, 'discount_amount' => 0, 'shipping_amount' => 0, 'tax_amount' => 0, 'total_amount' => $amount,
            'customer_snapshot' => '{}', 'shipping_address' => '{}', 'shipping_method' => '{}', 'reservation_key' => (string) Str::ulid(),
            'placed_at' => $placedAt, 'created_at' => $placedAt, 'updated_at' => $placedAt,
        ]),
        'variant_id' => 1, 'sku' => 'SKU', 'product_name' => 'SP', 'quantity' => $quantity, 'cancelled_quantity' => 0, 'unit_amount' => $amount,
        'subtotal_amount' => $amount, 'discount_amount' => 0, 'total_amount' => $amount, 'tax_rate_bp' => 0, 'tax_amount' => 0,
        'product_id' => $this->product->id, 'created_at' => $placedAt, 'updated_at' => $placedAt,
    ]);
    $order(now()->subDays(2)->toDateTimeString(), 3, 600_000);
    $order(now()->subDays(40)->toDateTimeString(), 1, 200_000);
    $order(now()->subDays(90)->toDateTimeString(), 9, 900_000);
});

it('nhân viên xem được đơn thấy đã bán và doanh thu 30 ngày, so với 30 ngày trước, kèm sparkline theo ngày', function () {
    $this->actingAs(T::staff(['admin.access', 'catalog.view', 'catalog.manage', 'orders.view']), 'staff');

    $this->get("/admin/catalog/products/{$this->product->id}/edit")->assertOk()->assertInertia(fn (Assert $page) => $page->missing('insights')
        ->loadDeferredProps(fn (Assert $reload) => $reload->has('insights', 2)
            ->where('insights.0', fn (mixed $sold) => $sold['label'] === 'Đã bán 30 ngày' && $sold['value'] === 3 && $sold['previous'] === 1 && $sold['hint'] === '1 đơn' && count($sold['trend']) === 30 && array_sum($sold['trend']) === 3)
            ->where('insights.1', fn (mixed $revenue) => $revenue['format'] === 'money' && $revenue['value'] === 600_000 && $revenue['previous'] === 200_000)));
});

it('thiếu quyền xem đơn thì không có thẻ', function () {
    $this->actingAs(T::staff(), 'staff');

    $this->get("/admin/catalog/products/{$this->product->id}/edit")->assertOk()
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload->where('insights', [])));
});
