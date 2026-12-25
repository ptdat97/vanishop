<?php

declare(strict_types=1);

namespace Modules\Ordering\Domain;

/**
 * Giảm giá theo từng khuyến mãi trên một dòng đơn ứng với số lượng hiện tại. `meta.promotions` (ghi lúc đặt, 0.3.31)
 * lưu số tiền ứng với `meta.promotions_basis_qty` đơn vị (mặc định số lượng lúc đặt); huỷ một phần thu nhỏ theo tỷ lệ.
 */
final class LinePromotions
{
    /** `meta` của dòng thêm sau khi đặt (mã lần sửa, L117): không tham gia khuyến mãi của đơn. */
    public const string ADDED = 'added_change_id';

    /** `meta` của dòng thay cho hàng đã đặt (mã lần sửa, L117): tính vào điều kiện khuyến mãi của đơn nhưng không được giảm. */
    public const string REPLACED = 'replaced_change_id';

    /**
     * @param  array<string, mixed>|null  $meta
     * @return array<int, int> promotion id => số tiền (làm tròn xuống)
     */
    public static function current(?array $meta, int $quantity, int $cancelledQuantity): array
    {
        return self::scaled((array) ($meta['promotions'] ?? []), $meta, $quantity, $cancelledQuantity);
    }

    /**
     * Số đề xuất trước khi kẹp trần (`meta.promotions_requested`, 0.5.199) ứng với số lượng hiện tại — cùng mốc
     * `promotions_basis_qty` với {@see self::current()}. Chỉ có khuyến mãi bị kẹp trên dòng.
     *
     * @param  array<string, mixed>|null  $meta
     * @return array<int, int> promotion id => số tiền (làm tròn xuống)
     */
    public static function requested(?array $meta, int $quantity, int $cancelledQuantity): array
    {
        return self::scaled((array) ($meta['promotions_requested'] ?? []), $meta, $quantity, $cancelledQuantity);
    }

    /**
     * @param  array<int|string, mixed>  $amounts
     * @param  array<string, mixed>|null  $meta
     * @return array<int, int>
     */
    private static function scaled(array $amounts, ?array $meta, int $quantity, int $cancelledQuantity): array
    {
        $basis = (int) ($meta['promotions_basis_qty'] ?? ($quantity + $cancelledQuantity));
        if ($basis <= 0) {
            return [];
        }

        $current = [];
        foreach ($amounts as $promotionId => $amount) {
            $current[(int) $promotionId] = intdiv((int) $amount * $quantity, $basis);
        }

        return $current;
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    public static function known(?array $meta): bool
    {
        return isset($meta['promotions']) && is_array($meta['promotions']);
    }
}
