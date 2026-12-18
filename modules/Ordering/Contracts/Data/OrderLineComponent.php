<?php

declare(strict_types=1);

namespace Modules\Ordering\Contracts\Data;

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
}
