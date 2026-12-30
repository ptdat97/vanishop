<?php

declare(strict_types=1);

namespace Modules\Catalog\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Modules\Shared\Contracts\PluginApi;

/**
 * Domain event công khai — dispatch sau khi transaction commit.
 */
#[PluginApi(PluginApi::EXPERIMENTAL)]
final readonly class ProductCreated implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $productId,
        public string $productCode,
    ) {}
}
