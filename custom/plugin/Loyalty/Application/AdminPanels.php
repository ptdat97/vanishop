<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Application;

use Illuminate\Support\Facades\Gate;
use Modules\Ordering\Contracts\Data\OrderDetail;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Domain\RuleViolation;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\StoreClock;
use Plugin\Loyalty\Persistence\LoyaltyAccount;
use Plugin\Loyalty\Persistence\LoyaltyLedgerEntry as Entry;

/**
 * Điểm trên màn Admin của Core (spec §7.1): tab "Tích điểm" + nút "Cộng/trừ điểm" trên trang khách (K1), panel trên trang đơn.
 */
final class AdminPanels
{
    public function __construct(
        private readonly Ledger $ledger,
        private readonly Tiers $tiers,
        private readonly MoneyFormatter $money,
    ) {}

    /**
     * @return list<array{label: string, value: string}>
     */
    public function customerRows(int $customerId): array
    {
        $account = LoyaltyAccount::query()->find($customerId);
        $tier = $this->tiers->of($customerId);
        $expiring = array_sum(array_column($this->ledger->expiring($customerId, 30), 'points'));
        $rows = [
            ['label' => __('vani-loyalty::texts.panel.tier'), 'value' => $tier->name ?? '—'],
            ['label' => __('vani-loyalty::texts.panel.available'), 'value' => self::points($account->available ?? 0)],
            ['label' => __('vani-loyalty::texts.panel.pending'), 'value' => self::points($account->pending ?? 0)],
            ['label' => __('vani-loyalty::texts.panel.expiring_30'), 'value' => self::points($expiring)],
            ['label' => __('vani-loyalty::texts.panel.spend_12m'), 'value' => $this->money->format(Money::vnd($account->spend_12m ?? 0))],
        ];
        foreach (Entry::query()->where('customer_id', $customerId)->orderByDesc('id')->limit(10)->get() as $entry) {
            $rows[] = ['label' => StoreClock::format($entry->created_at).' · '.__("vani-loyalty::texts.types.{$entry->type}"), 'value' => self::signed($entry).($entry->reason ? " ({$entry->reason})" : '')];
        }

        return $rows;
    }

    /**
     * Nút "Cộng/trừ điểm" (K1): số điểm có dấu (−50 = trừ) + lý do bắt buộc.
     *
     * @param  array<string, string>  $values
     */
    public function adjust(int $customerId, array $values): string
    {
        $raw = str_replace([' ', '.', ','], '', $values['points'] ?? '');
        if (preg_match('/^[+-]?\d{1,7}$/', $raw) !== 1 || (int) $raw === 0) {
            throw RuleViolation::of('loyalty.invalid_adjustment', __('vani-loyalty::texts.errors.adjust_invalid'));
        }
        $points = (int) $raw;
        $staff = vani_staff();
        $this->ledger->adjust($customerId, $points, $values['reason'] ?? '', 'staff:'.($staff->id ?? 0));

        return __($points > 0 ? 'vani-loyalty::texts.panel.added' : 'vani-loyalty::texts.panel.deducted', ['points' => self::points(abs($points))]);
    }

    /**
     * Panel trên trang đơn: điểm tích (chờ / khả dụng / đã thu hồi), điểm đã dùng.
     *
     * @return array<string, mixed>|null
     */
    public function orderPanel(OrderDetail $order): ?array
    {
        if (! Gate::allows('loyalty.view')) {
            return null;
        }
        $entries = Entry::query()->where('order_id', $order->id)->orderBy('id')->get();
        if ($entries->isEmpty()) {
            return null;
        }
        $sum = fn (string $type): int => (int) $entries->where('type', $type)->sum('points');
        $earned = $sum(Entry::EARN);
        $released = $sum(Entry::RELEASE);
        $rows = [
            ['label' => __('vani-loyalty::texts.panel.earned'), 'value' => self::points($earned)],
            ['label' => __('vani-loyalty::texts.panel.status'), 'value' => __($released > 0 ? 'vani-loyalty::texts.panel.released' : 'vani-loyalty::texts.panel.waiting')],
        ];
        if (($reverted = -$sum(Entry::REVERT)) > 0) {
            $rows[] = ['label' => __('vani-loyalty::texts.panel.reverted'), 'value' => self::points($reverted)];
        }
        if (($redeemed = -$sum(Entry::REDEEM)) > 0) {
            $rows[] = ['label' => __('vani-loyalty::texts.panel.redeemed'), 'value' => self::points($redeemed)];
        }
        if (($refunded = $sum(Entry::REFUND)) > 0) {
            $rows[] = ['label' => __('vani-loyalty::texts.panel.refunded'), 'value' => self::points($refunded)];
        }

        return ['title' => __('vani-loyalty::texts.panel.title'), 'rows' => $rows];
    }

    public static function points(int $points): string
    {
        return __('vani-loyalty::texts.points', ['points' => number_format($points, 0, ',', '.')]);
    }

    public static function signed(Entry $entry): string
    {
        $points = $entry->points;

        return ($points > 0 ? '+' : ($points < 0 ? '−' : '')).number_format(abs($points), 0, ',', '.');
    }
}
