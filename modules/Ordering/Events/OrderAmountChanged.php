<?php

declare(strict_types=1);

namespace Modules\Ordering\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Modules\Shared\Contracts\PluginApi;

/**
 * Nhân viên sửa đơn trước khi hàng rời kho làm tổng đơn đổi (L117), trừ huỷ bớt hàng (`OrderLinesCancelled`). Phát sau
 * commit: khoản phải thu/hoàn và vận đơn thủ công đã theo tổng mới.
 */
#[PluginApi]
final readonly class OrderAmountChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  string  $changeId  mã lần sửa, duy nhất (`order_adjustments.code`)
     * @param  string  $kind  phần của đơn được sửa: `shipping_fee`
     */
    public function __construct(
        public int $orderId,
        public string $publicId,
        public string $changeId,
        public string $kind,
        public int $fromTotal,
        public int $toTotal,
        public string $reason,
        public string $source,
    ) {}

    /** Dương: khách trả thêm; âm: khách được bớt. */
    public function difference(): int
    {
        return $this->toTotal - $this->fromTotal;
    }
}
