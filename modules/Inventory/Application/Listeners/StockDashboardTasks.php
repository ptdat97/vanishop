<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Listeners;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Modules\Inventory\Application\LowStockThreshold;
use Modules\Inventory\Application\ReconciliationQueries;
use Modules\Inventory\Application\StockGrid;
use Modules\Inventory\Persistence\Models\InventoryReconciliation;

/**
 * Ô "Việc cần làm" của tồn kho (0.3.101): biến thể đang bán đã hết hàng / sắp hết (≤ ngưỡng) ở kho giao online. Tính trên
 * lưới tồn (truy vấn gộp trên mọi biến thể) nên nhớ 5 phút. Lệch tồn: mỗi nguồn đối soát còn lệch một ô, mở thẳng phiên đó.
 */
final class StockDashboardTasks
{
    public const string CACHE_KEY = 'vani:dashboard:stock-counts';

    public function __construct(private readonly StockGrid $grid, private readonly LowStockThreshold $threshold, private readonly ReconciliationQueries $reconciliations) {}

    /**
     * @return list<array{key: string, label: string, count: int, url: string, tone: string, hint: string, order: int}>
     */
    public function __invoke(): array
    {
        if (! Gate::allows('inventory.view')) {
            return [];
        }
        $counts = Cache::remember(self::CACHE_KEY, 300, fn (): array => $this->grid->attentionCounts());
        $url = fn (string $filter): string => route('admin.inventory.stock.index', ['filter' => $filter]);

        return [...$this->mismatches(),
            ['key' => 'stock.out', 'label' => __('inventory::texts.stock_dashboard_tasks.out_stock'), 'count' => $counts['out'], 'url' => $url('out'), 'tone' => 'danger', 'hint' => __('inventory::texts.stock_dashboard_tasks.variants_sale_updated_every_5'), 'order' => 70],
            ['key' => 'stock.low', 'label' => __('inventory::texts.stock_dashboard_tasks.low_stock'), 'count' => $counts['low'], 'url' => $url('low'), 'tone' => 'warning', 'hint' => __('inventory::texts.stock_dashboard_tasks.most').$this->threshold->storeDefault().__('inventory::texts.stock_dashboard_tasks.sellable_products'), 'order' => 71],
        ];
    }

    /**
     * @return list<array{key: string, label: string, count: int, url: string, tone: string, hint: string, order: int}>
     */
    private function mismatches(): array
    {
        return array_map(fn (array $run): array => [
            'key' => "stock.mismatch.{$run['source']}", 'label' => __('inventory::texts.stock_dashboard_tasks.mismatch'), 'count' => $run['open'],
            'url' => route('admin.inventory.reconciliations.show', $run['id']), 'tone' => 'danger', 'order' => 69,
            'hint' => match ($run['source']) {
                InventoryReconciliation::SOURCE_INTERNAL_VERIFY => __('inventory::texts.stock_dashboard_tasks.mismatch_ledger'),
                InventoryReconciliation::SOURCE_ORPHAN_HOLDS => __('inventory::texts.stock_dashboard_tasks.mismatch_holds'),
                default => __('inventory::texts.reconciliation_queries.external_source_source', ['source' => $run['source']]),
            },
        ], $this->reconciliations->currentMismatches());
    }
}
