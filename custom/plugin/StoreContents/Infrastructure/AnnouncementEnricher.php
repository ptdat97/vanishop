<?php

declare(strict_types=1);

namespace Plugin\StoreContents\Infrastructure;

use Modules\Storefront\Contracts\StorefrontEnricher;

/**
 * Vỏ cửa hàng `GET /store`: `extensions["vani.store-contents"].announcement` — thanh thông báo đang hiệu lực (các dòng
 * HTML nội dòng đã làm sạch, thời gian dừng/chuyển, màu, mốc kết thúc) cho Storefront API / headless. Tắt, ngoài khung
 * giờ hoặc không có dòng nào → không có khoá. Blade hiện cùng dữ liệu qua slot `layout.body_start`.
 */
final class AnnouncementEnricher implements StorefrontEnricher
{
    public function __construct(private readonly ExtraContent $content) {}

    public function resource(): string
    {
        return 'store';
    }

    public function enrich(array $items, string $locale): array
    {
        $announcement = $this->content->announcement($locale);
        if ($announcement === null) {
            return [];
        }

        return array_fill_keys(array_map(fn (array $item): string => (string) $item['id'], $items), ['announcement' => $announcement]);
    }
}
