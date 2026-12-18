<?php

declare(strict_types=1);

namespace Modules\Ordering\Application;

use DateTimeImmutable;
use Illuminate\Support\Facades\Gate;
use Modules\Extension\Contracts\Data\Metric;
use Modules\Ordering\Contracts\Data\SalesBucket;
use Modules\Ordering\Contracts\OrderStatistics;
use Modules\Shared\Support\StoreClock;

/**
 * Thẻ số liệu bán của một sản phẩm trên trang sửa sản phẩm Admin (AdminScreen::moduleInsights): số lượng đã bán và doanh
 * thu {@see self::DAYS} ngày gần nhất (gồm hôm nay, theo giờ cửa hàng), so với {@see self::DAYS} ngày trước đó, kèm
 * sparkline theo ngày. Chỉ nhân viên xem được đơn (`orders.view`).
 */
final class ProductSalesInsights
{
    public const int DAYS = 30;

    public function __construct(private readonly OrderStatistics $statistics) {}

    /**
     * @return list<Metric>
     */
    public function __invoke(int $productId): array
    {
        if (! Gate::allows('orders.view')) {
            return [];
        }

        $timezone = StoreClock::timezone();
        $to = new DateTimeImmutable('tomorrow', StoreClock::zone());
        $from = $to->modify('-'.self::DAYS.' days');
        $current = $this->statistics->productDaily($productId, $from, $to, $timezone);
        $previous = $this->statistics->productDaily($productId, $from->modify('-'.self::DAYS.' days'), $from, $timezone);
        $sum = fn (array $buckets, string $field): int => array_sum(array_map(fn (SalesBucket $bucket): int => $bucket->{$field}, $buckets));
        $orders = $sum($current, 'ordersCount');

        return [
            new Metric(
                __('ordering::texts.product_insights.sold', ['days' => self::DAYS]),
                $sum($current, 'quantity'),
                hint: trans_choice('ordering::texts.product_insights.orders', $orders, ['count' => $orders]),
                previous: $sum($previous, 'quantity'),
                trend: array_map(fn (SalesBucket $bucket): int => $bucket->quantity, $current),
            ),
            new Metric(
                __('ordering::texts.product_insights.revenue', ['days' => self::DAYS]),
                $sum($current, 'revenue'),
                'money',
                previous: $sum($previous, 'revenue'),
                trend: array_map(fn (SalesBucket $bucket): int => $bucket->revenue, $current),
            ),
        ];
    }
}
