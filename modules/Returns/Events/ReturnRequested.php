<?php

declare(strict_types=1);

namespace Modules\Returns\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Modules\Shared\Contracts\PluginApi;

#[PluginApi]
final readonly class ReturnRequested implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  string|null  $publicId  0.3.17
     */
    public function __construct(public int $returnId, public int $orderId, public string $number, public string $source, public ?string $publicId = null) {}
}
