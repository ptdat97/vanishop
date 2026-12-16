<?php

declare(strict_types=1);

namespace Modules\Pricing\Application;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

/**
 * Tính lại giá niêm yết/giá bán thấp nhất cho các biến thể ngoài request — dùng khi giá khách thấy đổi mà không có
 * PriceChanged (suất giá hết hoặc mở lại). Idempotent nên thử lại được.
 */
final class SyncListPricesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    /**
     * @param  list<int>  $variantIds
     */
    public function __construct(public readonly array $variantIds)
    {
        $this->onQueue('catalog-sync');
        $this->afterCommit();
    }

    public function handle(ListPriceSync $sync, CurrentContext $context): void
    {
        $context->runAs(ContextScope::system('list price sync'), fn () => $sync->forVariants($this->variantIds));
    }
}
