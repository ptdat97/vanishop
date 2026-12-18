<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Search;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Phiên bản read model trang danh sách (db-refactor L56): đổi mỗi khi `product_listing` / `product_facet_values` đổi
 * (ProductListingProjector, giá niêm yết, còn hàng, xoá giá trị thuộc tính, bật/tắt lọc). ProductSearch dùng làm khoá cache số
 * đếm và facet — đổi dữ liệu là cache cũ hết hiệu lực ngay, không cần xoá từng khoá.
 *
 * Chuỗi ngẫu nhiên chứ không phải bộ đếm: khoá bị đẩy khỏi store thì sinh phiên bản chưa từng dùng, không quay về số cũ.
 */
final class ListingCacheVersion
{
    private const string KEY = 'catalog:listing:version';

    public function __construct(private readonly Cache $cache) {}

    public function current(): string
    {
        $version = $this->cache->get(self::KEY);
        if (is_string($version)) {
            return $version;
        }
        $this->cache->forever(self::KEY, $version = Str::random(16));

        return $version;
    }

    /**
     * Đổi **sau commit**: đổi trong transaction thì request khác đọc dữ liệu cũ rồi nhớ dưới phiên bản mới.
     */
    public function bump(): void
    {
        DB::afterCommit(fn () => $this->cache->forever(self::KEY, Str::random(16)));
    }
}
