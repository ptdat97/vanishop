<?php

declare(strict_types=1);

namespace Modules\Inventory\Application;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Inventory\Contracts\ReservationOwner;
use Modules\Inventory\Domain\ReservationStatus;
use Modules\Inventory\Persistence\Models\InventoryReconciliation;
use Modules\Inventory\Persistence\Models\InventoryReconciliationLine;
use Modules\Inventory\Persistence\Models\Location;
use Modules\Inventory\Persistence\Models\StockReservation;
use Modules\Shared\Http\ListSort;
use Modules\Shared\Support\StoreClock;

/**
 * Truy vấn đọc cho màn hình "Đối soát tồn kho" trong Admin (roadmap Phase 3).
 */
final class ReconciliationQueries
{
    public function __construct(private readonly VariantDirectory $variants, private readonly ReservationOwner $owner) {}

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
     * Chênh lệch còn mở lúc này: chỉ phiên mới nhất của mỗi nguồn. Phiên cũ không tự đóng khi lần chạy sau đã khớp.
     *
     * @return list<array{id: int, source: string, open: int}>
     */
    public function currentMismatches(): array
    {
        return InventoryReconciliation::query()
            ->whereIn('id', InventoryReconciliation::query()->selectRaw('max(id)')->whereNotNull('finished_at')->groupBy('source'))
            ->whereColumn('repaired', '<', 'discrepancies')->orderBy('id')->get()
            ->map(fn (InventoryReconciliation $run): array => ['id' => $run->id, 'source' => $run->source, 'open' => $run->discrepancies - $run->repaired])->all();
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

    /**
     * Đơn còn giữ hàng trong các dòng của phiên, theo hàng giữ lúc này (đơn đã xử lý thì không còn). Khoá không có đơn vẫn
     * hiện nhưng không có thao tác.
     *
     * @return list<array{key: string, label: string, status: string|null, url: string|null, items: string, action: string|null}>
     */
    public function holds(int $reconciliationId): array
    {
        $keys = InventoryReconciliationLine::query()->where('reconciliation_id', $reconciliationId)->whereNull('resolved_at')->whereNotNull('reservation_keys')
            ->pluck('reservation_keys')->flatten()->unique()->values()->all();
        if ($keys === []) {
            return [];
        }
        $held = StockReservation::query()->where('status', ReservationStatus::Active)->whereIn('reservation_key', $keys)->orderBy('id')->get();
        $variants = $this->variants->find($held->pluck('variant_id')->unique()->values()->all());
        $owners = $this->owner->describe($held->pluck('reservation_key')->unique()->values()->all());
        $holds = [];
        foreach ($held->groupBy('reservation_key') as $key => $rows) {
            $owner = $owners[$key] ?? null;
            $holds[] = [
                'key' => (string) $key,
                'label' => $owner->label ?? (string) $key,
                'status' => $owner?->status,
                'url' => $owner?->url,
                'items' => $rows->groupBy('variant_id')->map(fn (Collection $of, int|string $id): string => ($variants[(int) $id]->sku ?? '#'.$id).' × '.$of->sum('quantity'))->implode(', '),
                'action' => $owner?->action?->value,
            ];
        }

        return $holds;
    }

    private function formatDate(mixed $date): ?string
    {
        return StoreClock::format($date);
    }
}
