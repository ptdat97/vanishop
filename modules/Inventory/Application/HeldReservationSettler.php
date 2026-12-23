<?php

declare(strict_types=1);

namespace Modules\Inventory\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Inventory\Contracts\Data\HeldAction;
use Modules\Inventory\Contracts\Data\ReservedLine;
use Modules\Inventory\Contracts\InventoryReservation;
use Modules\Inventory\Contracts\ReservationOwner;
use Modules\Inventory\Domain\ReservationStatus;
use Modules\Inventory\Persistence\Models\InventoryReconciliation;
use Modules\Inventory\Persistence\Models\InventoryReconciliationLine;
use Modules\Inventory\Persistence\Models\StockReservation;

/**
 * Nhân viên xử lý hàng giữ mồ côi từ màn Đối soát tồn kho: nhả (đơn đã huỷ) hoặc trừ kho (đơn đã giao/hoàn tất). Trạng thái
 * đơn được khoá và kiểm lại lúc bấm; bấm hai lần chỉ làm một lần.
 */
final class HeldReservationSettler
{
    public function __construct(
        private readonly ReservationOwner $owner,
        private readonly InventoryReservation $reservations,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return bool false = khoá không còn giữ hàng (đã xử lý trước đó)
     *
     * @throws ValidationException khoá không thuộc phiên, hoặc đơn không còn ở trạng thái cho phép
     */
    public function settle(InventoryReconciliation $run, string $key, HeldAction $action): bool
    {
        if (! $run->lines()->whereJsonContains('reservation_keys', $key)->exists()) {
            throw ValidationException::withMessages(['key' => __('inventory::messages.hold_not_in_run')]);
        }

        return DB::transaction(function () use ($run, $key, $action): bool {
            if ($this->owner->lockAction($key) !== $action) {
                throw ValidationException::withMessages(['action' => __('inventory::messages.hold_action_changed')]);
            }
            $held = $this->reservations->reservedLines($key);
            if ($held !== []) {
                match ($action) {
                    HeldAction::Release => $this->reservations->release($key, 'orphan_hold_released'),
                    HeldAction::Commit => $this->reservations->commit($key),
                };
                $this->audit->record($action === HeldAction::Release ? 'inventory.hold.released' : 'inventory.hold.committed', 'inventory_reconciliation', $run->id, [
                    'reservation_key' => $key,
                    'lines' => array_map(fn (ReservedLine $line): array => ['location_id' => $line->locationId, 'variant_id' => $line->variantId, 'quantity' => $line->quantity], $held),
                ]);
            }
            $this->resolveLines($key);

            return $held !== [];
        }, attempts: 3);
    }

    /**
     * Đóng dòng chênh lệch (của mọi phiên) khi không khoá nào của dòng còn giữ SKU đó ở kho đó.
     */
    private function resolveLines(string $key): void
    {
        $lines = InventoryReconciliationLine::query()->where('classification', InventoryReconciliationLine::CLASSIFICATION_ORPHAN_HOLD)
            ->whereNull('resolved_at')->whereJsonContains('reservation_keys', $key)->orderBy('id')->lockForUpdate()->get();
        foreach ($lines as $line) {
            $stillHeld = StockReservation::query()->where('status', ReservationStatus::Active)->whereIn('reservation_key', $line->reservation_keys ?? [])
                ->where('location_id', $line->location_id)->where('variant_id', $line->variant_id)->exists();
            if ($stillHeld) {
                continue;
            }
            $line->update(['resolved_at' => now(), 'resolution' => InventoryReconciliationLine::RESOLUTION_SETTLED]);
            InventoryReconciliation::query()->whereKey($line->reconciliation_id)->increment('repaired');
        }
    }
}
