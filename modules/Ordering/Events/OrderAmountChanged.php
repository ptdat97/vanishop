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

    public const string SHIPPING_FEE = 'shipping_fee';

    /** Thêm hàng hoặc tăng số lượng: dòng mới trên đơn. */
    public const string LINES_ADDED = 'lines_added';

    /**
     * @param  string  $changeId  mã lần sửa, duy nhất (`order_adjustments.code`)
     * @param  self::*  $kind  phần của đơn được sửa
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

    /** Hàng trong đơn đổi: vận đơn chưa rời kho phải dựng lại dù tiền thu hộ không đổi. */
    public function changesLines(): bool
    {
        return $this->kind === self::LINES_ADDED;
    }

    /** Dương: khách trả thêm; âm: khách được bớt. */
    public function difference(): int
    {
        return $this->toTotal - $this->fromTotal;
    }
}
