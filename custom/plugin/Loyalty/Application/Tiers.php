<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Application;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Customer\Contracts\CustomerSegments;
use Modules\Identity\Contracts\AuditLogger;
use Plugin\Loyalty\LoyaltyServiceProvider;
use Plugin\Loyalty\Persistence\LoyaltyAccount;
use Plugin\Loyalty\Persistence\LoyaltyLedgerEntry;
use Plugin\Loyalty\Persistence\LoyaltyTier;

/**
 * Hạng theo chi tiêu 12 tháng (spec §5, D7, D8): lên hạng ngay khi đủ; giữ hạng tối thiểu 12 tháng rồi mới xét xuống.
 * Hạng gắn nhóm khách của Core — chỉ đổi nhóm khi khách đang ở nhóm của một hạng hoặc chưa có nhóm.
 */
final class Tiers
{
    public const string SOURCE = 'system:'.LoyaltyServiceProvider::ID;

    public function __construct(private readonly Ledger $ledger, private readonly CustomerSegments $segments, private readonly LoyaltyAlerts $alerts, private readonly AuditLogger $audit) {}

    /**
     * Hạng từ thấp tới cao.
     *
     * @return Collection<int, LoyaltyTier>
     */
    public function all(): Collection
    {
        return LoyaltyTier::query()->orderBy('threshold_amount')->orderBy('id')->get();
    }

    /**
     * Lưu cả bảng hạng (khoá lạc quan theo tổng `lock_version`).
     *
     * @param  list<array<string, mixed>>  $rows  dòng đã kiểm ở form
     */
    public function saveTable(array $rows, int $lockVersion): void
    {
        DB::transaction(function () use ($rows, $lockVersion): void {
            if ((int) LoyaltyTier::query()->lockForUpdate()->sum('lock_version') !== $lockVersion) {
                throw ValidationException::withMessages(['lock_version' => __('vani-loyalty::admin.errors.stale')]);
            }
            foreach ($rows as $row) {
                $tier = LoyaltyTier::query()->findOrFail($row['id']);
                $tier->fill([
                    'name' => $row['name'], 'threshold_amount' => (int) $row['threshold_amount'], 'earn_multiplier_bp' => (int) round(((float) $row['earn_multiplier']) * 10_000),
                    'customer_group_id' => $row['customer_group_id'] ?? null, 'birthday_points' => (int) $row['birthday_points'], 'lock_version' => $tier->lock_version + 1,
                ])->save();
            }
            $this->audit->record('loyalty.tiers.updated', 'loyalty_tier', 0, ['tiers' => array_map(fn (array $row): array => ['id' => $row['id'], 'threshold_amount' => $row['threshold_amount']], $rows)]);
        });
    }

    /** Hạng hiện tại của khách (chưa có tài khoản → hạng thấp nhất). */
    public function of(int $customerId): ?LoyaltyTier
    {
        $tierId = LoyaltyAccount::query()->whereKey($customerId)->value('tier_id');

        return ($tierId === null ? null : LoyaltyTier::query()->find($tierId)) ?? $this->all()->first();
    }

    /** Hạng kế tiếp (null = đã cao nhất). */
    public function next(?LoyaltyTier $tier): ?LoyaltyTier
    {
        return $this->all()->first(fn (LoyaltyTier $candidate): bool => $candidate->threshold_amount > ($tier->threshold_amount ?? -1));
    }

    public function spend(int $customerId): int
    {
        return max(0, (int) LoyaltyLedgerEntry::query()->where('customer_id', $customerId)->where('created_at', '>=', now()->subMonths(12))->sum('spend_amount'));
    }

    /**
     * Xét lại hạng: cập nhật chi tiêu 12 tháng; lên hạng ngay, xuống hạng chỉ khi `allowDowngrade` và đã giữ hạng đủ 12 tháng.
     *
     * @return array{from: ?string, to: string}|null hạng đã đổi
     */
    public function evaluate(int $customerId, bool $allowDowngrade = false): ?array
    {
        $tiers = $this->all();
        if ($tiers->isEmpty()) {
            return null;
        }
        $change = DB::transaction(function () use ($customerId, $allowDowngrade, $tiers): ?array {
            $account = $this->ledger->lock($customerId);
            $account->spend_12m = $this->spend($customerId);
            $target = $tiers->last(fn (LoyaltyTier $tier): bool => $tier->threshold_amount <= $account->spend_12m) ?? $tiers->first();
            $current = $account->tier_id === null ? null : $tiers->firstWhere('id', $account->tier_id);
            $up = $current === null || $target->threshold_amount > $current->threshold_amount;
            $down = $current !== null && $target->threshold_amount < $current->threshold_amount && $allowDowngrade
                && ($account->tier_since === null || $account->tier_since->lte(now()->subMonths(12)));
            if ($target->id === $current?->id || (! $up && ! $down)) {
                $account->save();

                return null;
            }
            $account->tier_id = $target->id;
            $account->tier_since = now();
            $account->save();

            $this->audit->record('loyalty.tier.changed', 'customer', $customerId, [
                'from' => $current?->code, 'to' => $target->code, 'spend_12m' => $account->spend_12m, 'downgrade' => ! $up,
            ]);

            return ['from' => $current, 'to' => $target];
        });
        if ($change === null) {
            return null;
        }
        $this->syncGroup($customerId, $change['to'], $tiers);
        // Chưa từng xét hạng = đang ở hạng thấp nhất: lên hạng trên đó cũng báo khách.
        $from = $change['from'] ?? $tiers->first();
        if ($from->id !== $change['to']->id) {
            $this->alerts->tierChanged($customerId, $from, $change['to']);
        }

        return ['from' => $change['from']?->code, 'to' => $change['to']->code];
    }

    /**
     * Khách đang ở nhóm gán tay (không thuộc hạng nào) nên không vào nhóm của hạng — Admin cảnh báo (spec §5). Null khi không
     * có gì để báo.
     *
     * @return array{group: string, tier_group: string}|null
     */
    public function manualGroupConflict(int $customerId): ?array
    {
        $tier = $this->of($customerId);
        if ($tier?->customer_group_id === null) {
            return null;
        }
        $tierGroups = $this->all()->pluck('customer_group_id')->filter()->map(fn (mixed $id): int => (int) $id)->all();
        $segment = $this->segments->segmentOf($customerId);
        if ($segment->groupId === null || in_array($segment->groupId, $tierGroups, true)) {
            return null;
        }
        $names = array_column($this->segments->groups(), 'name', 'id');

        return ['group' => (string) $segment->groupName, 'tier_group' => (string) ($names[$tier->customer_group_id] ?? '#'.$tier->customer_group_id)];
    }

    /**
     * Nhóm khách theo hạng; nhóm do nhân viên gán tay (không thuộc hạng nào) được giữ.
     *
     * @param  Collection<int, LoyaltyTier>  $tiers
     */
    private function syncGroup(int $customerId, LoyaltyTier $tier, Collection $tiers): void
    {
        $tierGroups = $tiers->pluck('customer_group_id')->filter()->map(fn (mixed $id): int => (int) $id)->all();
        if ($tierGroups === []) {
            return;
        }
        $current = $this->segments->segmentOf($customerId)->groupId;
        if (($current === null || in_array($current, $tierGroups, true)) && $current !== $tier->customer_group_id) {
            $this->segments->assignGroup($customerId, $tier->customer_group_id, self::SOURCE);
        }
    }
}
