<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Ordering\Contracts\Data\SalesBucket;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Contracts\OrderStatistics;

/*
| OrderStatistics::productDaily / customerMonthly (2026-12-18): số liệu cho thẻ "Đã bán 30 ngày" ở trang sản phẩm và biểu đồ
| chi tiêu theo tháng ở trang khách. Ngày/tháng theo múi giờ cửa hàng; đủ mọi ngày/tháng kể cả không bán.
*/

/**
 * @param  list<array{0: int, 1: int, 2: int}>  $lines  [product id, số lượng, thành tiền]
 */
function detailStatsOrder(string $placedAt, array $lines = [], int $total = 0, ?int $customerId = null, string $status = 'confirmed', string $source = 'web'): void
{
    $id = DB::table('orders')->insertGetId([
        'public_id' => strtoupper((string) Str::ulid()), 'number' => 'DS'.Str::random(6), 'source' => $source, 'currency_code' => 'VND',
        'order_status' => $status, 'payment_status' => 'pending', 'fulfillment_status' => 'unfulfilled', 'payment_method' => 'cod', 'customer_id' => $customerId,
        'subtotal_amount' => $total, 'discount_amount' => 0, 'shipping_amount' => 0, 'tax_amount' => 0, 'total_amount' => $total,
        'customer_snapshot' => '{}', 'shipping_address' => '{}', 'shipping_method' => '{}', 'reservation_key' => (string) Str::ulid(),
        'placed_at' => $placedAt, 'created_at' => $placedAt, 'updated_at' => $placedAt,
    ]);
    foreach ($lines as [$productId, $quantity, $amount]) {
        DB::table('order_lines')->insert([
            'order_id' => $id, 'variant_id' => 1, 'sku' => 'SKU', 'product_name' => 'SP', 'quantity' => $quantity, 'cancelled_quantity' => 0,
            'unit_amount' => $amount, 'subtotal_amount' => $amount, 'discount_amount' => 0, 'total_amount' => $amount,
            'tax_rate_bp' => 0, 'tax_amount' => 0, 'product_id' => $productId, 'created_at' => $placedAt, 'updated_at' => $placedAt,
        ]);
    }
}

it('productDaily: mỗi ngày (giờ cửa hàng) số đơn, số lượng, doanh thu dòng; bỏ đơn huỷ, đơn đổi hàng, sản phẩm khác', function () {
    detailStatsOrder('2026-10-10 18:00:00', [[7, 2, 200_000], [7, 1, 100_000], [9, 5, 500_000]]);   // 01:00 ngày 11 giờ VN
    detailStatsOrder('2026-10-11 03:00:00', [[7, 1, 120_000]]);
    detailStatsOrder('2026-10-11 04:00:00', [[7, 9, 900_000]], status: 'cancelled');
    detailStatsOrder('2026-10-11 05:00:00', [[7, 9, 900_000]], source: 'exchange');

    $days = app(OrderStatistics::class)->productDaily(7, new DateTimeImmutable('2026-10-10 00:00', new DateTimeZone('Asia/Ho_Chi_Minh')), new DateTimeImmutable('2026-10-13 00:00', new DateTimeZone('Asia/Ho_Chi_Minh')), 'Asia/Ho_Chi_Minh');

    expect(array_map(fn (SalesBucket $day): array => [$day->key, $day->ordersCount, $day->quantity, $day->revenue], $days))->toBe([
        ['2026-10-10', 0, 0, 0],
        ['2026-10-11', 2, 4, 420_000],
        ['2026-10-12', 0, 0, 0],
    ]);
});

it('customerMonthly: mỗi tháng số đơn và tổng tiền đơn của khách; bỏ đơn huỷ và khách khác', function () {
    detailStatsOrder('2026-08-31 18:00:00', total: 300_000, customerId: 5);   // 01:00 ngày 01/09 giờ VN
    detailStatsOrder('2026-09-15 03:00:00', total: 200_000, customerId: 5);
    detailStatsOrder('2026-09-16 03:00:00', total: 900_000, customerId: 5, status: 'cancelled');
    detailStatsOrder('2026-09-16 03:00:00', total: 900_000, customerId: 6);

    $zone = new DateTimeZone('Asia/Ho_Chi_Minh');
    $months = app(OrderStatistics::class)->customerMonthly(5, new DateTimeImmutable('2026-08-01', $zone), new DateTimeImmutable('2026-11-01', $zone), 'Asia/Ho_Chi_Minh');

    expect(array_map(fn (SalesBucket $month): array => [$month->key, $month->label, $month->ordersCount, $month->revenue], $months))->toBe([
        ['2026-08', '08/2026', 0, 0],
        ['2026-09', '09/2026', 2, 500_000],
        ['2026-10', '10/2026', 0, 0],
    ]);
});

it('customerStats: đơn đổi hàng không phải một lần mua, tiền bù chênh vẫn là chi tiêu (L134)', function () {
    detailStatsOrder('2026-09-01 03:00:00', total: 300_000, customerId: 5);
    detailStatsOrder('2026-09-05 03:00:00', total: 200_000, customerId: 5);
    detailStatsOrder('2026-09-09 03:00:00', total: 50_000, customerId: 5, source: 'exchange');
    detailStatsOrder('2026-09-10 03:00:00', total: 900_000, customerId: 5, status: 'cancelled');

    $reader = app(OrderReader::class);
    expect($reader->customerStats(5))->toBe(['orders_count' => 2, 'total_spent' => 550_000, 'first_order_at' => '2026-09-01 03:00:00', 'last_order_at' => '2026-09-05 03:00:00'])
        ->and($reader->customerStats(6))->toBe(['orders_count' => 0, 'total_spent' => 0, 'first_order_at' => null, 'last_order_at' => null]);
});
