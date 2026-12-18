<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Listeners;

use Modules\Catalog\Contracts\VariantComponents;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Catalog\Events\ProductListingProjected;
use Modules\Inventory\Events\AvailabilityChanged;

/**
 * Set không có tồn riêng (ADR-059): tồn của món đổi, hoặc món vừa đổi trạng thái bán, → phát `AvailabilityChanged` cho các set
 * chứa món đó để trang danh sách, lưới tồn, cache trang và plugin nghe sự kiện này cập nhật như SKU thường. Dừng sau một lượt
 * vì set không bao giờ là thành phần của set khác.
 */
final class SpreadAvailabilityToSets
{
    public function __construct(
        private readonly VariantComponents $components,
        private readonly VariantDirectory $variants,
    ) {}

    public function handle(AvailabilityChanged|ProductListingProjected $event): void
    {
        $variantIds = $event instanceof AvailabilityChanged ? $event->variantIds : array_merge([], ...array_values($this->variants->variantIdsOf($event->productIds)));
        $sets = $this->components->setsContaining($variantIds);
        if ($sets !== []) {
            event(new AvailabilityChanged($sets));
        }
    }
}
