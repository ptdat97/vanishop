<?php

declare(strict_types=1);

namespace Plugin\ComplianceVn\Infrastructure;

use Modules\Storefront\Contracts\StorefrontEnricher;
use Plugin\ComplianceVn\Application\WebsiteOwner;

/**
 * Vỏ cửa hàng `GET /store`: `extensions["vani.compliance-vn"].moit_badge` là URL ảnh biểu tượng của Bộ Công Thương, cùng ảnh
 * với chân trang Blade. Chưa chọn ảnh hoặc chưa có link xác nhận → không có khoá.
 */
final class MoitBadgeEnricher implements StorefrontEnricher
{
    public function __construct(private readonly WebsiteOwner $owner) {}

    public function resource(): string
    {
        return 'store';
    }

    public function enrich(array $items, string $locale): array
    {
        $badge = $this->owner->footer($locale)['moit_badge'] ?? null;
        if ($badge === null) {
            return [];
        }

        return array_fill_keys(array_map(fn (array $item): string => (string) $item['id'], $items), ['moit_badge' => $badge]);
    }
}
