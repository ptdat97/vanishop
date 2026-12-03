<?php

declare(strict_types=1);

namespace Plugin\PromotionRules\Domain\Rules;

use Modules\Catalog\Contracts\CollectionDirectory;
use Modules\Promotion\Contracts\CartContentRule;
use Modules\Promotion\Contracts\Data\Eligibility;
use Modules\Promotion\Contracts\Data\PromotionContext;

/**
 * Rule: chỉ áp dụng cho các sản phẩm thuộc một trong các bộ sưu tập chỉ định.
 * Cấu hình: {"slugs": ["he-2026", "giam-gia"]}
 */
final class InCollectionsRule implements CartContentRule
{
    public const string TYPE = 'in_collections';

    public function __construct(private readonly CollectionDirectory $collections) {}

    public function type(): string
    {
        return self::TYPE;
    }

    public function label(): string
    {
        return __('vani-promotion-rules::texts.in_collections_rule.collection');
    }

    public function validateConfig(array $config): array
    {
        $slugs = $config['slugs'] ?? null;
        if (! is_array($slugs) || $slugs === []) {
            return [__('vani-promotion-rules::texts.in_collections_rule.non_empty_slugs_list_required')];
        }

        foreach ($slugs as $slug) {
            if (! is_string($slug) || trim($slug) === '') {
                return [__('vani-promotion-rules::texts.in_collections_rule.every_slug_slugs_must_non')];
            }
        }

        return [];
    }

    public function evaluate(PromotionContext $context, array $config, Eligibility $candidates): Eligibility
    {
        $allowedSlugs = array_fill_keys((array) ($config['slugs'] ?? []), true);
        if ($allowedSlugs === []) {
            return Eligibility::none();
        }

        $productIds = [];
        foreach ($candidates->keys as $key) {
            $line = $context->line($key);
            if ($line !== null) {
                $productIds[] = $line->productId;
            }
        }

        $productCollections = $this->collections->slugsForProducts($productIds);

        $matchingKeys = [];
        foreach ($candidates->keys as $key) {
            $line = $context->line($key);
            if ($line === null) {
                continue;
            }

            $lineSlugs = $productCollections[$line->productId] ?? [];
            foreach ($lineSlugs as $slug) {
                if (isset($allowedSlugs[$slug])) {
                    $matchingKeys[] = $key;
                    break;
                }
            }
        }

        return new Eligibility($matchingKeys);
    }
}
