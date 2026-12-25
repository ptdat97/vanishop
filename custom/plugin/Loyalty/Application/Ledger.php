<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Application;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Domain\RuleViolation;
use Plugin\Loyalty\Domain\Points;
use Plugin\Loyalty\Persistence\LoyaltyAccount;
use Plugin\Loyalty\Persistence\LoyaltyLedgerEntry as Entry;
use Plugin\Loyalty\Persistence\LoyaltyLot;

/**
 * Sổ điểm (spec §2, §6): mọi biến động điểm đi qua đây, mỗi thao tác một transaction có khoá dòng tài khoản. Sổ chỉ ghi
 * thêm; bảng tóm tắt (`plg_loyalty_accounts`) và lô (`plg_loyalty_lots`) cập nhật cùng transaction. Thao tác theo event
 * có khoá chống trùng `(type, order_id, reference)` — event phát lại không ghi lần hai.
 */
final class Ledger
{
    public function __construct(private readonly LoyaltySettings $settings) {}

    /**
     * Khoá (tạo nếu chưa có) tài khoản điểm trong transaction hiện tại. Khoá FOR UPDATE trước, chỉ INSERT khi chưa có:
     * INSERT IGNORE trên dòng đã có giữ khoá S, hai đơn cùng lúc rồi cùng xin khoá X → deadlock (MySQL).
     */
    public function lock(int $customerId): LoyaltyAccount
    {
        $account = LoyaltyAccount::query()->whereKey($customerId)->lockForUpdate()->first();
        if ($account !== null) {
            return $account;
        }
        LoyaltyAccount::query()->insertOrIgnore(['customer_id' => $customerId, 'created_at' => now(), 'updated_at' => now()]);

        return LoyaltyAccount::query()->whereKey($customerId)->lockForUpdate()->firstOrFail();
    }

    /** Số dư khả dụng (đọc, không khoá). */
    public function available(int $customerId): int
    {
        return (int) LoyaltyAccount::query()->whereKey($customerId)->value('available');
    }

    /**
     * Điểm chờ khi đặt đơn (spec §3). Trả số điểm đã ghi (0 = không ghi: 0 điểm hoặc đã ghi trước đó).
     *
     * @param  array<string, mixed>  $meta
     */
    public function earn(int $customerId, int $orderId, int $points, int $base, ?string $tierCode, array $meta = []): int
    {
        if ($points <= 0) {
            return 0;
        }

        return DB::transaction(function () use ($customerId, $orderId, $points, $base, $tierCode, $meta): int {
            $account = $this->lock($customerId);
            if ($this->record($customerId, Entry::EARN, Entry::PENDING, $points, $orderId, '', tierCode: $tierCode, meta: ['base' => $base, ...$meta]) === null) {
                return 0;
            }
            $account->pending += $points;
            $account->save();

            return $points;
        });
    }

    /**
     * Khách mua thêm vào đơn đã đặt: ghi thêm điểm chờ cho phần tiền hàng tăng, cùng hệ số hạng lúc đặt. `$purchased` là tiền
     * hàng khách đã mua trên đơn, chưa trừ phần huỷ — chạy lại với cùng số thì không ghi. Đơn không có dòng tích → bỏ qua.
     */
    public function earnMore(int $orderId, int $purchased): bool
    {
        return DB::transaction(function () use ($orderId, $purchased): bool {
            if ($this->earned($orderId) === null) {
                return false;
            }
            $account = $this->lock($this->pendingOf($orderId)[0]);
            $earned = $this->earned($orderId); // tính lại sau khi khoá
            if ($earned === null || $purchased <= $earned['base'] || $this->exists(Entry::RELEASE, $orderId, '')) {
                return false;
            }
            $multiplier = (int) ($earned['first']->meta['multiplier_bp'] ?? 10_000);
            $unit = $this->settings->earnUnit();
            $points = Points::earn($purchased, $unit, $multiplier) - Points::earn($earned['base'], $unit, $multiplier);
            // Ghi cả khi chưa đủ một điểm: cơ sở của đơn phải đúng để lần huỷ sau thu hồi đúng tỷ lệ.
            $entry = $this->record((int) $account->customer_id, Entry::EARN, Entry::PENDING, $points, $orderId, "purchased:{$purchased}",
                tierCode: $earned['first']->tier_code, meta: ['base' => $purchased - $earned['base'], 'multiplier_bp' => $multiplier]);
            if ($entry === null) {
                return false;
            }
            $account->pending += $points;
            $account->save();

            return true;
        });
    }

    /**
     * Tổng điểm tích và cơ sở của đơn: dòng lúc đặt cộng các lần mua thêm. null = đơn không có dòng tích.
     *
     * @phpstan-impure đọc lại sau khi khoá
     *
     * @return array{first: Entry, points: int, base: int}|null
     */
    private function earned(int $orderId): ?array
    {
        $entries = Entry::query()->where('type', Entry::EARN)->where('order_id', $orderId)->orderBy('id')->get();
        $first = $entries->first();

        return $first === null ? null : [
            'first' => $first, 'points' => (int) $entries->sum('points'), 'base' => (int) $entries->sum(fn (Entry $entry): int => (int) ($entry->meta['base'] ?? 0)),
        ];
    }

    /**
     * Đơn hoàn tất (spec §3): điểm chờ còn lại của đơn thành khả dụng, hạn N tháng; chi tiêu xét hạng tăng theo cơ sở còn lại.
     * Trả [khách, điểm] đã chuyển, null khi không có gì.
     *
     * @return array{customer_id: int, points: int}|null
     */
    public function release(int $orderId): ?array
    {
        return DB::transaction(function () use ($orderId): ?array {
            if ($this->earned($orderId) === null) {
                return null;
            }
            $account = $this->lock($this->pendingOf($orderId)[0]);
            [$customerId, $pending] = $this->pendingOf($orderId); // tính lại sau khi khoá
            $base = $this->remainingBase($orderId, $this->earned($orderId)['base'] ?? 0);
            $entry = $pending > 0 ? $this->record($customerId, Entry::RELEASE, Entry::AVAILABLE, $pending, $orderId, '', spend: $base) : null;
            if ($entry === null) {
                return null;
            }
            $this->addLot($customerId, $pending, $entry->id);
            $account->pending -= $pending;
            $account->available += $pending;
            $account->spend_12m += $base;
            $account->save();

            return ['customer_id' => $customerId, 'points' => $pending];
        });
    }

    /**
     * Thu hồi điểm tích của phần đơn bị huỷ/trả (spec §3). `amount` null = huỷ cả đơn (toàn bộ điểm chờ còn lại). Đơn đã
     * hoàn tất → trừ điểm khả dụng, không để âm (phần thiếu ghi `meta.shortfall`).
     */
    public function revert(int $orderId, string $reference, ?int $amount): int
    {
        return DB::transaction(function () use ($orderId, $reference, $amount): int {
            $earned = $this->earned($orderId);
            if ($earned === null) {
                return 0;
            }
            $released = Entry::query()->where('type', Entry::RELEASE)->where('order_id', $orderId)->first();
            if ($released === null) {
                $account = $this->lock($this->pendingOf($orderId)[0]);
                [$customerId, $pending] = $this->pendingOf($orderId); // tính lại sau khi khoá
                $points = $amount === null ? $pending : min($pending, Points::share($earned['points'], $amount, $earned['base']));
                if ($points <= 0 || $this->record($customerId, Entry::REVERT, Entry::PENDING, -$points, $orderId, $reference, meta: ['amount' => $amount]) === null) {
                    return 0;
                }
                $account->pending -= $points;
                $account->save();

                return $points;
            }
            if ($amount === null) {
                return 0;
            }
            $customerId = $released->customer_id;
            $account = $this->lock($customerId);
            $wanted = Points::share($earned['points'], $amount, $earned['base']);
            $points = min($wanted, $account->available);
            $spend = -min($amount, max(0, $released->spend_amount));
            if (($points <= 0 && $spend === 0) || $this->exists(Entry::REVERT, $orderId, $reference)) {
                return 0;
            }
            $this->record($customerId, Entry::REVERT, Entry::AVAILABLE, -$points, $orderId, $reference, spend: $spend,
                meta: ['amount' => $amount, 'lots' => $this->consume($customerId, $points), ...($wanted > $points ? ['shortfall' => $wanted - $points] : [])]);
            $account->available -= $points;
            $account->spend_12m = max(0, $account->spend_12m + $spend);
            $account->save();

            return $points;
        });
    }

    /**
     * Trừ điểm đã dùng cho đơn, trong transaction đặt hàng (spec §4). Thiếu điểm → lỗi, đơn rollback.
     */
    public function redeem(int $customerId, int $orderId, int $points, int $amount, int $base): void
    {
        DB::transaction(function () use ($customerId, $orderId, $points, $amount, $base): void {
            $account = $this->lock($customerId);
            if ($account->available < $points) {
                throw RuleViolation::of('loyalty.not_enough_points', __('vani-loyalty::texts.errors.not_enough', ['available' => $account->available]), details: ['available' => $account->available]);
            }
            if ($this->exists(Entry::REDEEM, $orderId, '')) {
                return;
            }
            $this->record($customerId, Entry::REDEEM, Entry::AVAILABLE, -$points, $orderId, '', meta: ['amount' => $amount, 'base' => $base, 'lots' => $this->consume($customerId, $points)]);
            $account->available -= $points;
            $account->save();
        });
    }

    /**
     * Trả lại điểm đã đổi (spec D6): huỷ cả đơn (`amount` null) → toàn bộ; huỷ một phần / trả hàng → phần phân bổ vào tiền
     * bị huỷ/trả. Điểm trả lại là lô mới.
     */
    public function refundRedeemed(int $orderId, string $reference, ?int $amount): int
    {
        return DB::transaction(function () use ($orderId, $reference, $amount): int {
            $redeem = Entry::query()->where('type', Entry::REDEEM)->where('order_id', $orderId)->first();
            if ($redeem === null) {
                return 0;
            }
            $spent = -$redeem->points;
            $refunded = (int) Entry::query()->where('type', Entry::REFUND)->where('order_id', $orderId)->sum('points');
            $points = min($spent - $refunded, $amount === null ? $spent : Points::share($spent, $amount, (int) ($redeem->meta['base'] ?? 0)));
            $account = $this->lock($redeem->customer_id);
            $entry = $points > 0 ? $this->record($redeem->customer_id, Entry::REFUND, Entry::AVAILABLE, $points, $orderId, $reference, meta: ['amount' => $amount]) : null;
            if ($entry === null) {
                return 0;
            }
            $this->addLot($redeem->customer_id, $points, $entry->id);
            $account->available += $points;
            $account->save();

            return $points;
        });
    }

    /**
     * Nhân viên cộng/trừ điểm (spec §7.1): bắt buộc lý do; trừ không quá số dư.
     */
    public function adjust(int $customerId, int $points, string $reason, string $actor): void
    {
        if ($points === 0 || trim($reason) === '') {
            throw RuleViolation::of('loyalty.invalid_adjustment', __('vani-loyalty::texts.errors.adjust_invalid'));
        }
        DB::transaction(function () use ($customerId, $points, $reason, $actor): void {
            $account = $this->lock($customerId);
            if ($points < 0 && $account->available < -$points) {
                throw RuleViolation::of('loyalty.not_enough_points', __('vani-loyalty::texts.errors.not_enough', ['available' => $account->available]), details: ['available' => $account->available]);
            }
            $lots = $points < 0 ? $this->consume($customerId, -$points) : [];
            $entry = $this->entry($customerId, Entry::ADJUST, Entry::AVAILABLE, $points, 0, (string) str()->ulid(), actor: $actor, reason: mb_substr($reason, 0, 255), meta: $lots === [] ? null : ['lots' => $lots]);
            if ($points > 0) {
                $this->addLot($customerId, $points, $entry->id);
            }
            $account->available += $points;
            $account->save();
        });
    }

    /**
     * Điểm thưởng (sinh nhật — spec §5), một lần theo `reference`. Trả true nếu đã ghi.
     */
    public function bonus(int $customerId, int $points, string $reference, ?string $tierCode): bool
    {
        if ($points <= 0) {
            return false;
        }

        return DB::transaction(function () use ($customerId, $points, $reference, $tierCode): bool {
            $account = $this->lock($customerId);
            $entry = $this->record($customerId, Entry::BONUS, Entry::AVAILABLE, $points, 0, "{$customerId}:{$reference}", tierCode: $tierCode);
            if ($entry === null) {
                return false;
            }
            $this->addLot($customerId, $points, $entry->id);
            $account->available += $points;
            $account->save();

            return true;
        });
    }

    /**
     * Hết hạn các lô quá hạn (spec D4), mỗi lô một dòng sổ. Trả số điểm đã hết hạn.
     */
    public function expireDue(?Carbon $now = null, int $batch = 500): int
    {
        $now ??= now();
        $total = 0;
        do {
            $ids = LoyaltyLot::query()->where('remaining', '>', 0)->where('expires_at', '<=', $now)->orderBy('id')->limit($batch)->pluck('id');
            foreach ($ids as $id) {
                $total += $this->expireLot((int) $id, 'expired', $now);
            }
        } while ($ids->count() === $batch);

        return $total;
    }

    /**
     * Ẩn danh / xoá tài khoản (spec §6): điểm khả dụng về 0, giữ sổ để đối soát.
     */
    public function forfeit(int $customerId): int
    {
        $total = 0;
        foreach (LoyaltyLot::query()->where('customer_id', $customerId)->where('remaining', '>', 0)->pluck('id') as $id) {
            $total += $this->expireLot((int) $id, 'anonymized', now());
        }

        return $total;
    }

    /**
     * Gộp hồ sơ (spec §6): chuyển điểm khả dụng (giữ hạn từng lô) và điểm chờ của từng đơn sang hồ sơ được giữ.
     */
    public function merge(int $sourceId, int $targetId): void
    {
        if ($sourceId === $targetId) {
            return;
        }
        DB::transaction(function () use ($sourceId, $targetId): void {
            [$first, $second] = $sourceId < $targetId ? [$sourceId, $targetId] : [$targetId, $sourceId];
            $accounts = [$first => $this->lock($first), $second => $this->lock($second)];
            $source = $accounts[$sourceId];
            $target = $accounts[$targetId];
            $reference = "merge:{$sourceId}";
            foreach (LoyaltyLot::query()->where('customer_id', $sourceId)->where('remaining', '>', 0)->lockForUpdate()->orderBy('id')->get() as $lot) {
                $points = $lot->remaining;
                $this->entry($sourceId, Entry::ADJUST, Entry::AVAILABLE, -$points, 0, "{$reference}:lot:{$lot->id}:out", reason: $reference, meta: ['lots' => [['lot' => $lot->id, 'points' => $points]]]);
                $in = $this->entry($targetId, Entry::ADJUST, Entry::AVAILABLE, $points, 0, "{$reference}:lot:{$lot->id}:in", reason: $reference);
                $lot->forceFill(['remaining' => 0])->save();
                LoyaltyLot::query()->create(['customer_id' => $targetId, 'ledger_id' => $in->id, 'points' => $points, 'remaining' => $points, 'expires_at' => $lot->expires_at]);
                $source->available -= $points;
                $target->available += $points;
            }
            $orders = Entry::query()->where('customer_id', $sourceId)->where('bucket', Entry::PENDING)->where('order_id', '>', 0)->distinct()->pluck('order_id');
            foreach ($orders as $orderId) {
                [$owner, $pending] = $this->pendingOf((int) $orderId);
                if ($owner !== $sourceId || $pending <= 0) {
                    continue;
                }
                $this->entry($sourceId, Entry::ADJUST, Entry::PENDING, -$pending, (int) $orderId, "{$reference}:out", reason: $reference);
                $this->entry($targetId, Entry::ADJUST, Entry::PENDING, $pending, (int) $orderId, "{$reference}:in", reason: $reference);
                $source->pending -= $pending;
                $target->pending += $pending;
            }
            $spend = (int) Entry::query()->where('customer_id', $sourceId)->where('created_at', '>=', now()->subMonths(12))->sum('spend_amount');
            // Phát lại sau khi đã chuyển: dòng cũ ra khỏi 12 tháng trước dòng trừ nên tổng khác 0 — không chuyển lần hai.
            if ($spend !== 0 && ! Entry::query()->where('customer_id', $sourceId)->where('reference', "{$reference}:spend:out")->exists()) {
                $this->entry($sourceId, Entry::ADJUST, Entry::AVAILABLE, 0, 0, "{$reference}:spend:out", spend: -$spend, reason: $reference);
                $this->entry($targetId, Entry::ADJUST, Entry::AVAILABLE, 0, 0, "{$reference}:spend:in", spend: $spend, reason: $reference);
                $source->spend_12m = 0;
                $target->spend_12m += $spend;
            }
            $source->save();
            $target->save();
        });
    }

    /**
     * Điểm chờ còn lại của đơn và khách đang giữ (sau gộp hồ sơ có thể khác khách lúc đặt).
     *
     * @return array{0: int, 1: int}
     */
    public function pendingOf(int $orderId): array
    {
        $rows = Entry::query()->where('order_id', $orderId)->where(fn (Builder $query) => $query->where('bucket', Entry::PENDING)->orWhere('type', Entry::RELEASE))
            ->get(['customer_id', 'type', 'points']);
        $byCustomer = [];
        foreach ($rows as $row) {
            $byCustomer[$row->customer_id] = ($byCustomer[$row->customer_id] ?? 0) + ($row->type === Entry::RELEASE ? -$row->points : $row->points);
        }
        arsort($byCustomer);
        $customerId = (int) (array_key_first($byCustomer) ?? 0);

        return [$customerId, max(0, $byCustomer[$customerId] ?? 0)];
    }

    /**
     * Lô sắp hết hạn của khách (spec §7).
     *
     * @return list<array{points: int, expires_at: Carbon}>
     */
    public function expiring(int $customerId, int $days): array
    {
        return LoyaltyLot::query()->where('customer_id', $customerId)->where('remaining', '>', 0)->where('expires_at', '<=', now()->addDays($days))
            ->orderBy('expires_at')->get()->map(fn (LoyaltyLot $lot): array => ['points' => $lot->remaining, 'expires_at' => $lot->expires_at])->all();
    }

    private function expireLot(int $lotId, string $reason, Carbon $now): int
    {
        return DB::transaction(function () use ($lotId, $reason, $now): int {
            $customerId = (int) LoyaltyLot::query()->whereKey($lotId)->value('customer_id');
            $account = $this->lock($customerId);
            $lot = LoyaltyLot::query()->whereKey($lotId)->lockForUpdate()->first();
            if ($lot === null || $lot->remaining <= 0 || ($reason === 'expired' && $lot->expires_at->gt($now))) {
                return 0;
            }
            $points = $lot->remaining;
            if ($this->record($customerId, Entry::EXPIRE, Entry::AVAILABLE, -$points, 0, "lot:{$lot->id}", reason: $reason, meta: ['lots' => [['lot' => $lot->id, 'points' => $points]]]) === null) {
                return 0;
            }
            $lot->forceFill(['remaining' => 0])->save();
            $account->available = max(0, $account->available - $points);
            $account->save();

            return $points;
        });
    }

    /**
     * Trừ lô cũ trước (FIFO theo hạn). Gọi trong transaction đã khoá tài khoản.
     *
     * @return list<array{lot: int, points: int}>
     */
    private function consume(int $customerId, int $points): array
    {
        $taken = [];
        if ($points <= 0) {
            return $taken;
        }
        $lots = LoyaltyLot::query()->where('customer_id', $customerId)->where('remaining', '>', 0)->orderBy('expires_at')->orderBy('id')->lockForUpdate()->get();
        foreach ($lots as $lot) {
            if ($points === 0) {
                break;
            }
            $take = min($points, $lot->remaining);
            $lot->forceFill(['remaining' => $lot->remaining - $take])->save();
            $taken[] = ['lot' => $lot->id, 'points' => $take];
            $points -= $take;
        }

        return $taken;
    }

    private function addLot(int $customerId, int $points, int $ledgerId): void
    {
        LoyaltyLot::query()->create([
            'customer_id' => $customerId, 'ledger_id' => $ledgerId, 'points' => $points, 'remaining' => $points,
            'expires_at' => now()->addMonths(max(1, $this->settings->expiryMonths())),
        ]);
    }

    /** Cơ sở tính còn lại của đơn sau các lần thu hồi khi còn chờ (chi tiêu xét hạng). */
    private function remainingBase(int $orderId, int $base): int
    {
        $reverted = Entry::query()->where('type', Entry::REVERT)->where('order_id', $orderId)->where('bucket', Entry::PENDING)->get(['meta'])
            ->sum(fn (Entry $entry): int => (int) ($entry->meta['amount'] ?? $base));

        return max(0, $base - $reverted);
    }

    private function exists(string $type, int $orderId, string $reference): bool
    {
        return Entry::query()->where('type', $type)->where('order_id', $orderId)->where('reference', $reference)->exists();
    }

    /**
     * Ghi dòng sổ chống trùng: null khi khoá `(type, order_id, reference)` đã có. Gọi trong transaction đã khoá tài khoản —
     * event phát lại song song của cùng khách xếp hàng ở khoá đó; khoá duy nhất là lớp chặn cuối.
     *
     * @param  array<string, mixed>|null  $meta
     */
    private function record(int $customerId, string $type, string $bucket, int $points, int $orderId, string $reference, int $spend = 0, ?string $tierCode = null, ?string $reason = null, ?array $meta = null): ?Entry
    {
        if ($this->exists($type, $orderId, $reference)) {
            return null;
        }
        try {
            return DB::transaction(fn (): Entry => Entry::query()->create([
                'customer_id' => $customerId, 'type' => $type, 'bucket' => $bucket, 'points' => $points, 'order_id' => $orderId, 'reference' => $reference,
                'spend_amount' => $spend, 'tier_code' => $tierCode, 'reason' => $reason, 'meta' => $meta,
            ]));
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    private function entry(int $customerId, string $type, string $bucket, int $points, int $orderId, string $reference, int $spend = 0, ?string $actor = null, ?string $reason = null, ?array $meta = null): Entry
    {
        return Entry::query()->create([
            'customer_id' => $customerId, 'type' => $type, 'bucket' => $bucket, 'points' => $points, 'order_id' => $orderId, 'reference' => $reference,
            'spend_amount' => $spend, 'actor' => $actor, 'reason' => $reason, 'meta' => $meta,
        ]);
    }
}
