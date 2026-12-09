<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Products;

use Illuminate\Contracts\Cache\Repository as Cache;
use Modules\Catalog\Contracts\ProductViewRecorder;
use Modules\Catalog\Events\ProductViewed;
use Modules\Catalog\Persistence\Models\Product;

/**
 * Beacon lượt xem (§3.5-2): cùng người xem + cùng mẫu trong DEDUPE_MINUTES phút chỉ tính một (khoá cache, không ghi DB);
 * mẫu không còn hiển thị → bỏ qua. Lượt được tính → phát ProductViewed; Core không đếm hay lưu thống kê (plugin).
 */
final class ProductViewBeacon implements ProductViewRecorder
{
    private const int DEDUPE_MINUTES = 30;

    public function __construct(private readonly Cache $cache) {}

    public function record(int $productId, string $viewer, ?int $customerId): bool
    {
        if (! $this->cache->add('vani:view:'.hash('sha256', "{$viewer}|{$productId}"), 1, now()->addMinutes(self::DEDUPE_MINUTES))) {
            return false;
        }
        if (! Product::query()->whereKey($productId)->where('status', 'active')->exists()) {
            return false;
        }
        event(new ProductViewed($productId, $customerId));

        return true;
    }
}
