<?php

declare(strict_types=1);

namespace Modules\Ordering\Contracts\Data;

use Modules\Catalog\Contracts\Data\VariantOptionsText;
use Modules\Shared\Contracts\PluginApi;

/**
 * Một món của dòng đơn bán theo set (ADR-059), chụp lúc đặt. `quantity` là số lượng trong **một** set — nhân với số lượng dòng
 * để ra số món. Tiền nằm ở dòng set; `listAmount` (giá niêm yết một món lúc đặt, null = chưa có giá) là trọng số chia tiền.
 */
#[PluginApi]
final readonly class OrderLineComponent
{
    /**
     * @param  list<array{type: string, name: string, code: string, value: string}>  $variantOptions
     */
    public function __construct(
        public int $variantId,
        public int $productId,
        public string $sku,
        public string $productName,
        public int $quantity,
        public array $variantOptions = [],
        public ?int $listAmount = null,
    ) {}

    /**
     * Dạng `ReservationLine::$components` của Inventory.
     *
     * @param  list<self>  $components
     * @return array<int, int> SKU thành phần => số lượng trong một set
     */
    public static function quantities(array $components): array
    {
        $quantities = [];
        foreach ($components as $component) {
            $quantities[$component->variantId] = $component->quantity;
        }

        return $quantities;
    }

    /**
     * Trọng số chia tiền dòng set cho **một đơn vị** của từng món: giá niêm yết lúc đặt; có món chưa có giá (hoặc mọi giá bằng
     * 0) thì mọi món ngang nhau.
     *
     * @param  list<self>  $components
     * @return array<int, int> SKU thành phần => trọng số một đơn vị
     */
    public static function unitWeights(array $components): array
    {
        $prices = array_map(fn (self $component): ?int => $component->listAmount, $components);
        $priced = ! in_array(null, $prices, true) && array_sum($prices) > 0;

        return array_combine(array_column($components, 'variantId'), array_map(fn (?int $price): int => $priced ? (int) $price : 1, $prices));
    }

    /**
     * Danh sách món để hiển thị (trang đơn, phiếu đóng gói, yêu cầu trả): `quantity` = tổng số món của `$sets` set.
     *
     * @param  list<self>  $components
     * @return list<array{variant_id: int, sku: string, name: string, variant: string, quantity: int}>
     */
    public static function items(array $components, int $sets): array
    {
        return array_map(fn (self $component): array => [
            'variant_id' => $component->variantId, 'sku' => $component->sku, 'name' => $component->productName,
            'variant' => VariantOptionsText::label($component->variantOptions), 'quantity' => $component->quantity * $sets,
        ], $components);
    }
}
