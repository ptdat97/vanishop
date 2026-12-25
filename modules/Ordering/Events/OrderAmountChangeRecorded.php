<?php

declare(strict_types=1);

namespace Modules\Ordering\Events;

use Modules\Shared\Contracts\InTransactionEvent;

/**
 * Tổng đơn vừa đổi, chưa commit: Core cập nhật khoản phải thu/hoàn rồi vận đơn trong cùng transaction.
 * Thông báo OrderAmountChanged vẫn được phát sau commit.
 */
final readonly class OrderAmountChangeRecorded implements InTransactionEvent
{
    public function __construct(public OrderAmountChanged $change) {}
}
