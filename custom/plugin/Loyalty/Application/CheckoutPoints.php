<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Application;

use Modules\Checkout\Contracts\Data\Adjustment;
use Modules\Checkout\Contracts\Data\CheckoutFieldContext;
use Modules\Checkout\Contracts\Data\CheckoutRequest;
use Modules\Checkout\Contracts\Data\Totals;
use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Checkout\Contracts\Data\TotalsLine;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Ordering\Contracts\Data\OrderLineData;
use Modules\Ordering\Contracts\Data\PlacedOrder;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Storefront\Contracts\CurrentCart;
use Plugin\Loyalty\Domain\Points;
use Plugin\Loyalty\LoyaltyServiceProvider;

/**
 * Đổi điểm trừ tiền ở checkout (spec §4): ô "Dùng điểm" (chỉ khách đăng nhập có đủ điểm), giảm tiền phân bổ vào dòng qua
 * hook totals (chỉ đơn dùng tiền tệ của cửa hàng, ADR-061 §9), khoá + kiểm số dư trong transaction đặt hàng, trừ điểm khi đơn được tạo.
 */
final class CheckoutPoints
{
    public const string FIELD = 'points';

    public const string ATTRIBUTE = 'vani.loyalty.points';

    public const string TYPE = 'loyalty';

    public function __construct(
        private readonly Ledger $ledger,
        private readonly LoyaltySettings $settings,
        private readonly OrderReader $orders,
        private readonly MoneyFormatter $money,
        private readonly CurrentCart $shopper,
    ) {}

    /**
     * Trường checkout theo khách (K2): ẩn với khách vãng lai hoặc khi dùng được ít hơn mức tối thiểu. Mức tối đa chỉ ghi ở
     * gợi ý, không thành luật kiểm: nhập vượt thì dùng mức tối đa (spec §4) — mức này còn đổi theo giỏ giữa quote và đặt.
     *
     * @return list<FieldDefinition>
     */
    public function fields(CheckoutFieldContext $context): array
    {
        if ($context->customerId === null || $context->totals->currencyCode !== config('vanishop.currency')) {
            return [];
        }
        $available = $this->ledger->available($context->customerId);
        $max = $this->redeemable($this->merchandise($context->totals->lines, $context->totals->adjustments), $available);
        if ($max < max(1, $this->settings->minRedeem())) {
            return [];
        }

        return [FieldDefinition::int(self::FIELD, 'vani-loyalty::texts.checkout.use_points', help: __('vani-loyalty::texts.checkout.help', [
            'available' => $this->money->number($available),
            'value' => $this->money->format(Money::of($available * $this->settings->pointValue(), $context->totals->currencyCode)),
            'max' => $this->money->number($max),
            'min' => $this->money->number($this->settings->minRedeem()),
        ]), min: 0)];
    }

    /**
     * `vani.checkout.context`: số điểm khách nhập vào ngữ cảnh tính tổng.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function context(array $attributes, CheckoutRequest $request): array
    {
        $value = $request->extra[LoyaltyServiceProvider::ID][self::FIELD] ?? null;
        if (is_numeric($value) && (int) $value > 0) {
            $attributes[self::ATTRIBUTE] = (int) $value;
        }

        return $attributes;
    }

    /**
     * `vani.service.checkout.totals`: chỉ khách đang đăng nhập (không phải hồ sơ tìm theo SĐT), trong giới hạn (D5); nhập vượt
     * → dùng mức tối đa. Giảm giá phân bổ vào dòng theo thành tiền, kèm `Adjustment` để truy vết.
     */
    public function totals(TotalsContext $context): TotalsContext
    {
        $requested = (int) ($context->attributes[self::ATTRIBUTE] ?? 0);
        $signedIn = $this->shopper->customerId();
        if ($requested <= 0 || $signedIn === null || $signedIn !== $context->customerId || $context->currencyCode !== config('vanishop.currency')) {
            return $context;
        }
        $merchandise = $context->linesTotal()->amount;
        $max = $this->redeemable($merchandise, $this->ledger->available($signedIn));
        $points = min($requested, $max);
        if ($points < max(1, $this->settings->minRedeem())) {
            return $context;
        }
        $amount = min($merchandise, $points * $this->settings->pointValue());
        $shares = Money::of($amount, $context->currencyCode)->allocate(array_map(fn (TotalsLine $line): int => max(0, $line->total()->amount), $context->lines));
        $lines = array_map(fn (TotalsLine $line, Money $share): TotalsLine => $line->withDiscount($line->discount->add($share)), $context->lines, $shares);

        return $context->withLines($lines)->withAdjustment(new Adjustment(
            self::TYPE, LoyaltyServiceProvider::ID, null,
            __('vani-loyalty::texts.checkout.adjustment', ['points' => $this->money->number($points)]),
            Money::of(-$amount, $context->currencyCode),
            ['points' => $points, 'requested' => $requested],
        ));
    }

    /**
     * `vani.checkout.after_validate` (trong transaction đặt hàng): khoá tài khoản điểm và kiểm số dư — hai đơn đồng thời của
     * một khách xếp hàng ở khoá này.
     *
     * @return list<string>
     */
    public function validate(CheckoutRequest $request, Totals $totals): array
    {
        $redemption = $this->redemption($totals);
        $customerId = $this->shopper->customerId();
        if ($redemption === null || $customerId === null) {
            return [];
        }
        $account = $this->ledger->lock($customerId);

        return $account->available >= $redemption['points'] ? [] : [__('vani-loyalty::texts.errors.not_enough', ['available' => $account->available])];
    }

    /**
     * `vani.order.before_create`: ghi số điểm/tiền đã đổi vào `orders.meta`.
     *
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    public function meta(array $meta, CheckoutRequest $request, Totals $totals): array
    {
        $redemption = $this->redemption($totals);
        if ($redemption !== null) {
            $meta[LoyaltyServiceProvider::ID] = ['redeem_points' => $redemption['points'], 'redeem_amount' => $redemption['amount']];
        }

        return $meta;
    }

    /** Event `OrderPlacing` (trong transaction đặt hàng): trừ điểm; thiếu → ném lỗi, đơn rollback. */
    public function created(PlacedOrder $placed): void
    {
        $order = $this->orders->find($placed->id);
        $redeem = $order?->meta[LoyaltyServiceProvider::ID] ?? null;
        if ($order === null || $order->customerId === null || ! is_array($redeem) || (int) ($redeem['redeem_points'] ?? 0) <= 0) {
            return;
        }
        $base = array_sum(array_map(fn (OrderLineData $line): int => max(0, $line->totalAmount), $this->orders->lines($order->id)));
        $this->ledger->redeem($order->customerId, $order->id, (int) $redeem['redeem_points'], (int) $redeem['redeem_amount'], $base);
    }

    /** @return array{points: int, amount: int}|null */
    private function redemption(Totals $totals): ?array
    {
        foreach ($totals->adjustments as $adjustment) {
            if ($adjustment->source === LoyaltyServiceProvider::ID && $adjustment->type === self::TYPE) {
                return ['points' => (int) ($adjustment->meta['points'] ?? 0), 'amount' => -$adjustment->amount->amount];
            }
        }

        return null;
    }

    private function redeemable(int $merchandise, int $available): int
    {
        return Points::redeemable($merchandise, $this->settings->maxRedeemPercent(), $this->settings->pointValue(), $available);
    }

    /**
     * Tiền hàng trước phần giảm bằng điểm của chính plugin (quote đã có dòng đổi điểm thì cộng trả lại).
     *
     * @param  list<TotalsLine>  $lines
     * @param  list<Adjustment>  $adjustments
     */
    private function merchandise(array $lines, array $adjustments): int
    {
        $total = array_sum(array_map(fn (TotalsLine $line): int => $line->total()->amount, $lines));
        foreach ($adjustments as $adjustment) {
            if ($adjustment->source === LoyaltyServiceProvider::ID) {
                $total -= $adjustment->amount->amount;
            }
        }

        return max(0, $total);
    }
}
