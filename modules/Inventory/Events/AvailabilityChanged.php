<?php

declare(strict_types=1);

namespace Modules\Inventory\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Modules\Shared\Contracts\PluginApi;

/**
 * ATS có thể đã đổi (giữ/bỏ giữ/xuất/điều chỉnh) — cache, search index, feed có thể cập nhật.
 */
#[PluginApi]
final readonly class AvailabilityChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  list<int>  $variantIds
     * @param  list<int>  $plentiful  SKU trong `$variantIds` còn trên ngưỡng sắp hết của cửa hàng cả trước lẫn sau thay đổi:
     *                                nhãn còn hàng khách thấy không đổi. Rỗng = không biết, coi như có đổi.
     */
    public function __construct(public array $variantIds, public array $plentiful = []) {}
}
