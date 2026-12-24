<?php

use Modules\Promotion\Testing\PromotionActionContract;
use Modules\Promotion\Testing\PromotionRuleContract;
use Modules\Storefront\Testing\StorefrontEnricherContract;
use Plugin\PromotionRules\Domain\Actions\BuyXGetYAction;
use Plugin\PromotionRules\Domain\Actions\FreeShippingAction;
use Plugin\PromotionRules\Domain\Rules\ExcludeOnSaleRule;
use Plugin\PromotionRules\Domain\Rules\FirstOrderOnlyRule;
use Plugin\PromotionRules\Domain\Rules\InBrandsRule;
use Plugin\PromotionRules\Domain\Rules\InCategoriesRule;
use Plugin\PromotionRules\Domain\Rules\InCollectionsRule;
use Plugin\PromotionRules\Domain\Rules\InProductsRule;
use Plugin\PromotionRules\Domain\Rules\MinOrderSubtotalRule;
use Plugin\PromotionRules\Domain\Rules\MinQuantityRule;
use Plugin\PromotionRules\Infrastructure\CartProgressEnricher;
use Plugin\PromotionRules\Infrastructure\QuoteProgressEnricher;

PromotionRuleContract::define('vani.promotion-rules min_order_subtotal', fn () => app(MinOrderSubtotalRule::class), ['min_subtotal' => 200_000], ['min_subtotal' => -1]);
PromotionRuleContract::define('vani.promotion-rules min_quantity', fn () => app(MinQuantityRule::class), ['min_quantity' => 2], ['min_quantity' => 0]);
PromotionRuleContract::define('vani.promotion-rules in_collections', fn () => app(InCollectionsRule::class), ['collection_ids' => [1]], ['collection_ids' => ['he-2026']]);
PromotionRuleContract::define('vani.promotion-rules first_order_only', fn () => app(FirstOrderOnlyRule::class), [], ['scope' => 'galaxy']);
PromotionRuleContract::define('vani.promotion-rules in_brands', fn () => app(InBrandsRule::class), ['brand_ids' => [1]], ['brand_ids' => []]);
PromotionRuleContract::define('vani.promotion-rules in_products', fn () => app(InProductsRule::class), ['product_ids' => [11]], ['product_ids' => ['a']]);
PromotionRuleContract::define('vani.promotion-rules in_categories', fn () => app(InCategoriesRule::class), ['category_ids' => [3]], ['category_ids' => []]);
PromotionRuleContract::define('vani.promotion-rules exclude_on_sale', fn () => app(ExcludeOnSaleRule::class), [], ['x' => 1]);

PromotionActionContract::define('vani.promotion-rules buy_x_get_y', fn () => new BuyXGetYAction, [
    'buy_product_ids' => [10], 'buy_quantity' => 2, 'get_product_ids' => [11], 'get_quantity' => 1, 'basis_points' => 5000,
], ['buy_product_ids' => [], 'buy_quantity' => 0]);
PromotionActionContract::define('vani.promotion-rules free_shipping', fn () => new FreeShippingAction, [], ['shipping_methods' => [], 'max_shipping_fee' => -1]);

$hints = [['name' => 'Freeship', 'target' => 'shipping', 'shortfall' => ['amount' => 200_000, 'currency' => 'VND', 'formatted' => '200.000 ₫'], 'message' => '']];
StorefrontEnricherContract::define('vani.promotion-rules cart', fn () => app(CartProgressEnricher::class), items: fn (): array => [['id' => 'gio', 'subtotal' => ['amount' => 300_000, 'currency' => 'VND'], 'promotion_hints' => $hints]]);
StorefrontEnricherContract::define('vani.promotion-rules quote', fn () => app(QuoteProgressEnricher::class), items: fn (): array => [['id' => 'quote', 'currency' => 'VND', 'lines' => [['total' => ['amount' => 300_000]]], 'promotion_hints' => $hints]]);
