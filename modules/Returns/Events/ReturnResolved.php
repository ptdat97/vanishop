<?php

declare(strict_types=1);

namespace Modules\Returns\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Modules\Shared\Contracts\PluginApi;

/**
 * Đã hoàn tất đổi/trả (đã nhập kho hàng bán được, đã tạo hoàn tiền). Listener: Integration, hoá đơn điều chỉnh (plugin).
 * `lines` (0.5.186): dòng đơn được trả — `refund_amount` là tiền hoàn tính theo dòng lúc yêu cầu; `refundedAmount` là số
 * thực hoàn (nhân viên có thể sửa, trừ phí gửi trả).
 */
#[PluginApi]
final readonly class ReturnResolved implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  string|null  $publicId  0.3.17
     * @param  string|null  $number  0.3.17
     * @param  int|null  $replacementOrderId  đơn thay thế khi đổi hàng (0.3.32)
     */
    /**
     * @param  list<array{order_line_id: int, quantity: int, refund_amount: int}>  $lines
     */
    public function __construct(public int $returnId, public int $orderId, public int $refundedAmount, public ?string $publicId = null, public ?string $number = null, public ?int $replacementOrderId = null, public array $lines = []) {}
}
