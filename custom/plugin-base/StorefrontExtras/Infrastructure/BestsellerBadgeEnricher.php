<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure;

use Modules\Shared\Contracts\Settings;
use Modules\Storefront\Contracts\StorefrontEnricher;
use Plugin\StorefrontExtras\StorefrontExtrasServiceProvider;

/** Thẻ sản phẩm: `extensions["vani.storefront-extras"].bestseller = true` cho N sản phẩm bán nhiều nhất 30 ngày (N = 0: tắt). */
final class BestsellerBadgeEnricher implements StorefrontEnricher
{
    public const string SETTING = 'bestseller_badge_count';

    public const int DEFAULT = 10;

    public function __construct(private readonly Bestsellers $bestsellers, private readonly Settings $settings) {}

    public function resource(): string
    {
        return 'product_card';
    }

    public function enrich(array $items, string $locale): array
    {
        $count = max(0, min(50, (int) $this->settings->get(StorefrontExtrasServiceProvider::ID, self::SETTING, self::DEFAULT)));
        if ($count === 0 || $items === []) {
            return [];
        }

        return array_fill_keys(array_intersect($this->bestsellers->top($count), array_column($items, 'id')), ['bestseller' => true]);
    }
}
