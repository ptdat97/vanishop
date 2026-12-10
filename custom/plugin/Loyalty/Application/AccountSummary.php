<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Application;

use Illuminate\Support\Carbon;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\MoneyFormatter;
use Plugin\Loyalty\Persistence\LoyaltyAccount;
use Plugin\Loyalty\Persistence\LoyaltyLedgerEntry as Entry;

/**
 * Dữ liệu điểm của khách cho Storefront API và trang tài khoản (spec §7.2) — một nguồn cho cả Blade và storefront ngoài.
 */
final class AccountSummary
{
    public function __construct(
        private readonly Tiers $tiers,
        private readonly Ledger $ledger,
        private readonly LoyaltySettings $settings,
        private readonly MoneyFormatter $money,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function of(int $customerId): array
    {
        $account = LoyaltyAccount::query()->find($customerId);
        $tier = $this->tiers->of($customerId);
        $next = $this->tiers->next($tier);
        $spend = $account->spend_12m ?? 0;
        $available = $account->available ?? 0;

        return [
            'tier' => $tier === null ? null : ['code' => $tier->code, 'name' => $tier->name, 'earn_multiplier' => $tier->earn_multiplier_bp / 10_000],
            'next_tier' => $next === null ? null : ['code' => $next->code, 'name' => $next->name, 'threshold' => $this->money->toArray(Money::vnd($next->threshold_amount)), 'remaining' => $this->money->toArray(Money::vnd(max(0, $next->threshold_amount - $spend)))],
            'spend_12m' => $this->money->toArray(Money::vnd($spend)),
            'available' => $available,
            'available_value' => $this->money->toArray(Money::vnd($available * $this->settings->pointValue())),
            'pending' => $account->pending ?? 0,
            'expiring' => array_map(fn (array $lot): array => ['points' => $lot['points'], 'expires_at' => $lot['expires_at']->toIso8601String()], $this->ledger->expiring($customerId, 30)),
            'rules' => [
                'earn_unit' => $this->money->toArray(Money::vnd($this->settings->earnUnit())),
                'point_value' => $this->money->toArray(Money::vnd($this->settings->pointValue())),
                'min_redeem' => $this->settings->minRedeem(),
                'max_redeem_percent' => $this->settings->maxRedeemPercent(),
                'expiry_months' => $this->settings->expiryMonths(),
            ],
        ];
    }

    /**
     * Hook `vani.customer.before_delete`: điểm chờ chặn khách tự xoá tài khoản (đơn còn dở); thông báo kèm số điểm khả
     * dụng sẽ mất khi xoá.
     *
     * @return list<array{type: string, reference: string, label: string}>
     */
    public function deletionBlockers(int $customerId): array
    {
        $account = LoyaltyAccount::query()->find($customerId);
        if ($account === null || $account->pending <= 0) {
            return [];
        }

        return [['type' => 'loyalty_points', 'reference' => (string) $account->pending, 'label' => __('vani-loyalty::storefront.deletion_pending', [
            'pending' => number_format($account->pending, 0, ',', '.'), 'available' => number_format($account->available, 0, ',', '.'),
        ])]];
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{page: int, per_page: int, total: int}}
     */
    public function ledger(int $customerId, int $page, int $perPage = 20): array
    {
        $paginator = Entry::query()->where('customer_id', $customerId)->where('points', '!=', 0)->orderByDesc('id')->paginate($perPage, page: $page);

        return [
            'data' => array_map(fn (Entry $entry): array => [
                'id' => $entry->id,
                'type' => $entry->type,
                'label' => __("vani-loyalty::storefront.types.{$entry->type}"),
                'points' => $entry->points,
                'bucket' => $entry->type === Entry::RELEASE ? Entry::AVAILABLE : $entry->bucket,
                'created_at' => Carbon::parse($entry->created_at)->toIso8601String(),
            ], $paginator->items()),
            'meta' => ['page' => $paginator->currentPage(), 'per_page' => $paginator->perPage(), 'total' => $paginator->total()],
        ];
    }
}
