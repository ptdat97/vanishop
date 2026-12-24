<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Ordering\Contracts\Data\SalesBucket;
use Modules\Ordering\Contracts\Data\SalesDimension;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Contracts\OrderStatistics;

/*
| ADR-061 đợt 1: tiền của đơn khác tiền tệ cửa hàng không cộng lẫn vào doanh thu; số đơn và số lượng vẫn đếm đủ
| (gợi ý nhập hàng, bán chạy dựa vào số lượng).
*/
beforeEach(function () {
    $this->product = T::product();
    $this->customer = T::seed(fn () => Customer::query()->create(['public_id' => (string) Str::ulid(), 'full_name' => 'Nguyễn Thị Lan', 'phone' => '+84912345678', 'status' => 'active']));
    $this->order = function (string $currency, int $amount, int $quantity, array $components = []): int {
        $at = now()->subDays(2)->toDateTimeString();
        $id = DB::table('orders')->insertGetId([
            'public_id' => strtoupper((string) Str::ulid()), 'number' => 'CU'.Str::random(8), 'source' => 'web', 'currency_code' => $currency, 'customer_id' => $this->customer->id,
            'order_status' => 'confirmed', 'payment_status' => 'paid', 'fulfillment_status' => 'unfulfilled', 'payment_method' => 'cod',
            'subtotal_amount' => $amount + 10, 'discount_amount' => 10, 'shipping_amount' => 5, 'tax_amount' => 0, 'total_amount' => $amount,
            'customer_snapshot' => '{}', 'shipping_address' => '{}', 'shipping_method' => '{}', 'reservation_key' => (string) Str::ulid(),
            'placed_at' => $at, 'created_at' => $at, 'updated_at' => $at,
        ]);
        $lineId = DB::table('order_lines')->insertGetId([
            'order_id' => $id, 'variant_id' => $components === [] ? 11 : 90, 'product_id' => $this->product->id, 'sku' => 'SKU-11', 'product_name' => 'Đầm lụa', 'brand_name' => 'Lumière',
            'quantity' => $quantity, 'cancelled_quantity' => 0, 'unit_amount' => $amount, 'subtotal_amount' => $amount, 'discount_amount' => 0, 'total_amount' => $amount,
            'tax_rate_bp' => 0, 'tax_amount' => 0, 'meta' => json_encode(['unit_cost_at_sale' => 100_000]), 'created_at' => $at, 'updated_at' => $at,
        ]);
        foreach ($components as [$variantId, $perSet]) {
            DB::table('order_line_components')->insert(['order_line_id' => $lineId, 'variant_id' => $variantId, 'product_id' => $this->product->id, 'sku' => "SKU-{$variantId}", 'product_name' => 'Món', 'quantity' => $perSet, 'list_amount' => 100]);
        }

        return $id;
    };
    $this->ids = [($this->order)('VND', 500_000, 2), ($this->order)('USD', 4_900, 3)];
    $this->stats = app(OrderStatistics::class);
    $this->range = [now()->subDays(5)->toDateTimeImmutable(), now()->toDateTimeImmutable()];
});

it('tổng, theo ngày, theo tháng, tập đơn: tiền chỉ cộng đơn VND, số đơn đếm đủ', function () {
    $totals = $this->stats->totals(...$this->range);
    $summary = $this->stats->summarize($this->ids);
    $sum = fn (array $buckets): array => [array_sum(array_map(fn (SalesBucket $b): int => $b->ordersCount, $buckets)), array_sum(array_map(fn (SalesBucket $b): int => $b->revenue, $buckets))];

    expect([$totals->ordersCount, $totals->revenue, $totals->discount, $totals->shipping])->toBe([2, 500_000, 10, 5])
        ->and([$summary->ordersCount, $summary->revenue, $summary->discount, $summary->shipping])->toBe([2, 500_000, 10, 5])
        ->and($sum($this->stats->daily(...[...$this->range, 'Asia/Ho_Chi_Minh'])))->toBe([2, 500_000])
        ->and($sum($this->stats->productDaily($this->product->id, ...[...$this->range, 'Asia/Ho_Chi_Minh'])))->toBe([2, 500_000])
        ->and($sum($this->stats->customerMonthly($this->customer->id, ...[...$this->range, 'Asia/Ho_Chi_Minh'])))->toBe([2, 500_000]);
});

it('mọi chiều phân nhóm chỉ cộng tiền VND', function (SalesDimension $dimension) {
    $buckets = $this->stats->breakdown($dimension, ...$this->range);

    expect($buckets)->toHaveCount(1)->and([$buckets[0]->ordersCount, $buckets[0]->revenue])->toBe([2, 500_000]);
})->with(SalesDimension::cases());

it('bán theo SKU và theo món trong set: số lượng đủ, doanh thu và giá vốn chỉ của đơn VND', function () {
    ($this->order)('USD', 9_900, 1, [[11, 1], [12, 2]]);

    $sku = collect($this->stats->variantSales(...[...$this->range, 'Asia/Ho_Chi_Minh']))->firstWhere('variant_id', 11);
    $units = collect($this->stats->stockUnitSales(...$this->range))->keyBy('variant_id');

    expect([$sku['quantity'], $sku['revenue'], $sku['costed_quantity'], $sku['costed_revenue'], $sku['cost_at_sale']])->toBe([5, 500_000, 2, 500_000, 200_000])
        ->and([$units[11]['quantity'], $units[11]['revenue'], $units[11]['set_revenue']])->toBe([6, 500_000, 0])
        ->and([$units[12]['quantity'], $units[12]['revenue']])->toBe([2, 0]);
});

it('tổng chi tiêu của khách chỉ cộng đơn VND', function () {
    $stats = app(OrderReader::class)->customerStats($this->customer->id);

    expect([$stats['orders_count'], $stats['total_spent']])->toBe([2, 500_000]);
});
