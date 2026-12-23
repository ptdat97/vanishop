<?php

declare(strict_types=1);

namespace Plugin\PromotionRules\Domain\Rules;

use Modules\Catalog\Contracts\CatalogReader;
use Modules\Promotion\Contracts\CartContentRule;
use Modules\Promotion\Contracts\Data\Eligibility;
use Modules\Promotion\Contracts\Data\PromotionContext;

/**
 * Rule: chỉ áp dụng cho sản phẩm thuộc một trong các thương hiệu chỉ định (brand là thuộc tính catalog, ADR-028).
 * Cấu hình: {"brand_ids": [2, 5]} — id chứ không slug: slug đổi được. Thương hiệu đang ẩn không được giảm
 */
final class InBrandsRule implements CartContentRule
{
    public const string TYPE = 'in_brands';

    public function __construct(private readonly CatalogReader $catalog) {}

    public function type(): string
    {
        return self::TYPE;
    }

    public function label(): string
    {
        return __('vani-promotion-rules::texts.in_brands_rule.brand');
    }

    public function validateConfig(array $config): array
    {
        return InProductsRule::validIds($config['brand_ids'] ?? null) ? [] : [__('vani-promotion-rules::texts.in_brands_rule.brand_ids_required')];
    }

    public function evaluate(PromotionContext $context, array $config, Eligibility $candidates): Eligibility
    {
        $brandIds = array_intersect(array_column($this->catalog->brands(), 'id'), array_map('intval', (array) ($config['brand_ids'] ?? [])));

        return new Eligibility(array_values(array_filter($candidates->keys, fn (int $key): bool => in_array($context->line($key)?->brandId, $brandIds, true))));
    }
}
