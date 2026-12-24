<?php

declare(strict_types=1);

namespace Modules\Ordering\Application;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Contracts\Data\SalesBucket;
use Modules\Ordering\Contracts\Data\SalesDimension;
use Modules\Ordering\Contracts\Data\SalesTotals;
use Modules\Ordering\Contracts\OrderStatistics;
use Modules\Shared\Support\StoreCurrency;

final class EloquentOrderStatistics implements OrderStatistics
{
    /** Đơn được coi là bán chắc chắn: đã thu tiền… */
    private const array CONFIRMED_PAYMENT = ['authorized', 'paid', 'partially_refunded', 'cod_collected'];

    /** …hoặc hàng đã rời kho (COD đang giao). */
    private const array CONFIRMED_FULFILLMENT = ['partially_shipped', 'shipped', 'delivered'];

    /** Đơn thay thế khi đổi hàng: không đếm là một lần mua. */
    private const string EXCHANGE = 'exchange';

    public function __construct(private readonly CancellationReasons $cancellationReasons, private readonly StockUnitSales $stockUnits) {}

    public function cancellations(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $this->guardRange($from, $to);
        $labels = $this->cancellationReasons->options();

        return $this->db()->table('order_events')->whereIn('type', ['status_changed', 'status_overridden'])
            ->where('to_status', OrderStatus::Cancelled->value)
            ->where('created_at', '>=', $this->utc($from))->where('created_at', '<', $this->utc($to))
            ->select('data->reason_code as reason_code')->selectRaw('count(*) as total')
            ->groupBy('data->reason_code')->orderByDesc('total')->orderBy('reason_code')
            ->get()->map(function (object $row) use ($labels): array {
                $code = is_string($row->reason_code) && $row->reason_code !== '' ? $row->reason_code : null;

                return [
                    'code' => $code, 'label' => $code === null ? __('ordering::labels.cancellation_unclassified') : ($labels[$code] ?? $code),
                    'count' => (int) $row->total,
                ];
            })->all();
    }

    public function totals(DateTimeImmutable $from, DateTimeImmutable $to): SalesTotals
    {
        $this->guardRange($from, $to);

        $row = $this->orders($from, $to)
            ->selectRaw('sum(case when source <> ? then 1 else 0 end) as orders_count, coalesce(sum('.$this->money('total_amount').'), 0) as revenue, sum(case when source <> ? then '.$this->money('discount_amount').' else 0 end) as discount, coalesce(sum('.$this->money('shipping_amount').'), 0) as shipping, count(distinct case when source <> ? then customer_id end) as customers_count', array_fill(0, 3, self::EXCHANGE))
            ->first();

        $cancelled = $this->db()->table('orders')
            ->where('order_status', OrderStatus::Cancelled->value)
            ->where('source', '!=', self::EXCHANGE)
            ->where('placed_at', '>=', $this->utc($from))
            ->where('placed_at', '<', $this->utc($to))
            ->count();

        return new SalesTotals(
            (int) ($row->orders_count ?? 0), (int) ($row->revenue ?? 0), (int) ($row->discount ?? 0),
            (int) ($row->shipping ?? 0), $cancelled, (int) ($row->customers_count ?? 0),
        );
    }

    public function orderIdsWithPriceLists(array $priceListCodes): array
    {
        return $priceListCodes === [] ? [] : $this->db()->table('order_lines')->whereIn('price_list_code', $priceListCodes)->distinct()->orderBy('order_id')
            ->pluck('order_id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    public function summarize(array $orderIds): SalesTotals
    {
        $orderIds = array_values(array_unique(array_map('intval', $orderIds)));
        if ($orderIds === []) {
            return new SalesTotals(0, 0, 0, 0, 0, 0);
        }

        $cancelled = OrderStatus::Cancelled->value;
        $rows = collect(array_chunk($orderIds, 1000))->map(fn (array $chunk) => $this->db()->table('orders')->whereIn('id', $chunk)
            ->selectRaw('sum(case when order_status <> ? and source <> ? then 1 else 0 end) as orders_count, sum(case when order_status <> ? then '.$this->money('total_amount').' else 0 end) as revenue, sum(case when order_status <> ? and source <> ? then '.$this->money('discount_amount').' else 0 end) as discount, sum(case when order_status <> ? then '.$this->money('shipping_amount').' else 0 end) as shipping, sum(case when order_status = ? and source <> ? then 1 else 0 end) as cancelled', [$cancelled, self::EXCHANGE, $cancelled, $cancelled, self::EXCHANGE, $cancelled, $cancelled, self::EXCHANGE])
            ->first());
        $customers = $this->db()->table('orders')->whereIn('id', $orderIds)->where('order_status', '<>', $cancelled)->where('source', '!=', self::EXCHANGE)->whereNotNull('customer_id')->distinct()->count('customer_id');

        return new SalesTotals(
            (int) $rows->sum('orders_count'), (int) $rows->sum('revenue'), (int) $rows->sum('discount'),
            (int) $rows->sum('shipping'), (int) $rows->sum('cancelled'), $customers,
        );
    }

    public function daily(DateTimeImmutable $from, DateTimeImmutable $to, string $timezone): array
    {
        $this->guardRange($from, $to);
        $zone = new DateTimeZone($timezone);

        /** @var array<string, array{0: int, 1: int}> $days */
        $days = [];
        for ($day = $from->setTimezone($zone)->setTime(0, 0); $day < $to; $day = $day->modify('+1 day')) {
            $days[$day->format('Y-m-d')] = [0, 0];
        }

        // Nhóm theo ngày ở PHP: hàm ngày/múi giờ khác nhau giữa MySQL và SQLite; chỉ đọc 2 cột, theo con trỏ.
        foreach ($this->orders($from, $to)->select(['placed_at', 'source'])->selectRaw($this->money('total_amount').' as total_amount')->orderBy('placed_at')->cursor() as $order) {
            $key = (new DateTimeImmutable((string) $order->placed_at, new DateTimeZone('UTC')))->setTimezone($zone)->format('Y-m-d');
            $days[$key] ??= [0, 0];
            $days[$key][0] += $order->source === self::EXCHANGE ? 0 : 1;
            $days[$key][1] += (int) $order->total_amount;
        }

        $buckets = [];
        foreach ($days as $key => [$count, $revenue]) {
            $buckets[] = new SalesBucket($key, (new DateTimeImmutable($key))->format('d/m'), $count, 0, $revenue);
        }

        return $buckets;
    }

    public function productDaily(int $productId, DateTimeImmutable $from, DateTimeImmutable $to, string $timezone): array
    {
        $this->guardRange($from, $to);
        $zone = new DateTimeZone($timezone);

        /** @var array<string, array{orders: array<int, true>, quantity: int, revenue: int}> $days */
        $days = [];
        for ($day = $from->setTimezone($zone)->setTime(0, 0); $day < $to; $day = $day->modify('+1 day')) {
            $days[$day->format('Y-m-d')] = ['orders' => [], 'quantity' => 0, 'revenue' => 0];
        }

        $rows = $this->lines($from, $to)
            ->where('order_lines.product_id', $productId)
            ->where('orders.source', '!=', self::EXCHANGE)
            ->orderBy('orders.placed_at')
            ->select(['orders.id', 'orders.placed_at', 'order_lines.quantity'])
            ->selectRaw($this->money('order_lines.total_amount').' as total_amount')
            ->cursor();
        foreach ($rows as $row) {
            $key = (new DateTimeImmutable((string) $row->placed_at, new DateTimeZone('UTC')))->setTimezone($zone)->format('Y-m-d');
            $days[$key] ??= ['orders' => [], 'quantity' => 0, 'revenue' => 0];
            $days[$key]['orders'][(int) $row->id] = true;
            $days[$key]['quantity'] += (int) $row->quantity;
            $days[$key]['revenue'] += (int) $row->total_amount;
        }

        $buckets = [];
        foreach ($days as $key => $day) {
            $buckets[] = new SalesBucket($key, (new DateTimeImmutable($key))->format('d/m'), count($day['orders']), $day['quantity'], $day['revenue']);
        }

        return $buckets;
    }

    public function customerMonthly(int $customerId, DateTimeImmutable $from, DateTimeImmutable $to, string $timezone): array
    {
        $this->guardRange($from, $to);
        $zone = new DateTimeZone($timezone);

        /** @var array<string, array{0: int, 1: int}> $months */
        $months = [];
        for ($month = $from->setTimezone($zone)->modify('first day of this month')->setTime(0, 0); $month < $to; $month = $month->modify('+1 month')) {
            $months[$month->format('Y-m')] = [0, 0];
        }

        foreach ($this->orders($from, $to)->where('customer_id', $customerId)->orderBy('placed_at')->select(['placed_at'])->selectRaw($this->money('total_amount').' as total_amount')->get() as $order) {
            $key = (new DateTimeImmutable((string) $order->placed_at, new DateTimeZone('UTC')))->setTimezone($zone)->format('Y-m');
            $months[$key] ??= [0, 0];
            $months[$key][0]++;
            $months[$key][1] += (int) $order->total_amount;
        }

        $buckets = [];
        foreach ($months as $key => [$count, $revenue]) {
            $buckets[] = new SalesBucket($key, (new DateTimeImmutable("{$key}-01"))->format('m/Y'), $count, 0, $revenue);
        }

        return $buckets;
    }

    public function breakdown(SalesDimension $dimension, DateTimeImmutable $from, DateTimeImmutable $to, int $limit = 20): array
    {
        $this->guardRange($from, $to);
        $limit = max(1, min($limit, 100));

        $query = match ($dimension) {
            // Đơn đổi 0đ có phương thức `exchange`: không đơn, không doanh thu thì bỏ nhóm.
            SalesDimension::PaymentMethod => $this->orders($from, $to)
                ->selectRaw('payment_method as bucket_key, max(payment_method) as bucket_label, sum(case when source <> ? then 1 else 0 end) as orders_count, 0 as quantity, coalesce(sum('.$this->money('total_amount').'), 0) as revenue', [self::EXCHANGE])
                ->groupBy('payment_method')
                ->havingRaw('sum(case when source <> ? then 1 else 0 end) > 0 or sum('.$this->money('total_amount').') > 0', [self::EXCHANGE]),
            SalesDimension::Source => $this->orders($from, $to)
                ->selectRaw("{$dimension->value} as bucket_key, max({$dimension->value}) as bucket_label, count(*) as orders_count, 0 as quantity, coalesce(sum({$this->money('total_amount')}), 0) as revenue")
                ->groupBy($dimension->value),
            SalesDimension::Product => $this->lines($from, $to)
                ->selectRaw('order_lines.product_name as bucket_key, max(order_lines.product_name) as bucket_label, count(distinct case when orders.source <> ? then order_lines.order_id end) as orders_count, coalesce(sum(order_lines.quantity), 0) as quantity, coalesce(sum('.$this->money('order_lines.total_amount').'), 0) as revenue', [self::EXCHANGE])
                ->groupBy('order_lines.product_name'),
            SalesDimension::Brand => $this->lines($from, $to)
                ->selectRaw("coalesce(order_lines.brand_name, '') as bucket_key, max(order_lines.brand_name) as bucket_label, count(distinct case when orders.source <> ? then order_lines.order_id end) as orders_count, coalesce(sum(order_lines.quantity), 0) as quantity, coalesce(sum({$this->money('order_lines.total_amount')}), 0) as revenue", [self::EXCHANGE])
                ->groupByRaw("coalesce(order_lines.brand_name, '')"),
        };

        return $query->orderByDesc('revenue')->orderBy('bucket_key')->limit($limit)->get()
            ->map(fn (object $row): SalesBucket => new SalesBucket(
                (string) $row->bucket_key, (string) ($row->bucket_label ?? ''), (int) $row->orders_count, (int) $row->quantity, (int) $row->revenue,
            ))
            ->all();
    }

    public function variantSales(DateTimeImmutable $from, DateTimeImmutable $to, string $timezone): array
    {
        $this->guardRange($from, $to);
        $zone = new DateTimeZone($timezone);
        $rows = [];
        // Nhóm theo ngày ở PHP (hàm múi giờ khác nhau giữa MySQL và SQLite); đọc theo con trỏ.
        $lines = $this->lines($from, $to)->where('order_lines.quantity', '>', 0)
            ->select(['orders.placed_at', 'order_lines.variant_id', 'order_lines.sku', 'order_lines.product_name', 'order_lines.quantity', 'order_lines.total_amount', 'orders.currency_code', 'order_lines.meta->unit_cost_at_sale as unit_cost_at_sale'])
            ->orderBy('order_lines.id');
        foreach ($lines->cursor() as $line) {
            $day = (new DateTimeImmutable((string) $line->placed_at, new DateTimeZone('UTC')))->setTimezone($zone)->format('Y-m-d');
            $key = "{$day}|{$line->variant_id}";
            $rows[$key] ??= [
                'day' => $day, 'variant_id' => (int) $line->variant_id, 'sku' => '', 'product_name' => '',
                'quantity' => 0, 'revenue' => 0, 'costed_quantity' => 0, 'costed_revenue' => 0, 'cost_at_sale' => 0,
            ];
            $rows[$key]['sku'] = (string) $line->sku;
            $rows[$key]['product_name'] = (string) $line->product_name;
            $rows[$key]['quantity'] += (int) $line->quantity;
            // Giá vốn ghi bằng tiền tệ cửa hàng: đơn tiền tệ khác chỉ đếm số lượng, không vào doanh thu lẫn lãi gộp.
            if ($line->currency_code !== StoreCurrency::code()) {
                continue;
            }
            $rows[$key]['revenue'] += (int) $line->total_amount;
            if (is_numeric($line->unit_cost_at_sale)) {
                $rows[$key]['costed_quantity'] += (int) $line->quantity;
                $rows[$key]['costed_revenue'] += (int) $line->total_amount;
                $rows[$key]['cost_at_sale'] += (int) $line->unit_cost_at_sale * (int) $line->quantity;
            }
        }
        uasort($rows, fn (array $a, array $b): int => [$a['day'], $a['sku']] <=> [$b['day'], $b['sku']]);

        return array_values($rows);
    }

    public function stockUnitSales(DateTimeImmutable $from, DateTimeImmutable $to, ?array $productIds = null): array
    {
        $this->guardRange($from, $to);

        return $this->stockUnits->between($from, $to, $productIds);
    }

    public function countByStatus(): array
    {
        $counts = array_fill_keys(array_map(fn (OrderStatus $status): string => $status->value, OrderStatus::cases()), 0);

        foreach ($this->db()->table('orders')->selectRaw('order_status, count(*) as total')->groupBy('order_status')->get() as $row) {
            $counts[(string) $row->order_status] = (int) $row->total;
        }

        return $counts;
    }

    public function topProducts(DateTimeImmutable $from, DateTimeImmutable $to, int $limit = 20): array
    {
        $this->guardRange($from, $to);

        // `order_lines.product_id` chụp lúc đặt; dòng không có thì không tính.
        return $this->lines($from, $to)
            ->whereNotNull('order_lines.product_id')
            ->where('orders.source', '!=', self::EXCHANGE)
            ->select(['order_lines.product_id', DB::raw('sum(order_lines.quantity) as sold')])
            ->groupBy('order_lines.product_id')
            ->havingRaw('sum(order_lines.quantity) > 0')
            ->orderByDesc('sold')->orderBy('order_lines.product_id')
            ->limit(max(1, min($limit, 100)))
            ->get()
            ->map(fn (object $row): array => ['product_id' => (int) $row->product_id, 'quantity' => (int) $row->sold])
            ->all();
    }

    public function confirmedQuantitiesByProduct(DateTimeImmutable $from, DateTimeImmutable $to, ?array $productIds = null): array
    {
        $this->guardRange($from, $to);
        if ($productIds === []) {
            return [];
        }

        return $this->lines($from, $to)
            ->whereNotNull('order_lines.product_id')
            ->where('orders.source', '!=', self::EXCHANGE)
            ->where(fn (Builder $query) => $query
                ->whereIn('orders.payment_status', self::CONFIRMED_PAYMENT)
                ->orWhereIn('orders.fulfillment_status', self::CONFIRMED_FULFILLMENT))
            ->when($productIds !== null, fn (Builder $query) => $query->whereIn('order_lines.product_id', array_map('intval', (array) $productIds)))
            ->select(['order_lines.product_id', DB::raw('sum(order_lines.quantity) as sold')])
            ->groupBy('order_lines.product_id')
            ->havingRaw('sum(order_lines.quantity) > 0')
            ->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->product_id => (int) $row->sold])
            ->all();
    }

    private function money(string $column): string
    {
        return StoreCurrency::amountSql($column, 'orders.currency_code');
    }

    private function orders(DateTimeImmutable $from, DateTimeImmutable $to): Builder
    {
        return $this->db()->table('orders')
            ->where('order_status', '!=', OrderStatus::Cancelled->value)
            ->where('placed_at', '>=', $this->utc($from))
            ->where('placed_at', '<', $this->utc($to));
    }

    public function placedOrderDays(DateTimeImmutable $from, DateTimeImmutable $to, string $timezone, int $afterId = 0, int $limit = 1000, bool $cancelled = false): array
    {
        $zone = new DateTimeZone($timezone);
        $days = [];
        foreach ($this->db()->table('orders')->where('order_status', $cancelled ? '=' : '!=', OrderStatus::Cancelled->value)
            ->where('placed_at', '>=', $this->utc($from))->where('placed_at', '<', $this->utc($to))
            ->where('id', '>', $afterId)->orderBy('id')->limit(max(1, $limit))->get(['id', 'placed_at']) as $order) {
            $days[(int) $order->id] = (new DateTimeImmutable((string) $order->placed_at, new DateTimeZone('UTC')))->setTimezone($zone)->format('Y-m-d');
        }

        return $days;
    }

    public function exchangeOrders(DateTimeImmutable $from, DateTimeImmutable $to, string $timezone): array
    {
        $this->guardRange($from, $to);
        $zone = new DateTimeZone($timezone);
        $lines = $this->lines($from, $to)->where('orders.source', self::EXCHANGE)->whereNotNull('orders.parent_order_id')->where('order_lines.quantity', '>', 0)
            ->orderBy('order_lines.id')
            ->get(['orders.id as order_id', 'orders.parent_order_id', 'orders.placed_at', 'order_lines.variant_id', 'order_lines.quantity', 'order_lines.meta->unit_cost_at_sale as unit_cost_at_sale']);
        $orders = [];
        foreach ($lines as $line) {
            $orders[(int) $line->order_id] ??= [
                'parent_order_id' => (int) $line->parent_order_id,
                'day' => (new DateTimeImmutable((string) $line->placed_at, new DateTimeZone('UTC')))->setTimezone($zone)->format('Y-m-d'), 'lines' => [],
            ];
            $orders[(int) $line->order_id]['lines'][] = [
                'variant_id' => (int) $line->variant_id, 'quantity' => (int) $line->quantity,
                'cost_at_sale' => is_numeric($line->unit_cost_at_sale) ? (int) $line->unit_cost_at_sale * (int) $line->quantity : null,
            ];
        }

        return $orders;
    }

    public function unitCostsAtSale(array $orderLineIds): array
    {
        $costs = [];
        foreach (array_chunk(array_values(array_unique(array_map('intval', $orderLineIds))), 1000) as $chunk) {
            foreach ($this->db()->table('order_lines')->whereIn('id', $chunk)->get(['id', 'meta']) as $line) {
                $cost = json_decode((string) $line->meta, true)['unit_cost_at_sale'] ?? null;
                $costs[(int) $line->id] = is_numeric($cost) ? (int) $cost : null;
            }
        }

        return $costs;
    }

    private function lines(DateTimeImmutable $from, DateTimeImmutable $to): Builder
    {
        return $this->db()->table('order_lines')
            ->join('orders', 'orders.id', '=', 'order_lines.order_id')
            ->where('orders.order_status', '!=', OrderStatus::Cancelled->value)
            ->where('orders.placed_at', '>=', $this->utc($from))
            ->where('orders.placed_at', '<', $this->utc($to));
    }

    private function utc(DateTimeImmutable $at): string
    {
        return $at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    private function guardRange(DateTimeImmutable $from, DateTimeImmutable $to): void
    {
        if ($to <= $from) {
            throw new InvalidArgumentException('Khoảng thời gian không hợp lệ: "to" phải sau "from".');
        }

        if ($from->diff($to)->days > self::MAX_DAYS) {
            throw new InvalidArgumentException('Khoảng thời gian tối đa '.self::MAX_DAYS.' ngày.');
        }
    }

    /**
     * Kết nối đọc cho thống kê/báo cáo (db-refactor G3): `vanishop.database.report_connection` (vd. `mysql_report` trỏ tới
     * read replica, bật bằng DB_REPORT_CONNECTION) — mặc định kết nối chính.
     */
    private function db(): ConnectionInterface
    {
        return DB::connection(config('vanishop.database.report_connection'));
    }
}
