<?php

declare(strict_types=1);

namespace Modules\Pricing\Application;

use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Modules\Extension\Contracts\Extensions;
use Modules\Pricing\Contracts\CustomerGroupDirectory;
use Modules\Pricing\Contracts\Data\DiscountCap;
use Modules\Pricing\Contracts\Data\PriceDecision;
use Modules\Pricing\Contracts\Data\PricingContext;
use Modules\Pricing\Contracts\Data\ResolvedPrice;
use Modules\Pricing\Contracts\PriceResolver;
use Modules\Pricing\Contracts\PricingStrategy;
use Modules\Shared\Context\ReadOnlyRequest;
use Modules\Tenancy\Contracts\Settings;

/**
 * PriceResolver dùng PricingStrategy theo cấu hình `core.pricing.strategy` của cửa hàng (mặc định
 * VANI_PRICING_STRATEGY); strategy của plugin chỉ có mặt khi plugin được bật.
 *
 * Giá plugin đổi qua hook `vani.service.pricing.prices` vẫn trong trần giảm của cửa hàng (0.5.190): giá không thấp hơn
 * giá gốc của strategy × (1 − trần), giá gạch không cao hơn giá gốc đó (không phóng đại % giảm, không nới trần ở checkout).
 *
 * Trong phạm vi chỉ đọc (`ReadOnlyRequest`, dựng trang công khai) giá của một SKU với cùng ngữ cảnh tra một lần: trang sản
 * phẩm, thẻ sản phẩm liên kết và combo của plugin hỏi lại cùng SKU. Giỏ, đặt hàng (ghi) luôn tra mới.
 */
final class StrategyPriceResolver implements PriceResolver
{
    public function __construct(
        private readonly Extensions $extensions,
        private readonly Settings $settings,
        private readonly string $defaultCode,
        private readonly CustomerGroupDirectory $groups,
        private readonly ReadOnlyRequest $readOnly,
    ) {}

    public function forVariants(array $variantIds, PricingContext $context): array
    {
        // Nhóm khách tra một lần ở đây để mọi strategy (kể cả của plugin) nhận cùng ngữ cảnh.
        if ($context->customerGroupId === null && $context->customerId !== null) {
            $context = new PricingContext($context->now, $this->groups->groupOf($context->customerId), $context->customerId);
        }

        $prices = $this->readOnly->rememberMany(
            "pricing.prices:{$context->now}:{$context->customerGroupId}:{$context->customerId}:",
            array_values(array_unique($variantIds)),
            fn (array $missing): array => $this->load($missing, $context),
        );

        return array_filter($prices, fn (?ResolvedPrice $price): bool => $price !== null);
    }

    /**
     * @param  list<int>  $variantIds
     * @return array<int, ResolvedPrice>
     */
    private function load(array $variantIds, PricingContext $context): array
    {
        $strategy = $this->strategy();
        $resolved = array_map(
            fn (ResolvedPrice $price): ResolvedPrice => $price->decision === null ? $price->withDecision(new PriceDecision($strategy->code(), PriceDecision::REASON_STRATEGY)) : $price,
            $strategy->resolve($variantIds, $context),
        );

        return $this->withinCap(vani_filter('vani.service.pricing.prices', $resolved, $context), $resolved);
    }

    /**
     * @param  array<int, ResolvedPrice>  $filtered
     * @param  array<int, ResolvedPrice>  $resolved  kết quả strategy trước hook
     * @return array<int, ResolvedPrice>
     */
    private function withinCap(array $filtered, array $resolved): array
    {
        $capBasisPoints = DiscountCap::basisPoints($this->settings->get('core', DiscountCap::SETTING));
        foreach ($filtered as $variantId => $price) {
            $original = $resolved[$variantId] ?? null;
            if ($original === null || $price === $original) {
                continue;
            }
            $decision = $original->decision ?? new PriceDecision('', PriceDecision::REASON_STRATEGY);
            $reference = $original->compareAt !== null && $original->compareAt->greaterThan($original->amount) ? $original->compareAt : $original->amount;
            $floor = $reference->subtract($reference->percentage($capBasisPoints, \RoundingMode::TowardsZero));
            $amount = $price->amount->lessThan($floor) ? $floor : $price->amount;
            $compareAt = $price->compareAt !== null && $price->compareAt->greaterThan($reference) ? $original->compareAt : $price->compareAt;
            if ($amount !== $price->amount || $compareAt !== $price->compareAt) {
                Log::warning('Giá plugin vượt trần giảm, đã kẹp.', ['variant_id' => $variantId, 'amount' => $price->amount->amount, 'floor' => $floor->amount, 'compare_at' => $price->compareAt?->amount]);
                $percent = $compareAt !== null && $compareAt->greaterThan($amount) ? intdiv(($compareAt->amount - $amount->amount) * 100, $compareAt->amount) : null;
                $filtered[$variantId] = new ResolvedPrice($price->variantId, $amount, $compareAt, $percent, $price->priceListCode,
                    $decision->withAdjustment(PriceDecision::ADJUSTED_BY_PLUGIN_CAPPED, $original->amount->amount, $original->compareAt?->amount));

                continue;
            }
            if ($price->amount->amount !== $original->amount->amount || $price->compareAt?->amount !== $original->compareAt?->amount) {
                $filtered[$variantId] = $price->withDecision($decision->withAdjustment(PriceDecision::ADJUSTED_BY_PLUGIN, $original->amount->amount, $original->compareAt?->amount));
            } elseif ($price->decision === null) {
                $filtered[$variantId] = $price->withDecision($decision);
            }
        }

        return $filtered;
    }

    private function strategy(): PricingStrategy
    {
        $code = (string) $this->settings->get('core', 'pricing.strategy', $this->defaultCode);
        $strategy = $this->extensions->select(PricingStrategy::TAG, $code, $this->defaultCode);

        return $strategy instanceof PricingStrategy ? $strategy : throw new InvalidArgumentException("Pricing strategy [{$code}] chưa được đăng ký.");
    }
}
