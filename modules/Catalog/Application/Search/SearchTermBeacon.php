<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Search;

use Illuminate\Contracts\Cache\Repository as Cache;
use Modules\Catalog\Contracts\Data\ProductSearchQuery;
use Modules\Catalog\Contracts\SearchTermRecorder;
use Modules\Catalog\Events\ProductsSearched;
use Modules\Shared\Domain\Text\VietnameseText;

/**
 * Beacon từ khoá khách tìm: lọc trùng, bỏ từ khoá có thông tin liên hệ, tự đếm số sản phẩm (không nhận từ trình duyệt) rồi phát
 * ProductsSearched. Core không lưu thống kê (plugin).
 */
final class SearchTermBeacon implements SearchTermRecorder
{
    private const int DEDUPE_MINUTES = 30;

    private const int MAX_LENGTH = 80;

    public function __construct(private readonly Cache $cache, private readonly ProductSearch $products) {}

    public function record(string $text, string $viewer): bool
    {
        $term = mb_substr(mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $text))), 0, self::MAX_LENGTH);
        $key = VietnameseText::normalize($term);
        if (mb_strlen($key) < 2 || $this->hasContact($term)) {
            return false;
        }
        if (! $this->cache->add('vani:search-term:'.hash('sha256', "{$viewer}|{$key}"), 1, now()->addMinutes(self::DEDUPE_MINUTES))) {
            return false;
        }

        $results = $this->products->search(new ProductSearchQuery(brandIds: [], now: now()->getTimestamp(), text: $text, perPage: 1))->total;
        event(new ProductsSearched($term, $results));

        return true;
    }

    /** Khách dán nhầm email hoặc số điện thoại vào ô tìm: không giữ lại. */
    private function hasContact(string $term): bool
    {
        return str_contains($term, '@') || preg_match('/\d{9}/', (string) preg_replace('/[\s.\-()]+/', '', $term)) === 1;
    }
}
