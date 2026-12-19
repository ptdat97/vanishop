<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Listeners;

use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Catalog\Events\ProductUpdated;
use Modules\Pricing\Application\SetPrices;
use Modules\Pricing\Events\PriceChanged;

/**
 * Giá niêm yết của món đổi, hoặc set vừa đổi món/phần trăm giảm → tính lại giá set. Chạy ngay (không qua hàng đợi) để nhân
 * viên thấy giá mới sau khi lưu. Ghi giá set phát `PriceChanged` một lần nữa rồi dừng: lượt sau không còn gì đổi.
 */
final class RefreshSetPrices
{
    public function __construct(
        private readonly SetPrices $sets,
        private readonly VariantDirectory $variants,
    ) {}

    public function handle(PriceChanged|ProductUpdated $event): void
    {
        if ($event instanceof ProductUpdated) {
            $this->sets->refresh($this->variants->variantIdsOf([$event->productId])[$event->productId] ?? []);
        } elseif ($this->sets->isBaseList($event->priceListId)) {
            $this->sets->refresh($event->variantIds);
        }
    }
}
