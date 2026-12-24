<?php

declare(strict_types=1);

namespace Plugin\PromotionRules\Infrastructure;

use Modules\Storefront\Contracts\StorefrontEnricher;

/**
 * Thanh tiến độ miễn phí giao dưới `extensions["vani.promotion-rules"].free_shipping_progress` (G52): slot Blade và
 * storefront ngoài đọc cùng dữ liệu. Không có gì để hiện (Admin tắt, không có khuyến mãi phí giao tự động) → không gắn khoá.
 */
abstract class ProgressEnricher implements StorefrontEnricher
{
    public const string KEY = 'free_shipping_progress';

    public function __construct(protected readonly FreeShippingProgress $progress) {}

    public function enrich(array $items, string $locale): array
    {
        $result = [];
        foreach ($items as $item) {
            $progress = $this->progress($item);
            if ($progress !== null) {
                $result[$item['id']] = [self::KEY => $progress];
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    abstract protected function progress(array $item): ?array;
}
