<?php

declare(strict_types=1);

namespace Modules\Checkout\Tests\Feature;

use Modules\Catalog\Application\Products\VariantComponentEditor;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Variant;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Inventory\Persistence\Models\Location;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Pricing\Persistence\Models\Price;
use Modules\Pricing\Persistence\Models\PriceList;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Promotion\Persistence\Models\Promotion;
use Modules\Shared\Contracts\Settings;

require_once __DIR__.'/../../../Inventory/Tests/Feature/InventoryTestHelpers.php';

final class CheckoutTestHelpers
{
    /**
     * Brand + 2 variant (S giá 300.000, M giá 200.000) + kho có tồn.
     *
     * @return array{brand: Brand, s: Variant, m: Variant, location: Location}
     */
    public static function store(string $slug = 'lumiere', int $stock = 10): array
    {
        $brand = Brand::factory()->create(['slug' => $slug, 'code' => strtoupper(substr($slug, 0, 2))]);
        [$s, $m] = P::variants(T::product($brand->id, ['name' => 'Đầm lụa']), ['S', 'M']);
        P::priceList(['code' => 'base'], [$s->id => [300_000], $m->id => [200_000]]);
        $location = I::location();
        I::stock($location, $s->id, $stock);
        I::stock($location, $m->id, $stock);

        return ['brand' => $brand, 's' => $s, 'm' => $m, 'location' => $location];
    }

    /**
     * Set bán một SKU 400.000 (ADR-059), mỗi phần tử một cỡ của cùng sản phẩm set.
     *
     * @param  array<string, array<int, int>>  $sizes  cỡ => (SKU món => số lượng trong một set)
     * @return array<string, Variant>
     */
    public static function sets(Brand $brand, array $sizes): array
    {
        $variants = array_combine(array_keys($sizes), P::variants(T::product($brand->id, ['name' => 'Set công sở']), array_keys($sizes)));
        T::seed(function () use ($variants, $sizes): void {
            $base = PriceList::query()->where('code', 'base')->sole();
            foreach ($variants as $size => $variant) {
                Price::query()->create(['price_list_id' => $base->id, 'variant_id' => $variant->id, 'amount' => 400_000]);
                app(VariantComponentEditor::class)->replace($variant->id, $sizes[$size]);
            }
        });

        return $variants;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function promotion(array $attributes = [], array $vouchers = []): Promotion
    {
        return T::seed(function () use ($attributes, $vouchers) {
            $promotion = Promotion::query()->create([
                'name' => $attributes['name'] ?? 'Giảm 10%', 'status' => 'active',
                'priority' => $attributes['priority'] ?? 0, 'stacking' => $attributes['stacking'] ?? 'combinable',
                'requires_voucher' => $attributes['requires_voucher'] ?? $vouchers !== [],
                'action_type' => $attributes['action_type'] ?? 'percent_off_product', 'action_config' => $attributes['action_config'] ?? ['basis_points' => 1000],
                'usage_limit' => $attributes['usage_limit'] ?? null, 'budget_amount' => $attributes['budget_amount'] ?? null,
                'usage_limit_per_customer' => $attributes['usage_limit_per_customer'] ?? null,
                'starts_at' => $attributes['starts_at'] ?? null, 'ends_at' => $attributes['ends_at'] ?? null,
            ]);
            foreach ($vouchers as $code => $limit) {
                $promotion->vouchers()->create(['code' => $code, 'usage_limit' => $limit, 'status' => 'active']);
            }

            return $promotion;
        });
    }

    /**
     * Bật điểm mở rộng tự xác nhận đơn COD của `vani.cod` (ADR-046 chốt ①; mặc định tắt) — cho test kiểm luồng **sau**
     * khi đơn đã xác nhận (vận đơn, tồn, đổi trả, tích hợp), để mỗi đơn COD vừa đặt đã `confirmed` → `processing`.
     */
    public static function autoConfirmCod(): void
    {
        T::seed(fn () => app(Settings::class)->set('vani.cod', 'auto_confirm_mode', 'all'));
    }

    /**
     * Phí giao cố định 0 — cho test không xét phí giao. Trước Core 0.5.193 các test này dựa vào ngưỡng miễn phí giao
     * mặc định 500.000 ₫ của `vani.shipping-flat-rate` (nay là khuyến mãi của `vani.promotion-rules`).
     */
    public static function freeShipping(): void
    {
        T::seed(fn () => app(Settings::class)->set('vani.shipping-flat-rate', 'fee', 0));
    }

    /**
     * @return array<string, mixed>
     */
    public static function orderPayload(array $overrides = []): array
    {
        return array_replace_recursive([
            'contact' => ['full_name' => 'Nguyễn Thị Lan', 'phone' => '0912 345 678', 'email' => 'Lan@Example.com'],
            'shipping_address' => ['province_code' => '29', 'province_name' => 'Thành phố Hồ Chí Minh', 'ward_code' => '70101065', 'ward_name' => 'Phường Bến Thành', 'street_line' => '12 Lê Lợi'],
            'shipping_method' => 'standard',
            'payment_method' => 'cod',
        ], $overrides);
    }
}
