<?php

declare(strict_types=1);

namespace Plugin\Cod\Infrastructure;

use Modules\Ordering\Contracts\OrderReasonLabels;

/** Nhãn lịch sử đơn cho mã lý do của tự xác nhận COD (AutoConfirmCodOrder). */
final class CodReasonLabels implements OrderReasonLabels
{
    public function labels(): array
    {
        return [
            'cod_auto_confirm' => __('vani-cod::texts.reasons.auto_confirm'),
            'cod_auto_confirm_trusted' => __('vani-cod::texts.reasons.auto_confirm_trusted'),
        ];
    }
}
