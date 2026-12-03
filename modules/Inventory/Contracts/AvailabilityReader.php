<?php

declare(strict_types=1);

namespace Modules\Inventory\Contracts;

use Closure;
use Modules\Shared\Contracts\PluginApi;

/**
 * Service contract: số lượng có thể bán (ATS) của variant.
 */
#[PluginApi]
interface AvailabilityReader
{
    /** ATS của SKU thuộc sản phẩm không theo dõi tồn (luôn bán được) — đủ lớn cho mọi so sánh số lượng, không hiển thị ra ngoài. */
    public const int UNLIMITED = 1_000_000;

    /**
     * @param  list<int>  $variantIds
     * @return array<int, int> variant id => ATS (variant không có tồn → 0; sản phẩm không theo dõi tồn → UNLIMITED)
     */
    public function forVariants(array $variantIds): array;

    /**
     * Chạy `$read` trong phạm vi chỉ đọc (0.5.127, vd. dựng trang công khai): ATS mỗi SKU tra một lần, các lần đọc sau trong
     * phạm vi dùng lại. Không dùng cho thao tác ghi (giỏ, giữ hàng): ngoài phạm vi luôn đọc mới.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    public function readOnly(Closure $read): mixed;
}
