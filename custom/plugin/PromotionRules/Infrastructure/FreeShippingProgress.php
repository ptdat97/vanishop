<?php

declare(strict_types=1);

namespace Plugin\PromotionRules\Infrastructure;

use Modules\Promotion\Contracts\Data\PromotionHint;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\StoreLocale;
use Modules\Tenancy\Contracts\Settings;
use Plugin\PromotionRules\PromotionRulesServiceProvider;

/**
 * Thanh tiến độ miễn phí giao (0.5.5, chuyển từ `vani.shipping-flat-rate`): số liệu lấy từ giỏ/báo giá của Core —
 * `promotion_hints` (khuyến mãi tự động giảm phí giao suýt đạt, vd. "free_shipping" + "đơn tối thiểu") và
 * `shipping_discount` (đã được giảm phí giao). Một nguồn với phí giao thật: thanh tiến độ không tự tính ngưỡng.
 * Đặc tả: docs/05-plugin/specs/free-shipping-progress.md.
 */
final class FreeShippingProgress
{
    public function __construct(
        private readonly Settings $settings,
        private readonly MoneyFormatter $money,
    ) {}

    public function shownOn(string $position): bool
    {
        return (bool) ($this->setting('progress_enabled') ?? true) && (bool) ($this->setting("progress_on_{$position}") ?? true);
    }

    /**
     * Tiến độ từ giỏ/báo giá đã trình bày: gợi ý phí giao gần nhất → chưa đạt; không còn gợi ý mà đã được giảm phí giao →
     * đã đạt; còn lại (không có khuyến mãi phí giao tự động) → null. `$merchandise`: tiền hàng đang có, để tính phần trăm.
     *
     * @param  array<string, mixed>  $presented  có `promotion_hints`, `shipping_discount` (0.5.193)
     * @return array{remaining: array{amount: int, currency: string, formatted: string}, percent: int, achieved: bool, message: string, color: string|null}|null
     */
    public function forPresented(array $presented, int $merchandise, string $currency): ?array
    {
        if ($merchandise <= 0) {
            return null;
        }
        $shortfalls = array_map(
            fn (array $hint): int => (int) $hint['shortfall']['amount'],
            array_filter((array) ($presented['promotion_hints'] ?? []), fn (array $hint): bool => $hint['target'] === PromotionHint::TARGET_SHIPPING),
        );
        $remaining = $shortfalls === [] ? 0 : min($shortfalls);
        if ($remaining === 0 && (int) ($presented['shipping_discount']['amount'] ?? 0) <= 0) {
            return null;
        }
        $achieved = $remaining === 0;
        $template = $achieved
            ? $this->localized('progress_message_achieved', __('vani-promotion-rules::texts.free_shipping_progress.achieved'))
            : $this->localized('progress_message_pending', __('vani-promotion-rules::texts.free_shipping_progress.pending'));

        return [
            'remaining' => $this->money->toArray(Money::of($remaining, $currency)),
            'percent' => $achieved ? 100 : min(99, (int) floor($merchandise * 100 / ($merchandise + $remaining))),
            'achieved' => $achieved,
            'message' => str_replace('{amount}', $this->money->formatAmount($remaining, $currency), $template),
            'color' => $this->setting('progress_color'),
        ];
    }

    private function localized(string $key, string $default): string
    {
        $value = $this->setting($key.'.'.app()->getLocale()) ?? $this->setting($key.'.'.StoreLocale::default());

        return is_string($value) && trim($value) !== '' ? $value : $default;
    }

    private function setting(string $key): mixed
    {
        return $this->settings->get(PromotionRulesServiceProvider::ID, $key);
    }
}
