<?php

declare(strict_types=1);

namespace Modules\Inventory\Application;

use Closure;

/**
 * ATS đã đọc trong một phạm vi chỉ đọc (`AvailabilityReader::readOnly`, vd. dựng trang công khai): trang sản phẩm đọc tồn
 * của cùng SKU ở nhiều chỗ (giá/tồn của trang, nhãn "sắp hết" của plugin, thẻ sản phẩm liên kết) — mỗi SKU tra một lần.
 * Ngoài phạm vi (giỏ, đặt hàng, giữ hàng) luôn đọc mới. Đăng ký `scoped`.
 */
final class AvailabilitySnapshot
{
    /** @var array<int, int>|null null = không trong phạm vi chỉ đọc */
    private ?array $values = null;

    /**
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    public function open(Closure $read): mixed
    {
        if ($this->values !== null) {
            return $read();
        }
        $this->values = [];
        try {
            return $read();
        } finally {
            $this->values = null;
        }
    }

    /**
     * @param  list<int>  $variantIds
     * @param  Closure(list<int>): array<int, int>  $load
     * @return array<int, int>
     */
    public function read(array $variantIds, Closure $load): array
    {
        if ($this->values === null) {
            return $load($variantIds);
        }
        $missing = array_values(array_diff($variantIds, array_keys($this->values)));
        if ($missing !== []) {
            $this->values += $load($missing);
        }

        return array_intersect_key($this->values, array_flip($variantIds));
    }
}
