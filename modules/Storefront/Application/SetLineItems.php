<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Modules\Catalog\Contracts\Data\VariantComponent;
use Modules\Catalog\Contracts\Data\VariantOptionsText;
use Modules\Catalog\Contracts\VariantComponents;
use Modules\Catalog\Contracts\VariantDirectory;

/**
 * Các món của dòng bán theo set (ADR-059) cho giỏ và báo giá checkout — đọc theo khai báo hiện tại; đơn đã đặt dùng bản chụp
 * trên dòng đơn, cùng dạng dữ liệu (`OrderLineComponent::items`).
 */
final readonly class SetLineItems
{
    public function __construct(
        private VariantComponents $components,
        private VariantDirectory $variants,
    ) {}

    /**
     * @param  array<int, array{variant_id: int, quantity: int}>  $lines  khoá dòng => SKU và số lượng
     * @return array<int, list<array{variant_id: int, sku: string, name: string, variant: string, quantity: int}>> khoá dòng => món, `quantity` = tổng số món của cả dòng (dòng SKU thường không có mặt)
     */
    public function forLines(array $lines): array
    {
        $sets = $this->components->of(array_values(array_unique(array_column($lines, 'variant_id'))));
        if ($sets === []) {
            return [];
        }
        $variants = $this->variants->find(array_values(array_unique(array_map(fn (VariantComponent $component): int => $component->variantId, array_merge(...array_values($sets))))));

        return array_map(fn (array $line): array => array_map(fn (VariantComponent $component): array => [
            'variant_id' => $component->variantId,
            'sku' => $variants[$component->variantId]->sku,
            'name' => $variants[$component->variantId]->productName,
            'variant' => VariantOptionsText::label($variants[$component->variantId]->options),
            'quantity' => $component->quantity * $line['quantity'],
        ], $sets[$line['variant_id']]), array_filter($lines, fn (array $line): bool => isset($sets[$line['variant_id']])));
    }
}
