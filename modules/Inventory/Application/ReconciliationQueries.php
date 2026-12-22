<?php

declare(strict_types=1);

namespace Modules\Inventory\Application;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Inventory\Persistence\Models\InventoryReconciliation;
use Modules\Inventory\Persistence\Models\InventoryReconciliationLine;
use Modules\Inventory\Persistence\Models\Location;
use Modules\Shared\Http\ListSort;
use Modules\Shared\Support\StoreClock;

/**
 * Truy vấn đọc cho màn hình "Đối soát tồn kho" trong Admin (roadmap Phase 3).
 */
final class ReconciliationQueries
{
    public function __construct(private readonly VariantDirectory $variants) {}

    /**
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function page(int $perPage, ?string $source = null, bool $onlyOpen = false, ?ListSort $sort = null): LengthAwarePaginator
    {
        $query = InventoryReconciliation::query()
            ->when($source !== null, fn (Builder $query) => $query->where('source', $source))
            ->when($onlyOpen, fn (Builder $query) => $query->whereColumn('repaired', '<', 'discrepancies'));

        return ($sort === null ? $query->orderByDesc('id') : $sort->apply($query))->paginate($perPage)->withQueryString()
            ->through(fn (InventoryReconciliation $run): array => $this->run($run));
    }

    /**
     * Nguồn đã có phiên đối soát (bộ lọc Nguồn): mã → nhãn.
     *
     * @return array<string, string>
     */
    public function sources(): array
    {
        return InventoryReconciliation::query()->distinct()->orderBy('source')->pluck('source')
            ->mapWithKeys(fn (string $source): array => [$source => $this->sourceLabel($source)])->all();
    }

    private function sourceLabel(string $source): string
    {
        return match ($source) {
            InventoryReconciliation::SOURCE_INTERNAL_VERIFY => __('inventory::texts.reconciliation_queries.internal_reconciliation_vaniinventoryverify'),
            InventoryReconciliation::SOURCE_ORPHAN_HOLDS => __('inventory::texts.reconciliation_queries.orphan_holds'),
            default => __('inventory::texts.reconciliation_queries.external_source_source', ['source' => $source]),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function run(InventoryReconciliation $run): array
    {
        return [
            'id' => $run->id,
            'source' => $run->source,
            'source_label' => $this->sourceLabel($run->source),
            'checked' => $run->checked,
            'discrepancies' => $run->discrepancies,
            'repaired' => $run->repaired,
            'open' => $run->discrepancies - $run->repaired,
            'started_at' => $this->formatDate($run->started_at),
            'finished_at' => $this->formatDate($run->finished_at),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function lines(int $reconciliationId): array
    {
        $rows = InventoryReconciliationLine::query()->where('reconciliation_id', $reconciliationId)->orderBy('id')->get();
        $variants = $this->variants->find($rows->pluck('variant_id')->all());
        $locations = Location::query()->pluck('code', 'id');

        return $rows->map(fn (InventoryReconciliationLine $line): array => [
            'id' => $line->id,
            'location' => $locations[$line->location_id] ?? (string) $line->location_id,
            'sku' => $variants[$line->variant_id]->sku ?? '#'.$line->variant_id,
            'classification' => $line->classification,
            'expected' => $line->expected,
            'actual' => $line->actual,
            'difference' => $line->difference,
            'note' => $line->note,
            'detected_at' => $this->formatDate($line->detected_at),
            'resolved_at' => $this->formatDate($line->resolved_at),
            'resolution' => $line->resolution,
        ])->all();
    }

    private function formatDate(mixed $date): ?string
    {
        return StoreClock::format($date);
    }
}
