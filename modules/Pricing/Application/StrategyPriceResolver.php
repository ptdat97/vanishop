<?php

declare(strict_types=1);

namespace Modules\Pricing\Application;

use InvalidArgumentException;
use Modules\Catalog\Contracts\CustomsDirectory;
use Modules\Extension\Contracts\Extensions;
use Modules\Pricing\Contracts\CustomerGroupDirectory;
use Modules\Pricing\Contracts\Data\PriceDecision;
use Modules\Pricing\Contracts\Data\PricingContext;
use Modules\Pricing\Contracts\Data\ResolvedPrice;
use Modules\Pricing\Contracts\PriceResolver;
use Modules\Pricing\Contracts\PricingStrategy;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Context\ReadOnlyRequest;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\StoreCurrency;

/**
 * PriceResolver dùng PricingStrategy theo cấu hình `core.pricing.strategy` của cửa hàng;
 * strategy của plugin chỉ có mặt khi plugin được bật.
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
        private readonly CurrentContext $current,
        private readonly CustomsDirectory $customs,
    ) {}

    public function forVariants(array $variantIds, PricingContext $context): array
    {
        // Nhóm khách tra một lần ở đây để mọi strategy (kể cả của plugin) nhận cùng ngữ cảnh.
        if ($context->customerGroupId === null && $context->customerId !== null) {
            $context = new PricingContext($context->now, $this->groups->groupOf($context->customerId), $context->customerId, $context->currencyCode);
        }
        if ($context->currencyCode === null) {
            $context = new PricingContext($context->now, $context->customerGroupId, $context->customerId, $this->current->currencyCode());
        }

        $prices = $this->readOnly->rememberMany(
            "pricing.prices:{$context->now}:{$context->customerGroupId}:{$context->customerId}:{$context->currencyCode}:",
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
        // Bán ra nước ngoài cần đủ dữ liệu hải quan (ADR-061 §8): SKU thiếu coi như chưa có giá, nên trang, giỏ và đặt hàng cùng một luật.
        if ($context->currencyCode !== StoreCurrency::code()) {
            $variantIds = array_keys($this->customs->forVariants($variantIds));
        }
        $strategy = $this->strategy();
        // Strategy của plugin trả sai tiền tệ → coi như SKU chưa có giá, không để số tiền đi tiếp vào giỏ và đơn.
        $prices = array_filter($strategy->resolve($variantIds, $context), fn (ResolvedPrice $price): bool => $price->amount->currency->code === $context->currencyCode);

        return array_map(
            fn (ResolvedPrice $price): ResolvedPrice => $price->decision === null ? $price->withDecision(new PriceDecision($strategy->code(), PriceDecision::REASON_STRATEGY)) : $price,
            $prices,
        );
    }

    private function strategy(): PricingStrategy
    {
        $code = (string) $this->settings->get('core', 'pricing.strategy', $this->defaultCode);
        $strategy = $this->extensions->select(PricingStrategy::TAG, $code, $this->defaultCode);

        return $strategy instanceof PricingStrategy ? $strategy : throw new InvalidArgumentException("Pricing strategy [{$code}] chưa được đăng ký.");
    }
}
