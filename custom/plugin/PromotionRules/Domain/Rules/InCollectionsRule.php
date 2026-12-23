<?php

declare(strict_types=1);

namespace Plugin\PromotionRules\Domain\Rules;

use Modules\Catalog\Contracts\CollectionDirectory;
use Modules\Promotion\Contracts\CartContentRule;
use Modules\Promotion\Contracts\Data\Eligibility;
use Modules\Promotion\Contracts\Data\PromotionContext;

/**
 * Rule: chỉ áp dụng cho các sản phẩm thuộc một trong các bộ sưu tập chỉ định (đang hiển thị).
 * Cấu hình: {"collection_ids": [4, 9]} — id chứ không slug: slug đổi được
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
        return InProductsRule::validIds($config['collection_ids'] ?? null) ? [] : [__('vani-promotion-rules::texts.in_collections_rule.collection_ids_required')];
    }

    public function evaluate(PromotionContext $context, array $config, Eligibility $candidates): Eligibility
    {
        $wanted = array_map('intval', (array) ($config['collection_ids'] ?? []));
        $productIds = [];
        foreach ($candidates->keys as $key) {
            $productId = $context->line($key)?->productId;
            if ($productId !== null) {
                $productIds[] = $productId;
            }
        }
        $byProduct = $this->collections->idsForProducts($productIds);

        return new Eligibility(array_values(array_filter($candidates->keys,
            fn (int $key): bool => array_intersect($byProduct[$context->line($key)->productId ?? 0] ?? [], $wanted) !== [])));
    }
}
