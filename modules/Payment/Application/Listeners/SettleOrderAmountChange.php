<?php

declare(strict_types=1);

namespace Modules\Payment\Application\Listeners;

use Modules\Ordering\Events\OrderAmountChangeRecorded;
use Modules\Payment\Application\PaymentSettlement;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

/**
 * Tổng đơn đổi khi nhân viên sửa đơn → khoản phải thu hoặc khoản hoàn theo tổng mới, cùng transaction.
 */
final class SettleOrderAmountChange
{
    public function __construct(
        private readonly PaymentSettlement $settlement,
        private readonly CurrentContext $context,
    ) {}

    public function handle(OrderAmountChangeRecorded $event): void
    {
        $change = $event->change;
        $this->context->runAs(ContextScope::system('order amount change'), fn () => $this->settlement->settleAmountChange(
            $change->orderId, $change->difference(), "order_{$change->kind}_changed:{$change->reason}", "order-change:{$change->changeId}",
        ));
    }
}
