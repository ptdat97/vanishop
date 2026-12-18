<?php

declare(strict_types=1);

namespace Modules\Customer\Application;

use DateTimeImmutable;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Extension\Contracts\Data\Metric;
use Modules\Extension\Contracts\Data\Series;
use Modules\Ordering\Contracts\Data\SalesBucket;
use Modules\Ordering\Contracts\OrderStatistics;
use Modules\Shared\Support\StoreClock;

/**
 * Thẻ số liệu mua hàng trên trang khách Admin: tổng chi tiêu, số đơn, giá trị trung bình mỗi đơn (từ thống kê đã lưu —
 * {@see CustomerStats}, không tính đơn huỷ) và chi tiêu theo tháng {@see self::MONTHS} tháng gần nhất (gồm tháng này, theo
 * giờ cửa hàng). Khách chưa có đơn → không có thẻ.
 */
final class CustomerInsights
{
    public const int MONTHS = 12;

    public function __construct(private readonly OrderStatistics $statistics) {}

    /**
     * @return list<Metric|Series>
     */
    public function __invoke(Customer $customer): array
    {
        $orders = (int) $customer->orders_count;
        if ($orders === 0) {
            return [];
        }

        $spent = (int) $customer->total_spent;
        $to = (new DateTimeImmutable('first day of next month', StoreClock::zone()))->setTime(0, 0);
        $months = $this->statistics->customerMonthly($customer->id, $to->modify('-'.self::MONTHS.' months'), $to, StoreClock::timezone());
        $first = StoreClock::format($customer->first_order_at, 'date');
        $last = StoreClock::format($customer->last_order_at, 'date');

        return [
            new Metric(__('customer::texts.insights.total_spent'), $spent, 'money', $first === null ? null : __('customer::texts.insights.since', ['date' => $first])),
            new Metric(__('customer::texts.insights.orders'), $orders, hint: $last === null ? null : __('customer::texts.insights.last_order', ['date' => $last])),
            new Metric(__('customer::texts.insights.average_order'), intdiv($spent, $orders), 'money'),
            new Series(
                array_map(fn (SalesBucket $month): string => $month->label, $months),
                array_map(fn (SalesBucket $month): int => $month->revenue, $months),
                'money',
                __('customer::texts.insights.monthly_spend', ['months' => self::MONTHS]),
            ),
        ];
    }
}
