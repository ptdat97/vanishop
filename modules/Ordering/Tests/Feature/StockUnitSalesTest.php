<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Ordering\Contracts\OrderStatistics;

/*
| Lượng bán theo hàng trong kho (ADR-059): dòng set tách ra từng món đã chụp, tiền dòng chia theo giá niêm yết lúc đặt.
*/
beforeEach(function () {
    $this->top = T::product();
    $this->skirt = T::product();
    $at = now()->subDays(2)->toDateTimeString();
    // $components: [variant_id, product_id, số lượng trong một set, giá niêm yết]
    $this->order = function (int $variantId, ?int $productId, int $quantity, int $amount, array $components = [], array $order = []) use ($at): void {
        $orderId = DB::table('orders')->insertGetId([
            'public_id' => strtoupper((string) Str::ulid()), 'number' => 'SU'.Str::random(8), 'source' => 'web', 'currency_code' => 'VND',
            'order_status' => 'confirmed', 'payment_status' => 'pending', 'fulfillment_status' => 'unfulfilled', 'payment_method' => 'cod',
            'subtotal_amount' => $amount, 'discount_amount' => 0, 'shipping_amount' => 0, 'tax_amount' => 0, 'total_amount' => $amount,
            'customer_snapshot' => '{}', 'shipping_address' => '{}', 'shipping_method' => '{}', 'reservation_key' => (string) Str::ulid(),
            'placed_at' => $at, 'created_at' => $at, 'updated_at' => $at, ...$order,
        ]);
        $lineId = DB::table('order_lines')->insertGetId([
            'order_id' => $orderId, 'variant_id' => $variantId, 'product_id' => $productId, 'sku' => "SKU-{$variantId}", 'product_name' => "SP {$variantId}",
            'quantity' => $quantity, 'cancelled_quantity' => 0, 'unit_amount' => $amount, 'subtotal_amount' => $amount, 'discount_amount' => 0, 'total_amount' => $amount,
            'tax_rate_bp' => 0, 'tax_amount' => 0, 'created_at' => $at, 'updated_at' => $at,
        ]);
        foreach ($components as [$id, $product, $perSet, $listAmount]) {
            DB::table('order_line_components')->insert(['order_line_id' => $lineId, 'variant_id' => $id, 'product_id' => $product, 'sku' => "SKU-{$id}", 'product_name' => "SP {$id}", 'quantity' => $perSet, 'list_amount' => $listAmount]);
        }
    };
    $this->sales = fn (?array $productIds = null): array => collect(app(OrderStatistics::class)->stockUnitSales(now()->subDays(5)->toDateTimeImmutable(), now()->toDateTimeImmutable(), $productIds))
        ->mapWithKeys(fn (array $row): array => [$row['variant_id'] => [$row['quantity'], $row['set_quantity'], $row['revenue'], $row['set_revenue']]])->all();
});

it('cộng bán lẻ với bán trong set theo từng món, chia tiền theo giá niêm yết và giữ nguyên tổng', function () {
    ($this->order)(11, $this->top->id, 3, 900_000);
    // 2 set giá 1.000.001: mỗi set 1 áo 300.000 + 2 váy 100.000.
    ($this->order)(90, 999, 2, 1_000_001, [[11, $this->top->id, 1, 300_000], [12, $this->skirt->id, 2, 100_000]]);

    $sales = ($this->sales)();

    expect($sales)->toBe([11 => [5, 2, 1_500_001, 600_001], 12 => [4, 4, 400_000, 400_000]])
        ->and(array_sum(array_column($sales, 2)))->toBe(1_900_001);
});

it('món chưa có giá lúc đặt thì chia theo số lượng', function () {
    ($this->order)(90, 999, 1, 300_000, [[11, $this->top->id, 1, 500_000], [12, $this->skirt->id, 2, null]]);

    expect(($this->sales)())->toBe([12 => [2, 2, 200_000, 200_000], 11 => [1, 1, 100_000, 100_000]]);
});

it('bỏ đơn huỷ; lọc theo sản phẩm vẫn chia tiền trên đủ món', function () {
    $components = [[11, $this->top->id, 1, 300_000], [12, $this->skirt->id, 1, 100_000]];
    ($this->order)(90, 999, 1, 400_000, $components);
    ($this->order)(90, 999, 5, 400_000, $components, ['order_status' => 'cancelled']);
    ($this->order)(13, 998, 1, 50_000);

    expect(($this->sales)([$this->skirt->id]))->toBe([12 => [1, 1, 100_000, 100_000]])
        ->and(($this->sales)([]))->toBe([]);
});

it('trang sản phẩm món có thẻ "Bán trong set", không tính đơn đổi hàng', function () {
    $components = [[11, $this->top->id, 2, 300_000]];
    ($this->order)(90, 999, 2, 800_000, $components);
    ($this->order)(90, 999, 1, 0, $components, ['source' => 'exchange']);
    $this->actingAs(T::staff(['admin.access', 'catalog.view', 'catalog.manage', 'orders.view']), 'staff');

    $this->get("/admin/catalog/products/{$this->top->id}/edit")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->loadDeferredProps(fn (Assert $reload) => $reload->has('insights', 3)->where('insights.0.value', 0)
            ->where('insights.2', fn (mixed $card) => $card['label'] === 'Bán trong set 30 ngày' && $card['value'] === 4 && $card['previous'] === 0)));
});
