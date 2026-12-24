<?php

declare(strict_types=1);

namespace Modules\Ordering\Application;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Ordering\Contracts\Data\OrderLineComponent;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\StoreCurrency;

/**
 * Lượng bán theo hàng trong kho (ADR-059): SKU thường tính theo dòng đơn, dòng set tách ra từng món đã chụp lúc đặt. Doanh thu
 * dòng set chia cho các món theo giá niêm yết lúc đặt (`list_amount` × số lượng); có món chưa có giá thì chia theo số lượng.
 * Tổng doanh thu sau khi chia luôn bằng doanh thu dòng đơn.
 */
final class StockUnitSales
{
    /**
     * @param  list<int>|null  $productIds  null = mọi sản phẩm; với set là sản phẩm của **món**
     * @param  bool  $exchanges  tính cả đơn thay thế khi đổi hàng
     * @return list<array{variant_id: int, product_id: int|null, sku: string, product_name: string, quantity: int, set_quantity: int, revenue: int, set_revenue: int}>
     */
    public function between(DateTimeImmutable $from, DateTimeImmutable $to, ?array $productIds = null, bool $exchanges = true): array
    {
        if ($productIds === []) {
            return [];
        }

        /** @var array<int, array{variant_id: int, product_id: int|null, sku: string, product_name: string, quantity: int, set_quantity: int, revenue: int, set_revenue: int}> $sales */
        $sales = [];
        $singles = $this->lines($from, $to, $exchanges)
            ->whereNotExists(fn (Builder $query) => $query->from('order_line_components')->whereColumn('order_line_components.order_line_id', 'order_lines.id'))
            ->when($productIds !== null, fn (Builder $query) => $query->whereIn('order_lines.product_id', (array) $productIds))
            ->groupBy('order_lines.variant_id')
            ->selectRaw('order_lines.variant_id, max(order_lines.product_id) as product_id, max(order_lines.sku) as sku, max(order_lines.product_name) as product_name, sum(order_lines.quantity) as quantity, sum('.StoreCurrency::amountSql('order_lines.total_amount', 'orders.currency_code').') as revenue');
        foreach ($singles->get() as $row) {
            $this->add($sales, $row, (int) $row->quantity, (int) $row->revenue, false);
        }

        $parts = $this->lines($from, $to, $exchanges)
            ->join('order_line_components', 'order_line_components.order_line_id', '=', 'order_lines.id')
            // Giữ mọi món của set có món cần tìm: chia tiền cần đủ trọng số.
            ->when($productIds !== null, fn (Builder $query) => $query->whereExists(fn (Builder $wanted) => $wanted->from('order_line_components as wanted')
                ->whereColumn('wanted.order_line_id', 'order_lines.id')->whereIn('wanted.product_id', (array) $productIds)))
            ->orderBy('order_lines.id')->orderBy('order_line_components.id')
            ->select(['order_lines.id as line_id', 'order_lines.quantity as sets', 'order_line_components.variant_id', 'order_line_components.product_id',
                'order_line_components.sku', 'order_line_components.product_name', 'order_line_components.quantity', 'order_line_components.list_amount'])
            ->selectRaw(StoreCurrency::amountSql('order_lines.total_amount', 'orders.currency_code').' as total_amount');
        /** @var list<object> $line */
        $line = [];
        foreach ($parts->cursor() as $part) {
            if ($line !== [] && $line[0]->line_id !== $part->line_id) {
                $this->addSet($sales, $line, $productIds);
                $line = [];
            }
            $line[] = $part;
        }
        if ($line !== []) {
            $this->addSet($sales, $line, $productIds);
        }
        usort($sales, fn (array $a, array $b): int => [$b['quantity'], $a['variant_id']] <=> [$a['quantity'], $b['variant_id']]);

        return $sales;
    }

    /**
     * @param  array<int, array{variant_id: int, product_id: int|null, sku: string, product_name: string, quantity: int, set_quantity: int, revenue: int, set_revenue: int}>  $sales
     * @param  non-empty-list<object>  $parts  mọi món của một dòng set
     * @param  list<int>|null  $productIds
     */
    private function addSet(array &$sales, array $parts, ?array $productIds): void
    {
        $units = OrderLineComponent::unitWeights(array_map(fn (object $part): OrderLineComponent => new OrderLineComponent((int) $part->variant_id, (int) $part->product_id, (string) $part->sku,
            (string) $part->product_name, (int) $part->quantity, listAmount: $part->list_amount === null ? null : (int) $part->list_amount), $parts));
        $weights = array_map(fn (object $part): int => $units[(int) $part->variant_id] * (int) $part->quantity, $parts);
        $shares = Money::of((int) $parts[0]->total_amount, StoreCurrency::code())->allocate($weights);
        foreach ($parts as $index => $part) {
            if ($productIds === null || in_array((int) $part->product_id, $productIds, true)) {
                $this->add($sales, $part, (int) $part->quantity * (int) $part->sets, $shares[$index]->amount, true);
            }
        }
    }

    /**
     * @param  array<int, array{variant_id: int, product_id: int|null, sku: string, product_name: string, quantity: int, set_quantity: int, revenue: int, set_revenue: int}>  $sales
     */
    private function add(array &$sales, object $row, int $quantity, int $revenue, bool $inSet): void
    {
        $id = (int) $row->variant_id;
        $sales[$id] ??= [
            'variant_id' => $id, 'product_id' => $row->product_id === null ? null : (int) $row->product_id, 'sku' => (string) $row->sku, 'product_name' => (string) $row->product_name,
            'quantity' => 0, 'set_quantity' => 0, 'revenue' => 0, 'set_revenue' => 0,
        ];
        $sales[$id]['quantity'] += $quantity;
        $sales[$id]['revenue'] += $revenue;
        if ($inSet) {
            $sales[$id]['set_quantity'] += $quantity;
            $sales[$id]['set_revenue'] += $revenue;
        }
    }

    private function lines(DateTimeImmutable $from, DateTimeImmutable $to, bool $exchanges): Builder
    {
        return $this->db()->table('order_lines')
            ->join('orders', 'orders.id', '=', 'order_lines.order_id')
            ->where('orders.order_status', '!=', OrderStatus::Cancelled->value)
            ->where('orders.placed_at', '>=', $this->utc($from))
            ->where('orders.placed_at', '<', $this->utc($to))
            ->where('order_lines.quantity', '>', 0)
            ->when(! $exchanges, fn (Builder $query) => $query->where('orders.source', '!=', 'exchange'));
    }

    private function utc(DateTimeImmutable $at): string
    {
        return $at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    private function db(): ConnectionInterface
    {
        return DB::connection(config('vanishop.database.report_connection'));
    }
}
