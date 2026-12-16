<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Catalog\Events\ProductListingProjected;
use Modules\Pricing\Application\ListPriceSync;
use Modules\Pricing\Events\PriceChanged;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

/**
 * Giá đổi → cập nhật giá niêm yết và giá bán thấp nhất của các sản phẩm liên quan sang Catalog. Catalog vừa dựng lại
 * sản phẩm (SKU mới, đổi trạng thái SKU) → giá bán thấp nhất (chỉ SKU đang bán) có thể đổi. Idempotent: luôn tính lại từ
 * giá hiện tại, nên chạy cho mọi bảng giá (kể cả bảng `base` vừa bị xoá) đều đúng.
 */
final class SyncListPrices implements ShouldQueue
{
    public string $queue = 'catalog-sync';

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    public function __construct(
        private readonly ListPriceSync $sync,
        private readonly CurrentContext $context,
    ) {}

    public function handle(PriceChanged|ProductListingProjected $event): void
    {
        $this->context->runAs(ContextScope::system('list price sync'), fn () => $event instanceof PriceChanged
            ? $this->sync->forVariants($event->variantIds)
            : $this->sync->forProducts($event->productIds));
    }
}
