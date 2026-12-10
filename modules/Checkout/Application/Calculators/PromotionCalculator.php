<?php

declare(strict_types=1);

namespace Modules\Checkout\Application\Calculators;

use Modules\Checkout\Contracts\Data\Adjustment;
use Modules\Checkout\Contracts\Data\ShippingOption;
use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Checkout\Contracts\Data\TotalsLine;
use Modules\Checkout\Contracts\TotalsCalculator;
use Modules\Promotion\Contracts\Data\PromotionContext;
use Modules\Promotion\Contracts\Data\PromotionLine;
use Modules\Promotion\Contracts\Data\PromotionResult;
use Modules\Promotion\Contracts\Data\PromotionShipping;
use Modules\Promotion\Contracts\PromotionEngine;
use Modules\Shared\Domain\Money\Money;

final class PromotionCalculator implements TotalsCalculator
{
    public function __construct(private readonly PromotionEngine $engine) {}

    public function code(): string
    {
        return 'promotion';
    }

    public function priority(): int
    {
        return 200;
    }

    public function calculate(TotalsContext $context): TotalsContext
    {
        $result = $this->evaluate($context);
        $discounts = $result->discountByLine();
        $context = $context
            ->withLines(array_map(fn (TotalsLine $line): TotalsLine => $line->withDiscount($line->discount->add($context->money($discounts[$line->key] ?? 0))), $context->lines))
            ->withPromotions($result);

        return $this->addAdjustments($context, $result, shipping: false);
    }

    public function calculateShipping(TotalsContext $context, ShippingOption $shipping): TotalsContext
    {
        $result = $this->evaluate($context, new PromotionShipping($shipping->code, $shipping->fee));
        $discount = $result->shippingDiscount($context->currencyCode);
        $context = $context->withPromotions($result)->withShipping(new ShippingOption(
            $shipping->code, $shipping->label, $shipping->fee->subtract($discount), $shipping->source,
        ));

        return $this->addAdjustments($context, $result, shipping: true);
    }

    private function evaluate(TotalsContext $context, ?PromotionShipping $shipping = null): PromotionResult
    {
        return $this->engine->evaluate(new PromotionContext(
            $context->customerId,
            $context->currencyCode,
            array_map(fn (TotalsLine $line): PromotionLine => new PromotionLine($line->key, $line->brandId, $line->productId, $line->quantity, $line->unitPrice, $line->subtotal, $line->variantId, $line->compareAt, $line->priceListCode), $context->lines),
            $context->voucherCodes,
            $context->now,
            $context->attributes,
            $shipping,
            $shipping === null ? null : $context->promotions,
            deferShippingVouchers: $context->shippingMethod === null && $context->shippingAddress === null,
            // Thành tiền dòng luôn trước giảm; phần đã giảm (khuyến mãi tiền hàng, calculator plugin) đi riêng (0.5.192).
            priorDiscounts: $shipping === null ? [] : array_combine(
                array_map(fn (TotalsLine $line): int => $line->key, $context->lines),
                array_map(fn (TotalsLine $line): Money => $line->discount, $context->lines),
            ),
        ));
    }

    private function addAdjustments(TotalsContext $context, PromotionResult $result, bool $shipping): TotalsContext
    {
        foreach ($result->applied as $applied) {
            if (($applied->shippingDiscount !== null) !== $shipping) {
                continue;
            }
            $context = $context->withAdjustment(new Adjustment(
                type: 'promotion',
                source: 'core',
                code: $applied->voucherCode,
                label: $applied->name,
                amount: $applied->total->negate(),
                meta: ['promotion_id' => $applied->promotionId, 'voucher_id' => $applied->voucherId] + ($shipping ? ['target' => 'shipping'] : [])
                    // Decision trace (0.5.198): số đề xuất trước khi kẹp trần giảm, khuyến mãi bị mã này thay thế.
                    + ($applied->requested !== null ? ['requested_amount' => $applied->requested->amount] : [])
                    + ($applied->displaced !== [] ? ['displaced' => $applied->displaced] : []),
            ));
        }

        return $context;
    }
}
