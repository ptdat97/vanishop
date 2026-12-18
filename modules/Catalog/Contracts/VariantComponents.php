<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts;

use Modules\Catalog\Contracts\Data\VariantComponent;

/**
 * Service contract: SKU bán theo set và SKU thành phần (ADR-059). Set chỉ một cấp: thành phần không bao giờ là set.
 */
interface VariantComponents
{
    /**
     * @param  list<int>  $variantIds
     * @return array<int, list<VariantComponent>> SKU set => thành phần theo thứ tự (SKU không phải set thì không có mặt)
     */
    public function of(array $variantIds): array;

    /**
     * @param  list<int>  $componentVariantIds
     * @return list<int> các SKU set có ít nhất một trong các thành phần này
     */
    public function setsContaining(array $componentVariantIds): array;
}
