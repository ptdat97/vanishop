<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Application;

use Modules\Checkout\Contracts\Data\Adjustment;
use Modules\Checkout\Contracts\Data\CheckoutFieldContext;
use Modules\Checkout\Contracts\Data\CheckoutRequest;
use Modules\Checkout\Contracts\Data\Totals;
use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Checkout\Contracts\Data\TotalsLine;
use Modules\Checkout\Contracts\DiscountAllowance;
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
        private readonly DiscountAllowance $allowance,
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
        // Quote đã trừ phần đổi điểm của chính plugin → cộng trả lại vào cả tiền hàng và phần còn giảm được.
        $redeemed = $this->redemption($context->totals)['amount'] ?? 0;
        $max = $this->redeemable($this->merchandise($context->totals->lines) + $redeemed, $available, array_sum($this->rooms($context->totals->lines)) + $redeemed);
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
     * → dùng mức tối đa. Giảm giá phân bổ vào dòng theo thành tiền, không quá phần dòng còn giảm được (trần giảm của cửa
     * hàng) để số điểm trừ luôn khớp số tiền được giảm; kèm `Adjustment` để truy vết.
     */
    public function totals(TotalsContext $context): TotalsContext
    {
        $requested = (int) ($context->attributes[self::ATTRIBUTE] ?? 0);
        $signedIn = $this->shopper->customerId();
        if ($requested <= 0 || $signedIn === null || $signedIn !== $context->customerId || $context->currencyCode !== config('vanishop.currency')) {
            return $context;
        }
        $rooms = $this->rooms($context->lines);
        $max = $this->redeemable($this->merchandise($context->lines), $this->ledger->available($signedIn), array_sum($rooms));
        $points = min($requested, $max);
        if ($points < max(1, $this->settings->minRedeem())) {
            return $context;
        }
        $amount = $points * $this->settings->pointValue();
        $shares = $this->spread(Money::of($amount, $context->currencyCode), $context->lines, $rooms);
        $lines = array_map(fn (TotalsLine $line, int $share): TotalsLine => $line->withDiscount($line->discount->add($context->money($share))), $context->lines, $shares);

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

    private function redeemable(int $merchandise, int $available, int $room): int
    {
        return Points::redeemable($merchandise, $this->settings->maxRedeemPercent(), $this->settings->pointValue(), $available, $room);
    }

    /** @param  list<TotalsLine>  $lines */
    private function merchandise(array $lines): int
    {
        return max(0, array_sum(array_map(fn (TotalsLine $line): int => $line->total()->amount, $lines)));
    }

    /**
     * Số tiền mỗi dòng còn giảm được theo Core.
     *
     * @param  list<TotalsLine>  $lines
     * @return list<int>
     */
    private function rooms(array $lines): array
    {
        return array_map(fn (TotalsLine $line): int => $this->allowance->remaining($line)->amount, $lines);
    }

    /**
     * Chia tiền giảm theo thành tiền dòng; dòng đã đủ mức còn giảm được thì phần dư chia tiếp cho các dòng khác.
     *
     * @param  list<TotalsLine>  $lines
     * @param  list<int>  $rooms  tổng không nhỏ hơn $amount
     * @return list<int>
     */
    private function spread(Money $amount, array $lines, array $rooms): array
    {
        $shares = array_map(fn (): int => 0, $lines);
        while ($amount->amount > 0) {
            $weights = array_map(fn (TotalsLine $line, int $room, int $share): int => $share < $room ? $line->total()->amount : 0, $lines, $rooms, $shares);
            $before = array_sum($shares);
            $shares = array_map(fn (int $share, int $room, Money $part): int => min($room, $share + $part->amount), $shares, $rooms, $amount->allocate($weights));
            $amount = Money::of($amount->amount - (array_sum($shares) - $before), $amount->currency);
        }

        return $shares;
    }
}
