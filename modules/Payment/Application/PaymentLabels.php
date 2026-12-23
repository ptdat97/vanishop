<?php

declare(strict_types=1);

namespace Modules\Payment\Application;

/**
 * Chữ cho người đọc của mã ghi trong khoản hoàn tiền và dòng đối soát.
 */
final class PaymentLabels
{
    /** `return:VN2612-000026-R1` → "Đổi/trả VN2612-000026-R1", `order_cancelled:payment_timeout` → "Huỷ đơn: Quá hạn thanh toán". */
    public static function refundReason(string $reason): string
    {
        $labels = (array) __('payment::labels.refund_reason');
        [$code, $detail] = [...explode(':', $reason, 2), ''];
        if (! isset($labels[$code])) {
            return $reason;
        }
        if ($detail === '') {
            return $labels[$code];
        }

        return $labels[$code].($code === 'return' ? ' ' : ': ').($labels[$detail] ?? $detail);
    }

    /** Nguồn do plugin ghi là mã plugin: giữ nguyên. */
    public static function reconciliationSource(string $source): string
    {
        return ((array) __('payment::labels.reconciliation_source'))[$source] ?? $source;
    }
}
