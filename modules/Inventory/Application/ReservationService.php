<?php

declare(strict_types=1);

namespace Modules\Inventory\Application;

use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Inventory\Contracts\Data\ReservationRequest;
use Modules\Inventory\Contracts\Data\ReservedLine;
use Modules\Inventory\Contracts\InventoryReservation;
use Modules\Inventory\Contracts\StockUnavailable;
use Modules\Inventory\Domain\Allocation;
use Modules\Inventory\Domain\InsufficientStock;
use Modules\Inventory\Domain\MovementType;
use Modules\Inventory\Domain\ReservationStatus;
use Modules\Inventory\Domain\StockLevel;
use Modules\Inventory\Events\AvailabilityChanged;
use Modules\Inventory\Events\StockCommitted;
use Modules\Inventory\Events\StockReleased;
use Modules\Inventory\Events\StockReserved;
use Modules\Inventory\Persistence\Models\Location;
use Modules\Inventory\Persistence\Models\StockLevelRecord;
use Modules\Inventory\Persistence\Models\StockReservation;
use Modules\Shared\Contracts\Metrics;

/**
 * Giữ hàng atomic (invariant Core — rule R14): khoá dòng tồn theo thứ tự cố định, kiểm ATS,
 * ghi reservation + sổ biến động trong một transaction.
 *
 * @see docs/08-inventory/inventory.md §4
 */
final class ReservationService implements InventoryReservation
{
    /** Lý do của biến động bù tồn cho sản phẩm không theo dõi tồn. */
    public const string UNTRACKED_TOP_UP = 'untracked_top_up';

    public function __construct(
        private readonly StockLedger $ledger,
        private readonly OnlineLocations $locations,
        private readonly VariantDirectory $variants,
        private readonly Metrics $metrics,
        private readonly BackorderService $backorders,
    ) {}

    public function reserve(ReservationRequest $request): array
    {
        $quantities = [];
        foreach ($request->lines as $line) {
            $quantities[$line->variantId] = ($quantities[$line->variantId] ?? 0) + $line->quantity;
        }
        $expiresAt = $request->ttlSeconds === null ? null : now()->addSeconds($request->ttlSeconds);

        return DB::transaction(fn (): array => $this->hold($request->key, $quantities, $expiresAt, idempotent: true), attempts: 3);
    }

    public function swapQuantities(string $key, array $release, array $reserve, string $reason): void
    {
        $release = array_filter($release, fn (int $quantity): bool => $quantity > 0);
        $reserve = array_filter($reserve, fn (int $quantity): bool => $quantity > 0);
        if (array_intersect_key($release, $reserve) !== []) {
            throw new InvalidArgumentException('Không nhả và giữ cùng một variant trong một lần đổi.');
        }
        if ($reserve === []) {
            $this->releaseQuantities($key, $release, $reason);

            return;
        }

        DB::transaction(function () use ($key, $release, $reserve, $reason): void {
            $active = StockReservation::query()->where('reservation_key', $key)->where('status', ReservationStatus::Active)->get(['location_id', 'variant_id', 'expires_at']);
            // Giữ thêm cùng hạn với hàng đang giữ của key: có dòng không hạn (đơn đã xác nhận/đã trả) → không hạn.
            $expiresAt = $active->isEmpty() || $active->contains(fn (StockReservation $row): bool => $row->expires_at === null) ? null : $active->max('expires_at');
            $releasePairs = $active->filter(fn (StockReservation $row): bool => isset($release[$row->variant_id]))
                ->map(fn (StockReservation $row): array => [(int) $row->location_id, (int) $row->variant_id])->values()->all();

            $this->hold($key, $reserve, $expiresAt, idempotent: false, extraPairs: $releasePairs,
                beforeAllocate: fn () => $this->releaseQuantities($key, $release, $reason));
            event(new AvailabilityChanged(array_keys($release)));
        }, attempts: 3);
    }

    /**
     * Khoá dòng tồn (cả `$extraPairs`) theo một lượt, kiểm ATS và ghi dòng giữ cho `$quantities`. `$idempotent`: key đã có
     * hàng giữ active → trả lại các dòng đó (reserve). `$beforeAllocate` chạy sau khi khoá, trước khi giữ (swap: nhả trước).
     *
     * @param  array<int, int>  $quantities  variant_id => số lượng
     * @param  list<array{0: int, 1: int}>  $extraPairs
     * @return list<ReservedLine>
     */
    private function hold(string $key, array $quantities, ?CarbonInterface $expiresAt, bool $idempotent, array $extraPairs = [], ?Closure $beforeAllocate = null): array
    {
        ksort($quantities);

        $variants = $this->variants->find(array_keys($quantities));
        $online = $this->locations->ids();
        $candidates = [];
        $pairs = [];
        foreach ($quantities as $variantId => $quantity) {
            $variant = $variants[$variantId] ?? null;
            if ($variant === null || $variant->status !== 'active' || $quantity <= 0) {
                $this->metrics->increment('inventory.reservation_failed', 1, 'no_stock_record');

                throw new StockUnavailable($variantId, $quantity, 0);
            }
            $candidates[$variantId] = $online;
            foreach ($candidates[$variantId] as $locationId) {
                $pairs[] = [$locationId, $variantId];
            }
        }

        // Sản phẩm không theo dõi tồn: bù tồn ở location giao online đầu tiên do VaniShop quản lý tồn (tạo dòng tồn nếu chưa có).
        // Không có location như vậy (mọi kho online do hệ thống ngoài quản lý) → giữ hàng như sản phẩm thường.
        $topUpLocation = $this->locations->topUpLocation();
        $untracked = $topUpLocation === null ? [] : array_keys(array_filter($variants, fn (mixed $variant): bool => ! $variant->tracksInventory));
        $untracked = array_values(array_intersect($untracked, array_keys($quantities)));
        // Hạn mức đặt trước (ADR-047) ở kho bù tồn; dòng tồn ở đó phải có để khoá và giữ vượt tồn thật.
        $backorders = $topUpLocation === null ? [] : array_map(fn (mixed $allowance): int => $allowance->limit, $this->backorders->allowances(array_keys($quantities)));
        foreach (array_keys($backorders) as $variantId) {
            if (! in_array($topUpLocation, $candidates[$variantId], true)) {
                unset($backorders[$variantId]);
            }
        }
        $this->ledger->ensure(array_map(fn (int $variantId): array => [(int) $topUpLocation, $variantId], array_keys($backorders)));

        // Dòng tồn là điểm tuần tự hoá: khoá xong mới kiểm tra idempotency (đọc thường, không khoá —
        // khoá dòng chưa tồn tại sẽ lấy gap lock và gây deadlock khi nhiều đơn cùng chèn reservation).
        $this->ledger->ensure(array_map(fn (int $variantId): array => [(int) $topUpLocation, $variantId], $untracked));
        $records = $this->ledger->lock(array_values(array_unique([...$pairs, ...$extraPairs], SORT_REGULAR)));

        if ($idempotent) {
            $existing = StockReservation::query()->where('reservation_key', $key)->where('status', ReservationStatus::Active)->get();
            if ($existing->isNotEmpty()) {
                return $existing->map(fn (StockReservation $row): ReservedLine => new ReservedLine($row->variant_id, $row->location_id, $row->quantity))->values()->all();
            }
        }
        if ($beforeAllocate !== null) {
            $beforeAllocate();
        }

        $reserved = [];

        // Không theo dõi tồn → bù đúng phần thiếu vào location bù tồn (biến động `adjust` có lý do) rồi giữ hàng như thường:
        // vận đơn, trừ tồn khi rời kho, sổ biến động vẫn khớp; phần bù chưa dùng (đơn huỷ) được dùng lại cho đơn sau.
        foreach ($untracked as $variantId) {
            $available = 0;
            foreach ($candidates[$variantId] as $locationId) {
                $available += ($records["{$locationId}:{$variantId}"] ?? null)?->toDomain()->available() ?? 0;
            }
            $shortfall = $quantities[$variantId] - $available;
            $record = $records["{$topUpLocation}:{$variantId}"] ?? null;
            if ($shortfall > 0 && $record !== null) {
                $this->ledger->save($record, $record->toDomain()->adjust($shortfall), MovementType::Adjust, self::UNTRACKED_TOP_UP, $key);
            }
        }

        foreach ($quantities as $variantId => $quantity) {
            $levels = array_values(array_filter(array_map(
                fn (int $locationId): ?StockLevel => ($records["{$locationId}:{$variantId}"] ?? null)?->toDomain(),
                $candidates[$variantId],
            )));

            try {
                $plan = Allocation::allocate($variantId, $quantity, $levels, isset($backorders[$variantId]) ? [$topUpLocation => $backorders[$variantId]] : []);
            } catch (InsufficientStock $exception) {
                $this->metrics->increment('inventory.reservation_failed', 1, 'insufficient');

                throw new StockUnavailable($exception->variantId, $exception->requested, $exception->available);
            }

            foreach ($plan as $locationId => $take) {
                $record = $records["{$locationId}:{$variantId}"];
                $this->ledger->save($record, $record->toDomain()->reserve($take, $locationId === $topUpLocation ? ($backorders[$variantId] ?? 0) : 0), MovementType::Reserve, null, $key);
                StockReservation::query()->create([
                    'reservation_key' => $key,
                    'location_id' => $locationId,
                    'variant_id' => $variantId,
                    'quantity' => $take,
                    'status' => ReservationStatus::Active,
                    'expires_at' => $expiresAt,
                ]);
                $reserved[] = new ReservedLine($variantId, $locationId, $take);
            }
        }

        event(new StockReserved($key, array_keys($quantities)));
        event(new AvailabilityChanged(array_keys($quantities)));

        return $reserved;
    }

    public function release(string $key, string $reason): void
    {
        $this->finish($key, ReservationStatus::Released, $reason);
    }

    public function retain(string $key): void
    {
        StockReservation::query()->where('reservation_key', $key)->where('status', ReservationStatus::Active)
            ->whereNotNull('expires_at')->update(['expires_at' => null]);
    }

    public function releaseExpired(string $key): void
    {
        $this->finish($key, ReservationStatus::Released, 'expired', onlyExpired: true);
    }

    public function commit(string $key): void
    {
        $this->finish($key, ReservationStatus::Committed, null);
    }

    public function releaseQuantities(string $key, array $quantities, string $reason): void
    {
        $quantities = array_filter($quantities, fn (int $quantity): bool => $quantity > 0);
        if ($quantities === []) {
            return;
        }

        DB::transaction(function () use ($key, $quantities, $reason): void {
            $base = fn () => StockReservation::query()->where('reservation_key', $key)->where('status', ReservationStatus::Active)
                ->whereIn('variant_id', array_keys($quantities));
            $rows = $this->lockReservations($base(), fn (StockReservation $row): bool => $row->status === ReservationStatus::Active);
            if ($rows === null) {
                return;
            }
            $rows['rows'] = $rows['rows']->sortByDesc('id')->values();
            $remaining = $quantities;
            foreach ($rows['rows'] as $row) {
                $take = min($row->quantity, $remaining[$row->variant_id] ?? 0);
                if ($take <= 0) {
                    continue;
                }
                $remaining[$row->variant_id] -= $take;

                $record = $rows['records']["{$row->location_id}:{$row->variant_id}"];
                // save() cập nhật $record trong bộ nhớ → dòng giữ kế tiếp cùng kho/variant tính từ số mới.
                $this->ledger->save($record, $record->toDomain()->release($take), MovementType::Release, $reason, $key);
                $take === $row->quantity
                    ? $row->update(['status' => ReservationStatus::Released, 'release_reason' => $reason])
                    : $row->update(['quantity' => $row->quantity - $take]);
            }
        });
    }

    public function reservedLines(string $key): array
    {
        return StockReservation::query()->where('reservation_key', $key)->where('status', ReservationStatus::Active)
            ->orderBy('location_id')->orderBy('variant_id')->get()
            ->map(fn (StockReservation $row): ReservedLine => new ReservedLine((int) $row->variant_id, (int) $row->location_id, (int) $row->quantity))
            ->all();
    }

    private function finish(string $key, ReservationStatus $to, ?string $reason, bool $onlyExpired = false): void
    {
        DB::transaction(function () use ($key, $to, $reason, $onlyExpired): void {
            $base = function () use ($key, $onlyExpired) {
                $query = StockReservation::query()->where('reservation_key', $key)->where('status', ReservationStatus::Active);

                return $onlyExpired ? $query->whereNotNull('expires_at')->where('expires_at', '<', now()) : $query;
            };
            $locked = $this->lockReservations($base(), fn (StockReservation $row): bool => $row->status === ReservationStatus::Active
                && (! $onlyExpired || ($row->expires_at !== null && $row->expires_at->isPast())));
            if ($locked === null) {
                return;
            }
            ['records' => $records] = $locked;
            $rows = $locked['rows']->sortBy(fn (StockReservation $row): array => [$row->location_id, $row->variant_id])->values();
            $managesOnHand = Location::query()->whereIn('id', $rows->pluck('location_id'))->get()->mapWithKeys(fn (Location $location): array => [$location->id => $location->managesOnHand()]);

            foreach ($rows as $row) {
                $record = $records["{$row->location_id}:{$row->variant_id}"];
                $level = $record->toDomain();
                $after = $to === ReservationStatus::Committed
                    ? $level->commit($row->quantity, (bool) $managesOnHand[$row->location_id])
                    : $level->release($row->quantity);

                $this->ledger->save($record, $after, $to === ReservationStatus::Committed ? MovementType::Commit : MovementType::Release, $reason, $key);
                $row->update(['status' => $to, 'release_reason' => $reason]);
            }

            $variantIds = $rows->pluck('variant_id')->unique()->values()->all();
            event($to === ReservationStatus::Committed ? new StockCommitted($key, $variantIds) : new StockReleased($key, $variantIds));
            event(new AvailabilityChanged($variantIds));
        }, attempts: 3);
    }

    /**
     * Khoá theo cùng thứ tự với `reserve()` (L98): dòng tồn trước, dòng giữ hàng sau — khoá dòng giữ **chỉ theo khoá chính**
     * (khoá theo chỉ mục `reservation_key` ở REPEATABLE READ khoá cả khoảng trống, chặn đơn mới chèn dòng giữ → deadlock với
     * `reserve()` đang giữ dòng tồn). Đọc thường để biết dòng cần khoá; khoá xong lọc lại bằng `$stillApplies` — dòng lượt
     * khác đã xử lý trong lúc chờ bị bỏ.
     *
     * @param  Builder<StockReservation>  $candidates
     * @param  Closure(StockReservation): bool  $stillApplies
     * @return array{rows: Collection<int, StockReservation>, records: array<string, StockLevelRecord>}|null null = không còn dòng nào
     */
    private function lockReservations(Builder $candidates, Closure $stillApplies): ?array
    {
        $found = $candidates->get(['id', 'location_id', 'variant_id']);
        if ($found->isEmpty()) {
            return null;
        }

        $records = $this->ledger->lock($found->map(fn (StockReservation $row): array => [(int) $row->location_id, (int) $row->variant_id])->unique()->values()->all());
        $rows = StockReservation::query()->whereKey($found->pluck('id')->all())->orderBy('id')->lockForUpdate()->get()->filter($stillApplies)->values();

        return $rows->isEmpty() ? null : ['rows' => $rows, 'records' => $records];
    }
}
