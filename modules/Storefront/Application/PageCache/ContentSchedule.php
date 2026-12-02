<?php

declare(strict_types=1);

namespace Modules\Storefront\Application\PageCache;

use Modules\Catalog\Contracts\PublicationSchedule;
use Modules\Pricing\Contracts\PriceListSchedule;

/**
 * Mốc đổi nội dung theo lịch chung mọi trang (bảng giá bắt đầu/kết thúc, khung giờ bán sản phẩm) — hạn của bản cache trang
 * và của dữ liệu nhớ dựng từ giá (giỏ mini). Nhớ theo generation của cache trang (`PageCacheStore::nextScheduledChange`).
 */
final class ContentSchedule
{
    public function __construct(
        private readonly PageCacheStore $store,
        private readonly PriceListSchedule $prices,
        private readonly PublicationSchedule $publication,
    ) {}

    /** Unix timestamp, null = không có mốc. */
    public function nextChange(int $now): ?int
    {
        return $this->store->nextScheduledChange($now, (int) config('vanishop.storefront.page_cache.ttl', 3600), function () use ($now): ?int {
            $at = array_filter([$this->prices->nextChangeAfter($now), $this->publication->nextChangeAfter($now)], fn (?int $at): bool => $at !== null);

            return $at === [] ? null : min($at);
        });
    }
}
