<?php

declare(strict_types=1);

namespace Modules\Inventory\Application;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\Contracts\StockJournal;
use Modules\Inventory\Domain\MovementType;
use Modules\Inventory\Domain\ReductionCause;
use Modules\Inventory\Persistence\Models\Location;
use Modules\Inventory\Persistence\Models\StockMovement;
use Modules\Shared\Support\StoreClock;

/**
 * Truy vấn đọc cho màn hình tồn kho trong Admin.
 */
final class StockQueries implements StockJournal
{
    /**
     * Mọi location (kể cả không phục vụ online — cửa hàng vẫn có tồn).
     *
     * @return list<Location>
     */
    public function locations(): array
    {
        return Location::query()
            ->orderByDesc('priority')->orderBy('code')
            ->get()->all();
    }

    /**
     * Số bán được online của mọi variant có tồn: Σ max(0, tồn − giữ − an toàn) trên các kho đang giao online — một truy
     * vấn gộp, không phụ thuộc số variant (lưới tồn, Tổng quan). Variant không có mặt = 0.
     *
     * @param  list<int>  $locationIds  kho đang giao online
     * @return array<int, int> variant id => số bán được (> 0)
     */
    public function sellableByVariant(array $locationIds): array
    {
        if ($locationIds === []) {
            return [];
        }

        return DB::table('stock_levels')->whereIn('location_id', $locationIds)
            // So sánh, không trừ: cột UNSIGNED trên MySQL — `on_hand - reserved - safety_stock` âm (tồn an toàn > tồn) làm cả
            // truy vấn lỗi 1690. Phép trừ trong sum() chỉ chạy trên dòng đã lọc (luôn dương).
            ->whereRaw('on_hand > reserved + safety_stock')
            ->groupBy('variant_id')
            ->selectRaw('variant_id, sum(on_hand - reserved - safety_stock) as sellable')
            ->pluck('sellable', 'variant_id')
            ->map(fn (mixed $sellable): int => (int) $sellable)
            ->all();
    }

    /**
     * @param  list<int>  $variantIds
     * @return array<string, array{on_hand: int, reserved: int, safety_stock: int, available: int}> "loc:variant" => số liệu
     */
    public function levels(array $variantIds): array
    {
        return DB::table('stock_levels')->whereIn('variant_id', $variantIds)->get()
            ->mapWithKeys(fn (object $row): array => [$row->location_id.':'.$row->variant_id => [
                'on_hand' => (int) $row->on_hand,
                'reserved' => (int) $row->reserved,
                'safety_stock' => (int) $row->safety_stock,
                'available' => (int) $row->on_hand - (int) $row->reserved - (int) $row->safety_stock,
            ]])
            ->all();
    }

    public function movements(int $variantId, int $limit = 100, ?int $locationId = null): array
    {
        return $this->movementRows($this->movementsOf($variantId, $locationId)->limit(max(1, min($limit, self::MAX_ENTRIES)))->get());
    }

    /**
     * Thẻ kho của SKU cho Admin: mới nhất trước, phân trang, lọc theo kho và loại biến động.
     *
     * @return LengthAwarePaginator<int, array{id: int, at: ?string, location: string, type: string, on_hand_delta: int, reserved_delta: int, on_hand_after: int, reserved_after: int, cause: ?string, reason: ?string, reference: ?string, actor: ?string}> dòng như `movements()`
     */
    public function movementPage(int $variantId, ?int $locationId, ?MovementType $type, int $perPage): LengthAwarePaginator
    {
        $page = $this->movementsOf($variantId, $locationId)->when($type !== null, fn (Builder $query) => $query->where('type', $type))->paginate($perPage)->withQueryString();

        return $page->setCollection(collect($this->movementRows($page->getCollection())));
    }

    /**
     * @return EloquentBuilder<StockMovement>
     */
    private function movementsOf(int $variantId, ?int $locationId): EloquentBuilder
    {
        return StockMovement::query()->where('variant_id', $variantId)
            ->when($locationId !== null, fn (Builder $query) => $query->where('location_id', $locationId))->orderByDesc('id');
    }

    /**
     * @param  Collection<int, StockMovement>  $movements
     * @return list<array{id: int, at: ?string, location: string, type: string, on_hand_delta: int, reserved_delta: int, on_hand_after: int, reserved_after: int, cause: ?string, reason: ?string, reference: ?string, actor: ?string}>
     */
    private function movementRows(Collection $movements): array
    {
        $codes = Location::query()->pluck('code', 'id');

        return $movements
            ->map(fn (StockMovement $movement): array => [
                'id' => $movement->id,
                'at' => StoreClock::format($movement->created_at, 'datetime_seconds'),
                'location' => $codes[$movement->location_id] ?? (string) $movement->location_id,
                'type' => $movement->type->value,
                'on_hand_delta' => $movement->on_hand_delta,
                'reserved_delta' => $movement->reserved_delta,
                'on_hand_after' => $movement->on_hand_after,
                'reserved_after' => $movement->reserved_after,
                'cause' => $movement->cause?->value,
                'reason' => $movement->reason,
                'reference' => $movement->reference,
                'actor' => $movement->actor_type === null ? null : $movement->actor_type.($movement->actor_id !== null ? '#'.$movement->actor_id : ''),
            ])->values()->all();
    }

    public function reductions(DateTimeInterface $from, DateTimeInterface $to): array
    {
        $reductions = [];
        $rows = DB::table('stock_movements')->whereIn('cause', array_column(ReductionCause::cases(), 'value'))
            ->where('created_at', '>=', CarbonImmutable::instance($from)->utc())->where('created_at', '<', CarbonImmutable::instance($to)->utc())
            ->groupBy('variant_id', 'cause')->orderBy('variant_id')->selectRaw('variant_id, cause, -sum(on_hand_delta) as units')->get();
        foreach ($rows as $row) {
            $reductions[(int) $row->variant_id][(string) $row->cause] = (int) $row->units;
        }

        return $reductions;
    }

    public function increases(int $afterMovementId, int $limit = self::MAX_ENTRIES): array
    {
        return StockMovement::query()->where('id', '>', $afterMovementId)->where('on_hand_delta', '>', 0)
            ->whereIn('type', [MovementType::Receive, MovementType::Adjust, MovementType::Sync])
            // Phần bù của sản phẩm không theo dõi tồn không phải hàng về, không phát StockAdjusted.
            ->where(fn (Builder $query) => $query->whereNull('reason')->orWhere('reason', '!=', ReservationService::UNTRACKED_TOP_UP))
            ->orderBy('id')->limit(max(1, min($limit, self::MAX_ENTRIES)))->get(['id', 'variant_id', 'type', 'on_hand_delta'])
            ->map(fn (StockMovement $movement): array => ['id' => $movement->id, 'variant_id' => $movement->variant_id, 'type' => $movement->type->value, 'on_hand_delta' => $movement->on_hand_delta])
            ->values()->all();
    }
}
