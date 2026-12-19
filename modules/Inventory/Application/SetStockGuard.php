<?php

declare(strict_types=1);

namespace Modules\Inventory\Application;

use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\VariantComponents;
use Modules\Catalog\Contracts\VariantDirectory;

/**
 * Set không có tồn riêng (ADR-059): mọi đường nhập tồn từ chối SKU set, tồn luôn nằm ở SKU của từng món.
 */
final class SetStockGuard
{
    public function __construct(
        private readonly VariantComponents $components,
        private readonly VariantDirectory $variants,
    ) {}

    /**
     * @param  list<int>  $variantIds
     * @return list<int> SKU là set
     */
    public function sets(array $variantIds): array
    {
        return array_keys($this->components->of($variantIds));
    }

    /**
     * @param  list<int>  $variantIds
     *
     * @throws ValidationException
     */
    public function reject(array $variantIds, string $field): void
    {
        $sets = $this->sets($variantIds);
        if ($sets !== []) {
            $skus = array_map(fn (mixed $variant): string => $variant->sku, $this->variants->find($sets));
            throw ValidationException::withMessages([$field => __('inventory::messages.set_has_no_stock', ['sku' => implode(', ', $skus)])]);
        }
    }
}
