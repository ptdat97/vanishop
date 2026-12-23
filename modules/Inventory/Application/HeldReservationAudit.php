<?php

declare(strict_types=1);

namespace Modules\Inventory\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Inventory\Contracts\HeldReservations;
use Modules\Inventory\Domain\ReservationStatus;
use Modules\Inventory\Persistence\Models\InventoryReconciliation;
use Modules\Inventory\Persistence\Models\InventoryReconciliationLine;
use Modules\Inventory\Persistence\Models\StockReservation;
use Modules\Shared\Contracts\Metrics;

/**
 * Hàng giữ mồ côi (docs/08-inventory/inventory.md §6): `reserved` vẫn khớp hàng giữ nên StockVerifier không thấy lệch.
 */
final class HeldReservationAudit implements HeldReservations
{
    private const int CHUNK = 500;

    public function __construct(private readonly Metrics $metrics) {}

    public function active(string $afterKey, int $limit): array
    {
        return StockReservation::query()->toBase()->where('status', ReservationStatus::Active->value)->where('reservation_key', '>', $afterKey)
            ->groupBy('reservation_key')->orderBy('reservation_key')->limit($limit)
            ->selectRaw('reservation_key, count(*) - count(expires_at) as without_expiry')->pluck('without_expiry', 'reservation_key')
            ->map(fn (mixed $count): bool => (int) $count > 0)->all();
    }

    public function reportOrphans(int $checked, array $orphans): int
    {
        /** @var array<string, array{location_id: int, variant_id: int, quantity: int, keys: list<string>, labels: list<string>}> $held */
        $held = [];
        foreach (array_chunk(array_keys($orphans), self::CHUNK) as $keys) {
            $rows = StockReservation::query()->where('status', ReservationStatus::Active)->whereIn('reservation_key', $keys)->orderBy('id')->get();
            foreach ($rows as $row) {
                $pair = "{$row->location_id}:{$row->variant_id}";
                $held[$pair] ??= ['location_id' => $row->location_id, 'variant_id' => $row->variant_id, 'quantity' => 0, 'keys' => [], 'labels' => []];
                $held[$pair]['quantity'] += $row->quantity;
                $held[$pair]['keys'][] = $row->reservation_key;
                $held[$pair]['labels'][] = $orphans[$row->reservation_key];
            }
        }

        DB::transaction(function () use ($checked, $held): void {
            $runId = (int) DB::table('inventory_reconciliations')->insertGetId([
                'source' => InventoryReconciliation::SOURCE_ORPHAN_HOLDS, 'checked' => $checked, 'discrepancies' => count($held),
                'started_at' => now(), 'finished_at' => now(),
            ]);
            DB::table('inventory_reconciliation_lines')->insert(array_map(fn (array $line): array => [
                'reconciliation_id' => $runId, 'location_id' => $line['location_id'], 'variant_id' => $line['variant_id'],
                'classification' => InventoryReconciliationLine::CLASSIFICATION_ORPHAN_HOLD,
                'expected' => 0, 'actual' => $line['quantity'], 'difference' => -$line['quantity'],
                'note' => Str::limit(implode(', ', array_unique($line['labels'])), 250, '…'),
                'reservation_keys' => json_encode(array_values(array_unique($line['keys'])), JSON_THROW_ON_ERROR), 'detected_at' => now(),
            ], array_values($held)));
        }, attempts: 3);
        $this->metrics->increment('inventory.reconciliation_mismatch', count($held), InventoryReconciliation::SOURCE_ORPHAN_HOLDS);

        return count($held);
    }
}
