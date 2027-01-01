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
use Modules\Inventory\Contracts\Data\ReservationLine;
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
        private readonly PlentifulStock $plentiful,
    ) {}

    public function reserve(ReservationRequest $request): array
    {
        $expiresAt = $request->ttlSeconds === null ? null : now()->addSeconds($request->ttlSeconds);

        return DB::transaction(fn (): array => $this->hold($request->key, $request->lines, $expiresAt, idempotent: true), attempts: 3);
    }

    public function swapQuantities(string $key, array $release, array $reserve, string $reason): void
    {
        $release = self::positive($release);
        $reserve = self::positive($reserve);
        if (array_intersect(array_column($release, 'variantId'), array_column($reserve, 'variantId')) !== []) {
            throw new InvalidArgumentException('Không nhả và giữ cùng một variant trong một lần đổi.');
        }
        if ($reserve === []) {
            $this->releaseQuantities($key, $release, $reason);

            return;
        }

        DB::transaction(function () use ($key, $release, $reserve, $reason): void {
            $active = StockReservation::query()->where('reservation_key', $key)->where('status', ReservationStatus::Active)->get(['location_id', 'variant_id', 'set_variant_id', 'expires_at']);
            // Giữ thêm cùng hạn với hàng đang giữ của key: có dòng không hạn (đơn đã xác nhận/đã trả) → không hạn.
            $expiresAt = $active->isEmpty() || $active->contains(fn (StockReservation $row): bool => $row->expires_at === null) ? null : $active->max('expires_at');
            $releasing = array_column($release, 'variantId');
            $releaseRows = $active->filter(fn (StockReservation $row): bool => in_array((int) ($row->set_variant_id ?? $row->variant_id), $releasing, true));

            $this->hold($key, $reserve, $expiresAt, idempotent: false,
                extraPairs: $releaseRows->map(fn (StockReservation $row): array => [(int) $row->location_id, (int) $row->variant_id])->values()->all(),
                beforeAllocate: fn () => $this->releaseQuantities($key, $release, $reason));
        }, attempts: 3);
    }

    /**
     * Khoá dòng tồn (cả `$extraPairs`) theo một lượt, kiểm ATS và ghi dòng giữ cho `$lines`. `$idempotent`: key đã có hàng giữ
     * active → trả lại các dòng đó (reserve). `$beforeAllocate` chạy sau khi khoá, trước khi giữ (swap: nhả trước).
     *
     * Set (ADR-059) giữ trước SKU lẻ: mỗi bộ phải trọn ở một kho, còn SKU lẻ lấy được từ kho khác.
     *
     * @param  list<ReservationLine>  $lines
     * @param  list<array{0: int, 1: int}>  $extraPairs
     * @return list<ReservedLine>
     */
    private function hold(string $key, array $lines, ?CarbonInterface $expiresAt, bool $idempotent, array $extraPairs = [], ?Closure $beforeAllocate = null): array
    {
        [$sets, $singles] = self::merge($lines);
        $owners = []; // SKU trong kho => SKU khách mua, để báo đúng món đang thiếu
        foreach ($sets as $set) {
            $owners += array_fill_keys(array_keys($set->components), $set);
        }
        foreach ($singles as $variantId => $quantity) {
            $owners[$variantId] = new ReservationLine($variantId, $quantity);
        }
        ksort($owners);
        $variantIds = array_keys($owners);

        $variants = $this->variants->find($variantIds);
        $online = $this->locations->ids();
        $pairs = [];
        foreach ($owners as $variantId => $line) {
            $variant = $variants[$variantId] ?? null;
            if ($variant === null || $variant->status !== 'active' || $line->quantity <= 0) {
                $this->metrics->increment('inventory.reservation_failed', 1, 'no_stock_record');

                throw new StockUnavailable($line->variantId, $line->quantity, 0);
            }
            foreach ($online as $locationId) {
                $pairs[] = [$locationId, $variantId];
            }
        }

        // Sản phẩm không theo dõi tồn: bù tồn ở location giao online đầu tiên do VaniShop quản lý tồn (tạo dòng tồn nếu chưa có).
        // Không có location như vậy (mọi kho online do hệ thống ngoài quản lý) → giữ hàng như sản phẩm thường.
        $topUpLocation = $this->locations->topUpLocation();
        $untracked = $topUpLocation === null ? [] : array_keys(array_filter($variants, fn (mixed $variant): bool => ! $variant->tracksInventory));
        $untracked = array_values(array_intersect($untracked, $variantIds));
        // Hạn mức đặt trước (ADR-047) ở kho bù tồn; dòng tồn ở đó phải có để khoá và giữ vượt tồn thật.
        $backorders = $topUpLocation === null || ! in_array($topUpLocation, $online, true) ? []
            : array_map(fn (mixed $allowance): int => $allowance->limit, $this->backorders->allowances($variantIds));
        $this->ledger->ensure(array_map(fn (int $variantId): array => [(int) $topUpLocation, $variantId], array_keys($backorders)));

        // Dòng tồn là điểm tuần tự hoá: khoá xong mới kiểm tra idempotency (đọc thường, không khoá —
        // khoá dòng chưa tồn tại sẽ lấy gap lock và gây deadlock khi nhiều đơn cùng chèn reservation).
        $this->ledger->ensure(array_map(fn (int $variantId): array => [(int) $topUpLocation, $variantId], $untracked));
        $pairs = array_values(array_unique([...$pairs, ...$extraPairs], SORT_REGULAR));
        $records = $this->ledger->lock($pairs);

        if ($idempotent) {
            $existing = StockReservation::query()->where('reservation_key', $key)->where('status', ReservationStatus::Active)->get();
            if ($existing->isNotEmpty()) {
                return $existing->map($this->reservedLine(...))->values()->all();
            }
        }
        if ($beforeAllocate !== null) {
            $beforeAllocate();
            // Phần vừa nhả có thể là món dùng chung với set sắp giữ → đọc lại số mới (dòng đã khoá bởi chính transaction này).
            $records = $this->ledger->lock($pairs);
        }

        $before = $this->plentiful->levels($records);
        $reserved = [];
        $take = function (int $locationId, int $variantId, int $quantity, ?int $setVariantId) use ($key, $expiresAt, $records, $topUpLocation, $backorders, &$reserved): void {
            $record = $records["{$locationId}:{$variantId}"];
            $this->ledger->save($record, $record->toDomain()->reserve($quantity, $locationId === $topUpLocation ? ($backorders[$variantId] ?? 0) : 0), MovementType::Reserve, null, $key);
            $reserved[] = $this->reservedLine(StockReservation::query()->create([
                'reservation_key' => $key,
                'location_id' => $locationId,
                'variant_id' => $variantId,
                'set_variant_id' => $setVariantId,
                'quantity' => $quantity,
                'status' => ReservationStatus::Active,
                'expires_at' => $expiresAt,
            ]));
        };
        // Không theo dõi tồn → bù đúng phần thiếu vào location bù tồn (biến động `adjust` có lý do) rồi giữ hàng như thường:
        // vận đơn, trừ tồn khi rời kho, sổ biến động vẫn khớp; phần bù chưa dùng (đơn huỷ) được dùng lại cho đơn sau.
        $topUp = function (int $variantId, int $shortfall) use ($key, $records, $topUpLocation): void {
            $record = $records["{$topUpLocation}:{$variantId}"] ?? null;
            if ($shortfall > 0 && $record !== null) {
                $this->ledger->save($record, $record->toDomain()->adjust($shortfall), MovementType::Adjust, self::UNTRACKED_TOP_UP, $key);
            }
        };
        $available = fn (int $locationId, int $variantId): int => ($records["{$locationId}:{$variantId}"] ?? null)?->toDomain()->available() ?? 0;

        foreach ($sets as $set) {
            $remaining = $set->quantity;
            // Hàng thật ở mọi kho trước, suất đặt trước ở kho bù tồn sau (như Allocation của SKU lẻ).
            foreach ([false, true] as $withBackorder) {
                foreach ($online as $locationId) {
                    $count = $remaining;
                    foreach ($set->components as $variantId => $perSet) {
                        if ($locationId === $topUpLocation && in_array($variantId, $untracked, true)) {
                            continue; // bù được bao nhiêu cũng đủ
                        }
                        $backorder = $withBackorder && $locationId === $topUpLocation ? ($backorders[$variantId] ?? 0) : 0;
                        $bookable = ($records["{$locationId}:{$variantId}"] ?? null)?->toDomain()->bookable($backorder) ?? 0;
                        $count = min($count, intdiv($bookable, $perSet));
                    }
                    if ($count === 0) {
                        continue;
                    }
                    foreach ($set->components as $variantId => $perSet) {
                        if ($locationId === $topUpLocation && in_array($variantId, $untracked, true)) {
                            $topUp($variantId, $count * $perSet - $available($locationId, $variantId));
                        }
                        $take($locationId, $variantId, $count * $perSet, $set->variantId);
                    }
                    $remaining -= $count;
                }
            }
            if ($remaining > 0) {
                $this->metrics->increment('inventory.reservation_failed', 1, 'insufficient');

                throw new StockUnavailable($set->variantId, $set->quantity, $set->quantity - $remaining);
            }
        }

        foreach ($singles as $variantId => $quantity) {
            if (in_array($variantId, $untracked, true)) {
                $topUp($variantId, $quantity - array_sum(array_map(fn (int $locationId): int => $available($locationId, $variantId), $online)));
            }
            $levels = array_values(array_filter(array_map(
                fn (int $locationId): ?StockLevel => ($records["{$locationId}:{$variantId}"] ?? null)?->toDomain(),
                $online,
            )));

            try {
                $plan = Allocation::allocate($variantId, $quantity, $levels, isset($backorders[$variantId]) ? [$topUpLocation => $backorders[$variantId]] : []);
            } catch (InsufficientStock $exception) {
                $this->metrics->increment('inventory.reservation_failed', 1, 'insufficient');

                throw new StockUnavailable($exception->variantId, $exception->requested, $exception->available);
            }

            foreach ($plan as $locationId => $quantityAtLocation) {
                $take($locationId, $variantId, $quantityAtLocation, null);
            }
        }

        event(new StockReserved($key, $variantIds));
        event(new AvailabilityChanged($variantIds, $this->plentiful->among($variantIds, $before, $records)));

        return $reserved;
    }

    /**
     * Gộp các dòng cùng SKU (khác tuỳ chọn): set theo SKU + thành phần, SKU lẻ theo id tăng dần.
     *
     * @param  list<ReservationLine>  $lines
     * @return array{0: list<ReservationLine>, 1: array<int, int>} [set, SKU lẻ => số lượng]
     */
    private static function merge(array $lines): array
    {
        $sets = [];
        $singles = [];
        foreach ($lines as $line) {
            if ($line->components === []) {
                $singles[$line->variantId] = ($singles[$line->variantId] ?? 0) + $line->quantity;

                continue;
            }
            $components = $line->components;
            ksort($components);
            $identity = $line->variantId.':'.json_encode($components);
            $sets[$identity] = new ReservationLine($line->variantId, ($sets[$identity]->quantity ?? 0) + $line->quantity, $components);
        }
        ksort($singles);
        ksort($sets, SORT_NATURAL);

        return [array_values($sets), $singles];
    }

    /**
     * @param  list<ReservationLine>  $lines
     * @return list<ReservationLine>
     */
    private static function positive(array $lines): array
    {
        return array_values(array_filter($lines, fn (ReservationLine $line): bool => $line->quantity > 0));
    }

    private function reservedLine(StockReservation $row): ReservedLine
    {
        return new ReservedLine((int) $row->variant_id, (int) $row->location_id, (int) $row->quantity, $row->set_variant_id);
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

    public function commitQuantities(string $key, int $locationId, array $lines): void
    {
        [$sets, $singles] = self::merge(self::positive($lines));
        // Số cần xuất theo (set, SKU): món giữ cho set tách khỏi cùng SKU bán lẻ (ADR-059).
        $wanted = [];
        foreach ($singles as $variantId => $quantity) {
            $wanted[0][$variantId] = $quantity;
        }
        foreach ($sets as $set) {
            foreach ($set->components as $variantId => $perSet) {
                $wanted[$set->variantId][$variantId] = ($wanted[$set->variantId][$variantId] ?? 0) + $perSet * $set->quantity;
            }
        }
        if ($wanted === []) {
            return;
        }

        DB::transaction(function () use ($key, $locationId, $wanted): void {
            $variantIds = array_values(array_unique(array_merge(...array_map(array_keys(...), array_values($wanted)))));
            $locked = $this->lockReservations(
                StockReservation::query()->where('reservation_key', $key)->where('status', ReservationStatus::Active)->where('location_id', $locationId)->whereIn('variant_id', $variantIds),
                fn (StockReservation $row): bool => $row->status === ReservationStatus::Active,
            );
            if ($locked === null) {
                return;
            }
            $managesOnHand = Location::query()->findOrFail($locationId)->managesOnHand();
            $before = $this->plentiful->levels($locked['records']);
            $committed = [];
            foreach ($locked['rows'] as $row) {
                $owner = (int) $row->set_variant_id;
                $take = min($row->quantity, $wanted[$owner][$row->variant_id] ?? 0);
                if ($take <= 0) {
                    continue;
                }
                $wanted[$owner][$row->variant_id] -= $take;
                $record = $locked['records']["{$row->location_id}:{$row->variant_id}"];
                $this->ledger->save($record, $record->toDomain()->commit($take, $managesOnHand), MovementType::Commit, null, $key);
                if ($take < $row->quantity) {
                    $row->replicate()->fill(['quantity' => $take, 'status' => ReservationStatus::Committed])->save();
                    $row->update(['quantity' => $row->quantity - $take]);
                } else {
                    $row->update(['status' => ReservationStatus::Committed]);
                }
                $committed[(int) $row->variant_id] = true;
            }
            if ($committed !== []) {
                $changed = array_keys($committed);
                event(new StockCommitted($key, $changed));
                event(new AvailabilityChanged($changed, $this->plentiful->among($changed, $before, $locked['records'])));
            }
        }, attempts: 3);
    }

    public function releaseQuantities(string $key, array $lines, string $reason): void
    {
        [$sets, $singles] = self::merge(self::positive($lines));
        if ($sets === [] && $singles === []) {
            return;
        }

        DB::transaction(function () use ($key, $sets, $singles, $reason): void {
            $candidates = StockReservation::query()->where('reservation_key', $key)->where('status', ReservationStatus::Active)
                ->where(fn (Builder $query) => $query
                    ->where(fn (Builder $single) => $single->whereNull('set_variant_id')->whereIn('variant_id', array_keys($singles)))
                    ->orWhereIn('set_variant_id', array_column($sets, 'variantId')));
            $locked = $this->lockReservations($candidates, fn (StockReservation $row): bool => $row->status === ReservationStatus::Active);
            if ($locked === null) {
                return;
            }
            $before = $this->plentiful->levels($locked['records']);
            $rows = $locked['rows']->sortByDesc('id')->values();
            // Nhả tối đa `$quantity` từ các dòng giữ theo thứ tự cho trước; trả số đã nhả.
            $releaseFrom = function (Collection $from, int $quantity) use ($locked, $key, $reason): int {
                $released = 0;
                /** @var StockReservation $row */
                foreach ($from as $row) {
                    $take = min($row->quantity, $quantity - $released);
                    if ($take <= 0 || $row->status !== ReservationStatus::Active) {
                        continue;
                    }
                    $released += $take;
                    $record = $locked['records']["{$row->location_id}:{$row->variant_id}"];
                    // save() cập nhật $record trong bộ nhớ → dòng giữ kế tiếp cùng kho/variant tính từ số mới.
                    $this->ledger->save($record, $record->toDomain()->release($take), MovementType::Release, $reason, $key);
                    $take === $row->quantity
                        ? $row->update(['status' => ReservationStatus::Released, 'release_reason' => $reason])
                        : $row->update(['quantity' => $row->quantity - $take]);
                }

                return $released;
            };

            foreach ($singles as $variantId => $quantity) {
                $releaseFrom($rows->filter(fn (StockReservation $row): bool => $row->set_variant_id === null && (int) $row->variant_id === $variantId), $quantity);
            }
            foreach ($sets as $set) {
                $held = $rows->filter(fn (StockReservation $row): bool => $row->set_variant_id === $set->variantId);
                $remaining = $set->quantity;
                // Trọn bộ theo từng kho: phần còn giữ ở mỗi kho vẫn đóng được đủ bộ.
                foreach ($held->pluck('location_id')->unique() as $locationId) {
                    $of = fn (int $variantId): Collection => $held->filter(fn (StockReservation $row): bool => $row->location_id === $locationId
                        && (int) $row->variant_id === $variantId && $row->status === ReservationStatus::Active);
                    $count = $remaining;
                    foreach ($set->components as $variantId => $perSet) {
                        $count = min($count, intdiv((int) $of($variantId)->sum('quantity'), $perSet));
                    }
                    foreach ($count === 0 ? [] : $set->components as $variantId => $perSet) {
                        $releaseFrom($of($variantId), $count * $perSet);
                    }
                    $remaining -= $count;
                }
            }
            $changed = $rows->pluck('variant_id')->map(fn (mixed $id): int => (int) $id)->unique()->values()->all();
            event(new AvailabilityChanged($changed, $this->plentiful->among($changed, $before, $locked['records'])));
        }, attempts: 3);
    }

    public function reservedLines(string $key): array
    {
        return StockReservation::query()->where('reservation_key', $key)->where('status', ReservationStatus::Active)
            ->orderBy('location_id')->orderBy('variant_id')->orderBy('id')->get()
            ->map($this->reservedLine(...))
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
            $before = $this->plentiful->levels($records);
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

            $variantIds = $rows->pluck('variant_id')->map(fn (mixed $id): int => (int) $id)->unique()->values()->all();
            event($to === ReservationStatus::Committed ? new StockCommitted($key, $variantIds) : new StockReleased($key, $variantIds));
            event(new AvailabilityChanged($variantIds, $this->plentiful->among($variantIds, $before, $records)));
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
