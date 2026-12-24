<?php

declare(strict_types=1);

namespace Plugin\BackInStock\Infrastructure;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Báo một lô khách chờ của SKU. Nhiều lần đổi tồn trong lúc job còn chờ chỉ tạo một job. */
final class NotifyRestockedVariant implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    public int $uniqueFor = 900;

    public function __construct(public readonly int $variantId)
    {
        $this->onQueue('bulk');
    }

    public function uniqueId(): string
    {
        return (string) $this->variantId;
    }

    public function handle(RestockNotifier $notifier): void
    {
        $notifier->notify($this->variantId);
    }
}
