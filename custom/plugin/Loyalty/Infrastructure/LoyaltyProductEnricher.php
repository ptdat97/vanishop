<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Infrastructure;

use Modules\Storefront\Contracts\StorefrontEnricher;
use Plugin\Loyalty\Application\LoyaltySettings;
use Plugin\Loyalty\Application\Tiers;
use Plugin\Loyalty\Domain\Points;

/**
 * Trang sản phẩm (native + Storefront API, spec §7.2): `extensions["vani.loyalty"]` = `{estimated_points, tier}` — điểm
 * tích từ giá thấp nhất theo hạng thấp nhất, giống nhau với mọi khách để trang cache được.
 */
final class LoyaltyProductEnricher implements StorefrontEnricher
{
    public function __construct(private readonly Tiers $tiers, private readonly LoyaltySettings $settings) {}

    public function resource(): string
    {
        return 'product';
    }

    public function enrich(array $items, string $locale): array
    {
        $tier = $this->tiers->all()->first();
        $result = [];
        foreach ($items as $product) {
            $amount = (int) ($product['price']['min']['amount'] ?? 0);
            $points = $amount <= 0 ? 0 : Points::earn($amount, $this->settings->earnUnit(), $tier->earn_multiplier_bp ?? 10_000);
            if ($points > 0) {
                $result[$product['id']] = ['estimated_points' => $points, 'tier' => $tier?->code];
            }
        }

        return $result;
    }
}
