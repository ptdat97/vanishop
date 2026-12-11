<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Products;

use Modules\Catalog\Contracts\VariantUsage;
use Modules\Extension\Contracts\Extensions;

/**
 * Hỏi mọi nhà cung cấp `VariantUsage` (đơn, đổi trả, giỏ, tồn/giữ hàng, bảng giá… — variant-matrix §3.2) xem SKU nào đã phát
 * sinh dữ liệu. SKU đã phát sinh không bao giờ bị xoá hẳn (giữ lịch sử): ma trận biến thể chỉ ngừng bán, xoá sản phẩm bị
 * từ chối. Nhà cung cấp lỗi khi kiểm tra → coi mọi SKU là đã phát sinh (an toàn: không xoá).
 */
final class VariantUsages
{
    public function __construct(private readonly Extensions $extensions) {}

    /**
     * @param  list<int>  $variantIds
     * @return list<int> các SKU đã phát sinh ở bất kỳ nhà cung cấp nào
     */
    public function used(array $variantIds): array
    {
        return array_values(array_unique(array_merge([], ...array_values($this->usedBy($variantIds)))));
    }

    /**
     * SKU đã phát sinh theo mã nhà cung cấp (`ordering`, `returns`, `cart`, `inventory`, `pricing`, mã plugin…); nhà cung
     * cấp không thấy SKU nào thì không có mặt.
     *
     * @param  list<int>  $variantIds
     * @return array<string, list<int>>
     */
    public function usedBy(array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }
        $used = [];
        foreach ($this->extensions->implementations(VariantUsage::TAG, VariantUsage::class) as $usage) {
            $ids = array_map('intval', (array) $this->extensions->call($usage, fn (): array => $usage->used($variantIds), $variantIds, 'catalog.variant_usage.used'));
            $ids = array_values(array_unique(array_intersect($variantIds, $ids)));
            if ($ids !== []) {
                $used[$usage->code()] = array_values(array_unique([...$used[$usage->code()] ?? [], ...$ids]));
            }
        }

        return $used;
    }

    /**
     * Nhà cung cấp dọn dữ liệu phụ thuộc không đáng giữ của các SKU sắp bị xoá (giá niêm yết, dòng tồn bằng 0…). Gọi trong
     * transaction xoá, sau khi `used()` xác nhận không SKU nào đã phát sinh; lỗi → không xoá gì.
     *
     * @param  list<int>  $variantIds
     */
    public function release(array $variantIds): void
    {
        if ($variantIds === []) {
            return;
        }
        foreach ($this->extensions->implementations(VariantUsage::TAG, VariantUsage::class) as $usage) {
            $usage->release($variantIds);
        }
    }
}
