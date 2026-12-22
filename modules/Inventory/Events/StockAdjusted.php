<?php

declare(strict_types=1);

namespace Modules\Inventory\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Modules\Shared\Contracts\PluginApi;

#[PluginApi]
final readonly class StockAdjusted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $locationId,
        public int $variantId,
        public int $onHandDelta,
        public string $reason,
        /** Mã dòng trong sổ biến động (`StockJournal`): listener ghi lại để biết đã xử lý, lệnh quét so với sổ khi sự kiện bị mất. */
        public int $movementId,
        /** `receive` phiếu nhập (Core đã trừ hàng đang về) | `adjust` chỉnh tay, kiểm kê phiên | `sync` đặt lại số tồn */
        public string $type,
    ) {}
}
