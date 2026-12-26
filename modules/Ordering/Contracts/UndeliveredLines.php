<?php

declare(strict_types=1);

namespace Modules\Ordering\Contracts;

/**
 * Service contract (Fulfillment gọi): bỏ khỏi đơn phần hàng đã rời kho nhưng hoàn về, khi phần còn lại đã giao xong.
 */
interface UndeliveredLines
{
    /**
     * Giảm dòng, tiền và khoản phải thu/hoàn như huỷ một phần do shop (giữ ưu đãi). Đơn COD: phần phí giao không kiện nào
     * thu được thì bỏ. Tồn kho không đổi (kiện hoàn về đã nhập lại).
     *
     * @param  array<int, int>  $quantities  order_line_id => số lượng hoàn về
     * @param  int  $collected  tiền thu hộ của các kiện đã giao
     *
     * @throws OrderActionRejected
     */
    public function cancelUndelivered(int $orderId, array $quantities, int $collected, string $reason): void;
}
