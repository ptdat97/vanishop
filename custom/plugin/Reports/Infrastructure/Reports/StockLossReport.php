<?php

declare(strict_types=1);

namespace Plugin\Reports\Infrastructure\Reports;

use Modules\Extension\Contracts\Data\Column;
use Modules\Extension\Contracts\Data\Metric;
use Modules\Extension\Contracts\Data\ReportPeriod;
use Modules\Extension\Contracts\Data\ReportResult;
use Modules\Extension\Contracts\Data\Table;
use Modules\Extension\Contracts\ReportProvider;
use Modules\Extension\Facades\Hook;
use Modules\Inventory\Contracts\StockJournal;
use Plugin\Reports\Infrastructure\GrossProfit;
use Plugin\Reports\Infrastructure\StockVelocity;
use Plugin\Reports\ReportsServiceProvider;

/**
 * Hao hụt: tồn giảm ngoài bán hàng theo SKU và loại lý do, mất nhiều nhất đứng trước. Có nguồn giá vốn thì thêm giá trị theo
 * giá vốn hiện tại; SKU chưa có giá vốn để trống.
 */
final class StockLossReport implements ReportProvider
{
    private const int MAX_ROWS = 200;

    private const array CAUSES = ['damaged', 'lost', 'sample', 'count', 'other'];

    public function __construct(private readonly StockJournal $journal, private readonly StockVelocity $variants, private readonly GrossProfit $costs) {}

    public function key(): string
    {
        return 'stock-loss';
    }

    public function label(): string
    {
        return __('vani-reports::texts.stock_loss_report.label');
    }

    public function description(): string
    {
        return __('vani-reports::texts.stock_loss_report.description');
    }

    public function permission(): string
    {
        return ReportsServiceProvider::PERMISSION;
    }

    public function run(ReportPeriod $period): ReportResult
    {
        $text = fn (string $key, array $replace = []): string => __("vani-reports::texts.stock_loss_report.{$key}", $replace);
        $losses = $this->journal->reductions($period->from, $period->to);
        $withValue = $this->costs->hasCostSource();
        $costs = $withValue ? (array) Hook::filter('vani.pricing.unit_costs', [], array_keys($losses)) : [];

        $rows = [];
        foreach ($losses as $variantId => $causes) {
            $total = array_sum($causes);
            $rows[$variantId] = [...array_replace(array_fill_keys(self::CAUSES, 0), $causes), 'total' => $total, 'value' => isset($costs[$variantId]) ? $costs[$variantId] * $total : null];
        }
        $totals = array_map(fn (string $cause): int => array_sum(array_column($rows, $cause)), array_combine(self::CAUSES, self::CAUSES));
        $value = array_sum(array_column($rows, 'value'));
        $uncosted = count(array_filter($rows, fn (array $row): bool => $row['value'] === null));
        uksort($rows, fn (int $a, int $b): int => [$rows[$b]['value'] ?? 0, $rows[$b]['total'], $a] <=> [$rows[$a]['value'] ?? 0, $rows[$a]['total'], $b]);
        $count = count($rows);
        $rows = array_slice($rows, 0, self::MAX_ROWS, preserve_keys: true);
        $labels = $this->variants->labels(array_keys($rows));

        $columns = [new Column('sku', $text('sku')), new Column('product', $text('product')),
            ...array_map(fn (string $cause): Column => new Column($cause, $text($cause), 'number'), self::CAUSES), new Column('total', $text('total'), 'number')];
        $summary = [new Metric($text('total_units'), array_sum($totals), 'number', $count > self::MAX_ROWS ? $text('showing_top', ['count' => self::MAX_ROWS]) : null)];
        if ($withValue) {
            $columns[] = new Column('value', $text('value'), 'money');
            $summary[] = new Metric($text('value'), $value, 'money', $uncosted > 0 ? $text('uncosted', ['count' => $uncosted]) : null);
        }
        foreach (['damaged', 'lost', 'sample', 'count'] as $cause) {
            $summary[] = new Metric($text($cause), $totals[$cause], 'number');
        }

        return new ReportResult(new Table($columns, array_map(fn (int $variantId, array $row): array => [
            'sku' => $labels[$variantId]['sku'] ?? (string) $variantId, 'product' => $labels[$variantId]['product'] ?? '', ...($withValue ? $row : array_diff_key($row, ['value' => true])),
        ], array_keys($rows), array_values($rows))), $summary);
    }
}
