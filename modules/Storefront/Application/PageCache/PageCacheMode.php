<?php

declare(strict_types=1);

namespace Modules\Storefront\Application\PageCache;

/**
 * Chế độ cache trang (`vanishop.storefront.page_cache.mode`, ý nghĩa từng chế độ ở middleware `PublicPageCache`) và các dấu
 * trên request/response mà middleware, luồng cache, SEO và lệnh gỡ lỗi cùng đọc.
 */
final class PageCacheMode
{
    public const string APP = 'app';

    public const string CDN = 'cdn';

    public const string OFF = 'off';

    /** Có mặt khi trang chạy không phiên (`app`, `cdn`): HTML chung cho mọi khách. */
    public const string ATTRIBUTE = 'vani.page_cache';

    /** Có mặt trên mọi trang công khai, ở mọi chế độ (SEO: canonical, hreflang). */
    public const string PUBLIC_PAGE = 'vani.public_page';

    public const string HEADER = 'X-Vani-Cache';

    /** Tag của trang trả về (gỡ lỗi: `vani:page-cache:tags`). */
    public const string TAGS_ATTRIBUTE = 'vani.page_cache.tags';

    public static function current(): string
    {
        $mode = (string) config('vanishop.storefront.page_cache.mode', self::APP);

        return in_array($mode, [self::APP, self::CDN, self::OFF], true) ? $mode : self::APP;
    }
}
