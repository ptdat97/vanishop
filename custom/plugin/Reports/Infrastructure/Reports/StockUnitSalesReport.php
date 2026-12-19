<?php

declare(strict_types=1);

namespace Plugin\Reports\Infrastructure\Reports;

use Modules\Extension\Contracts\Data\Column;
use Modules\Extension\Contracts\Data\Metric;
use Modules\Extension\Contracts\Data\ReportPeriod;
use Modules\Extension\Contracts\Data\ReportResult;
use Modules\Extension\Contracts\Data\Table;
use Modules\Extension\Contracts\ReportProvider;
use Modules\Ordering\Contracts\OrderStatistics;
use Plugin\Reports\Infrastructure\StockVelocity;
use Plugin\Reports\ReportsServiceProvider;

/**
 * Bán theo món (ADR-059): mỗi SKU trong kho bán lẻ bao nhiêu, bán trong set bao nhiêu, doanh thu gồm phần chia từ giá set.
 */
final class StockUnitSalesReport implements ReportProvider
{
    private const int MAX_ROWS = 500;

    public function __construct(private readonly OrderStatistics $orders, private readonly StockVelocity $velocity) {}

    public function key(): string
    {
        return 'stock-unit-sales';
    }

    public function label(): string
    {
        return __('vani-reports::texts.stock_unit_sales_report.label');
    }

    public function description(): string
    {
        return __('vani-reports::texts.stock_unit_sales_report.description');
    }

    public function permission(): string
    {
        return ReportsServiceProvider::PERMISSION;
    }

    public function run(ReportPeriod $period): ReportResult
    {
        $text = fn (string $key, array $replace = []): string => __("vani-reports::texts.stock_unit_sales_report.{$key}", $replace);
        $sales = $this->orders->stockUnitSales($period->from, $period->to);
        $units = array_sum(array_column($sales, 'quantity'));
        $inSets = array_sum(array_column($sales, 'set_quantity'));
        $rows = array_slice($sales, 0, self::MAX_ROWS);
        $labels = $this->velocity->labels(array_column($rows, 'variant_id'));

        return new ReportResult(
            new Table(
                [
                    new Column('sku', $text('sku')), new Column('product', $text('product')), new Column('single', $text('single'), 'number'),
                    new Column('in_sets', $text('in_sets'), 'number'), new Column('total', $text('total'), 'number'), new Column('revenue', __('vani-reports::texts.common.revenue'), 'money'),
                ],
                // SKU đã xoá khỏi catalog: dùng tên chụp trên đơn.
                array_map(fn (array $row): array => [
                    'sku' => $labels[$row['variant_id']]['sku'] ?? $row['sku'], 'product' => $labels[$row['variant_id']]['product'] ?? $row['product_name'],
                    'single' => $row['quantity'] - $row['set_quantity'], 'in_sets' => $row['set_quantity'], 'total' => $row['quantity'], 'revenue' => $row['revenue'],
                ], $rows),
            ),
            [
                new Metric($text('total'), $units, 'number'),
                new Metric($text('in_sets'), $inSets, 'number', $units === 0 ? null : $text('share', ['percent' => round($inSets * 100 / $units, 1)])),
                new Metric($text('skus'), count($sales), 'number', count($sales) > self::MAX_ROWS ? $text('showing_top', ['count' => self::MAX_ROWS]) : null),
            ],
        );
    }
}
