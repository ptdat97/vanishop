<?php

declare(strict_types=1);

namespace Modules\Checkout\Application;

use Modules\Catalog\Contracts\CatalogReader;
use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Checkout\Contracts\Data\TotalsLine;
use Modules\Checkout\Contracts\TaxCalculator;
use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\Data\OrderLineDraft;
use Modules\Ordering\Contracts\LineComponents;
use Modules\Ordering\Contracts\LinePricing;
use Modules\Pricing\Contracts\Data\PricingContext;
use Modules\Pricing\Contracts\PriceResolver;
use Modules\Shared\Domain\Money\Money;

final class CurrentLinePricing implements LinePricing
{
    public function __construct(
        private readonly CatalogReader $catalog,
        private readonly PriceResolver $prices,
        private readonly TaxCalculator $tax,
        private readonly LineComponents $components,
    ) {}

    public function current(OrderData $order, array $quantities): array
    {
        $variantIds = array_keys($quantities);
        $now = now()->getTimestamp();
        $currency = $order->currencyCode;
        // Tên sản phẩm theo ngôn ngữ của đơn, như các dòng đặt lúc đầu.
        $variants = $this->catalog->sellableVariants($variantIds, $order->locale ?? app()->getLocale(), $now);
        $prices = $this->prices->forVariants($variantIds, new PricingContext($now, customerId: $order->customerId, currencyCode: $currency));

        $lines = [];
        foreach ($quantities as $variantId => $quantity) {
            $variant = $variants[$variantId] ?? null;
            $price = $prices[$variantId] ?? null;
            if ($variant === null || $price === null) {
                continue;
            }
            $lines[] = new TotalsLine(
                key: $variantId, variantId: $variantId, brandId: $variant->brandId, productId: $variant->productId, sku: $variant->sku, name: $variant->name,
                variantOptions: $variant->options, imageUrl: $variant->imageUrl, quantity: $quantity, unitPrice: $price->amount, compareAt: $price->compareAt,
                subtotal: $price->amount->multiply($quantity), discount: Money::zero($currency), brandName: $variant->brandName,
                priceListCode: $price->priceListCode, weightGram: $variant->weightGram, priceDecision: $price->decision,
            );
        }
        if ($lines === []) {
            return [];
        }

        $taxes = $this->tax->calculate(new TotalsContext($order->customerId, $currency, $lines, [], [], null, $order->shippingAddress, $now));
        $components = $this->components->snapshot(array_column($lines, 'variantId'));
        $drafts = [];
        foreach ($lines as $line) {
            $drafts[$line->variantId] = new OrderLineDraft(
                variantId: $line->variantId, sku: $line->sku, productName: $line->name, variantOptions: $line->variantOptions, imageUrl: $line->imageUrl,
                quantity: $line->quantity, unitAmount: $line->unitPrice->amount, compareAtAmount: $line->compareAt?->amount,
                subtotalAmount: $line->subtotal->amount, discountAmount: 0, totalAmount: $line->subtotal->amount,
                taxRateBp: $taxes[$line->key]['rate_bp'] ?? 0, taxAmount: $taxes[$line->key]['amount'] ?? 0,
                brandId: $line->brandId, brandName: $line->brandName, productId: $line->productId, priceListCode: $line->priceListCode,
                pricingTrace: array_filter(['price' => $line->priceDecision?->toArray()]), components: $components[$line->variantId] ?? [],
            );
        }

        return $drafts;
    }
}
