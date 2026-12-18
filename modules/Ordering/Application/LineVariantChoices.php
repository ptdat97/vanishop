<?php

declare(strict_types=1);

namespace Modules\Ordering\Application;

use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Contracts\Data\VariantOptionsText;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Inventory\Contracts\AvailabilityReader;
use Modules\Ordering\Persistence\Models\OrderLine;

/**
 * Lựa chọn đổi size/màu cho từng dòng đơn còn hàng (L41): variant cùng sản phẩm đang bán, kèm số có thể bán. Admin tải
 * khi mở hộp đổi size (prop tải sau).
 */
final readonly class LineVariantChoices
{
    public function __construct(
        private VariantDirectory $variants,
        private CatalogReader $catalog,
        private AvailabilityReader $availability,
    ) {}

    /**
     * @return array<int, list<array{variant_id: int, sku: string, label: string, available: int|null}>> order_line_id => lựa chọn
     *                                                                                                   (trừ variant hiện tại; `available` null = không theo dõi tồn)
     */
    public function forOrder(int $orderId): array
    {
        $lines = OrderLine::query()->where('order_id', $orderId)->where('quantity', '>', 0)->get(['id', 'variant_id']);
        $own = $this->variants->find($lines->pluck('variant_id')->map(fn (mixed $id): int => (int) $id)->unique()->values()->all());

        $siblings = [];
        foreach ($own as $variant) {
            $siblings[$variant->productCode] ??= array_map(fn (mixed $sibling): int => $sibling->id, $this->variants->ofProductCode($variant->productCode));
        }
        $candidates = array_values(array_unique(array_merge([], ...array_values($siblings))));
        $sellable = $candidates === [] ? [] : $this->catalog->sellableVariants($candidates, app()->getLocale(), now()->getTimestamp());
        $stock = $sellable === [] ? [] : $this->availability->forVariants(array_keys($sellable));

        $choices = [];
        foreach ($lines as $line) {
            $current = $own[(int) $line->variant_id] ?? null;
            $choices[$line->id] = [];
            foreach ($current === null ? [] : $siblings[$current->productCode] as $variantId) {
                $variant = $sellable[$variantId] ?? null;
                if ($variant === null || $variantId === $current->id) {
                    continue;
                }
                $available = $stock[$variantId] ?? 0;
                $choices[$line->id][] = [
                    'variant_id' => $variantId, 'sku' => $variant->sku, 'label' => VariantOptionsText::label($variant->options),
                    'available' => $available >= AvailabilityReader::UNLIMITED ? null : $available,
                ];
            }
        }

        return $choices;
    }
}
