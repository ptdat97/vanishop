<?php

declare(strict_types=1);

namespace Modules\Inventory\Application;

use Illuminate\Validation\ValidationException;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Inventory\Domain\ReductionCause;
use Modules\Inventory\Persistence\Models\Location;
use Modules\Shared\Context\CurrentContext;

/**
 * Sửa tồn hàng loạt tại một kho cho các variant đã chọn (theo SKU, cả sản phẩm hoặc mọi kết quả lọc): đặt số tồn, cộng/trừ,
 * đặt tồn an toàn. Mỗi variant là một biến động riêng trong sổ (như sửa từng ô); variant không áp được (vd. trừ quá tồn)
 * được bỏ qua và đếm lại, không làm hỏng cả lô.
 */
final class StockBulkEditor
{
    public const array ACTIONS = ['set', 'adjust', 'safety'];

    public const int MAX_VARIANTS = StockGrid::MAX_BULK_VARIANTS;

    public function __construct(
        private readonly StockAdjustmentService $stock,
        private readonly AuditLogger $audit,
        private readonly StockBulkRun $runs,
        private readonly CurrentContext $context,
    ) {}

    /**
     * Quá `StockBulkRun::SYNC_LIMIT` biến thể → chia lô chạy nền (L20); audit ghi một lần lúc gửi. Trả id lượt chạy.
     *
     * @param  list<int>  $variantIds
     * @param  'set'|'adjust'|'safety'  $action
     */
    public function queue(Location $location, array $variantIds, string $action, int $quantity, string $reason, ?ReductionCause $cause = null): string
    {
        if ($action !== 'safety' && ! $location->managesOnHand()) {
            throw ValidationException::withMessages(['location_id' => __('inventory::messages.external_authority', ['authority' => $location->stock_authority])]);
        }
        $ids = array_values(array_unique($variantIds));
        $scope = $this->context->scope();
        $jobs = array_map(fn (array $chunk): ApplyStockChunkJob => new ApplyStockChunkJob('bulk', [
            'location_id' => $location->id, 'variant_ids' => $chunk, 'action' => $action, 'quantity' => $quantity, 'reason' => $reason, 'cause' => $cause?->value,
        ], $scope), array_chunk($ids, StockBulkRun::CHUNK));
        $run = $this->runs->dispatch(__('inventory::messages.bulk_run_label', ['count' => count($ids), 'location' => $location->code]), $jobs);
        $this->audit->record('inventory.stock.bulk', 'location', $location->id, ['location' => $location->code, 'action' => $action, 'quantity' => $quantity, 'reason' => $reason, ...($cause === null ? [] : ['cause' => $cause->value]), 'variants' => count($ids), 'run' => $run]);

        return $run;
    }

    /**
     * @param  list<int>  $variantIds
     * @param  'set'|'adjust'|'safety'  $action
     * @return array{updated: int, unchanged: int, skipped: int}
     */
    public function apply(Location $location, array $variantIds, string $action, int $quantity, string $reason, bool $audit = true, ?ReductionCause $cause = null): array
    {
        if ($action !== 'safety' && ! $location->managesOnHand()) {
            throw ValidationException::withMessages(['location_id' => __('inventory::messages.external_authority', ['authority' => $location->stock_authority])]);
        }

        $result = ['updated' => 0, 'unchanged' => 0, 'skipped' => 0];
        foreach (array_values(array_unique($variantIds)) as $variantId) {
            try {
                $changed = match ($action) {
                    'set' => $this->stock->count($location, $variantId, $quantity, $reason) === StockAdjustmentService::UPDATED,
                    'adjust' => $this->adjust($location, $variantId, $quantity, $reason, $cause),
                    'safety' => $this->stock->setSafetyStock($location, $variantId, $quantity),
                };
                $result[$changed ? 'updated' : 'unchanged']++;
            } catch (ValidationException) {
                $result['skipped']++;
            }
        }

        if ($audit) {
            $this->audit->record('inventory.stock.bulk', 'location', $location->id, ['location' => $location->code, 'action' => $action, 'quantity' => $quantity, 'reason' => $reason, ...($cause === null ? [] : ['cause' => $cause->value]), 'variants' => count($variantIds), ...$result]);
        }

        return $result;
    }

    private function adjust(Location $location, int $variantId, int $delta, string $reason, ?ReductionCause $cause): bool
    {
        if ($delta === 0) {
            return false;
        }
        $this->stock->adjust($location, $variantId, $delta, $reason, $cause);

        return true;
    }
}
