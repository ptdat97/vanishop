<?php

declare(strict_types=1);

namespace Plugin\CouponCode\Application;

use Plugin\CouponCode\Persistence\Coupon;

/**
 * Điều kiện của một mã → khuyến mãi của Core (action + rule của `vani.promotion-rules`). Thứ tự rule có chủ ý: phạm vi
 * sản phẩm → bỏ hàng đang giảm giá → đơn tối thiểu (tính trên hàng được giảm) → nhóm khách.
 */
final class CouponTerms
{
    public const array SCOPES = ['all', 'products', 'categories', 'collections', 'brands'];

    public const int MAX_PERCENT = 90;

    /** Kiểu giảm phí giao (0.1.13): action `free_shipping` — mã loại `shipping_discount` của Core (0.5.194). */
    public const string SHIPPING = 'shipping';

    /** Phạm vi → rule của `vani.promotion-rules` và khoá cấu hình. */
    private const array SCOPE_RULES = [
        'products' => ['in_products', 'product_ids'],
        'categories' => ['in_categories', 'category_ids'],
        'collections' => ['in_collections', 'collection_ids'],
        'brands' => ['in_brands', 'brand_ids'],
    ];

    public static function actionType(Coupon $coupon): string
    {
        return match ($coupon->discount_type) {
            'percent' => 'percent_off_product',
            self::SHIPPING => 'free_shipping',
            default => 'amount_off',
        };
    }

    /**
     * @return array<string, int>
     */
    public static function actionConfig(Coupon $coupon): array
    {
        if ($coupon->discount_type === self::SHIPPING) {
            return $coupon->max_discount === null ? [] : ['max_discount' => $coupon->max_discount];
        }
        if ($coupon->discount_type !== 'percent') {
            return ['amount' => $coupon->discount_value];
        }

        return ['basis_points' => $coupon->discount_value * 100] + ($coupon->max_discount === null ? [] : ['max_amount' => $coupon->max_discount]);
    }

    /**
     * @return list<array{type: string, config: array<string, mixed>}>
     */
    public static function rules(Coupon $coupon): array
    {
        $rules = [];
        if (isset(self::SCOPE_RULES[$coupon->scope_type])) {
            [$type, $key] = self::SCOPE_RULES[$coupon->scope_type];
            $rules[] = ['type' => $type, 'config' => [$key => array_map('intval', $coupon->scope_values)]];
        }
        if ($coupon->exclude_on_sale) {
            $rules[] = ['type' => 'exclude_on_sale', 'config' => []];
        }
        if ($coupon->min_subtotal !== null && $coupon->min_subtotal > 0) {
            $rules[] = ['type' => 'min_order_subtotal', 'config' => ['min_subtotal' => $coupon->min_subtotal, 'basis' => $coupon->min_subtotal_basis ?? 'after_discount']];
        }
        if ($coupon->customer_groups !== []) {
            $rules[] = ['type' => 'in_customer_groups', 'config' => ['groups' => array_map('strval', $coupon->customer_groups)]];
        }

        return $rules;
    }

    /** Mã có ghi số tiền (mức giảm, giảm tối đa, đơn tối thiểu): chỉ có nghĩa trong một tiền tệ (ADR-061). */
    public static function usesMoney(Coupon $coupon): bool
    {
        return $coupon->discount_type === 'amount' || $coupon->max_discount !== null || (int) $coupon->min_subtotal > 0;
    }

    public static function appliesToCurrency(Coupon $coupon, string $currencyCode): bool
    {
        return $coupon->currency_code === null || $coupon->currency_code === $currencyCode;
    }

    /**
     * Mã có áp cho sản phẩm này không (chỉ xét phạm vi; giá sale, đơn tối thiểu, nhóm khách xét ở giỏ).
     *
     * @param  list<int>  $categoryIds  danh mục của sản phẩm kèm danh mục cha
     * @param  list<int>  $collectionIds
     */
    public static function coversProduct(Coupon $coupon, int $productId, ?int $brandId, array $categoryIds, array $collectionIds): bool
    {
        $ids = array_map('intval', $coupon->scope_values);

        return match ($coupon->scope_type) {
            'products' => in_array($productId, $ids, true),
            'categories' => array_intersect($categoryIds, $ids) !== [],
            'collections' => array_intersect($collectionIds, $ids) !== [],
            'brands' => $brandId !== null && in_array($brandId, $ids, true),
            default => true,
        };
    }
}
