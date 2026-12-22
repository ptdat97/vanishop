<?php

declare(strict_types=1);

namespace Modules\Customer\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Modules\Shared\Contracts\PluginApi;

/**
 * Hồ sơ `$sourceId` đã gộp vào `$targetId`. Có thể được phát lại (`vani:customers:replay`): listener chỉ xử lý phần còn ở
 * hồ sơ nguồn, chạy lại không cộng trùng. Khi phát lại, `$movedOrders` = 0.
 */
#[PluginApi]
final readonly class CustomerMerged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public int $sourceId, public int $targetId, public int $movedOrders) {}
}
