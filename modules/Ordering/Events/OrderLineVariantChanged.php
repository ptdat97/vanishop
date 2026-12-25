<?php

declare(strict_types=1);

namespace Modules\Ordering\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Modules\Shared\Contracts\PluginApi;

/**
 * Nhân viên đổi size/màu của một dòng đơn sang variant khác cùng sản phẩm trước khi hàng rời kho (L41). Đơn giá, giảm giá,
 * thuế và tổng đơn giữ nguyên; hàng giữ đã chuyển sang variant mới. Đổi một phần số lượng → dòng tách thành hai
 * (`$newLineId` khác `$lineId`). Listener tiêu biểu: dựng lại vận đơn chưa rời kho (Fulfillment).
 */
#[PluginApi]
final readonly class OrderLineVariantChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  int  $lineId  dòng gốc
     * @param  int  $newLineId  dòng mang variant mới (= `$lineId` khi đổi hết số lượng của dòng)
     * @param  string  $changeId  mã lần đổi, duy nhất
     */
    public function __construct(
        public int $orderId,
        public string $publicId,
        public int $lineId,
        public int $newLineId,
        public int $fromVariantId,
        public int $toVariantId,
        public int $quantity,
        public string $reason,
        public string $source,
        public string $changeId,
    ) {}
}
