<?php

declare(strict_types=1);

namespace Modules\Payment\Application\Listeners;

use Modules\Ordering\Events\OrderCancellationRecorded;
use Modules\Ordering\Events\OrderCancelled;
use Modules\Payment\Application\PaymentService;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

final class SettleOrderCancellation
{
    public function __construct(
        private readonly PaymentService $payments,
        private readonly CurrentContext $context,
    ) {}

    public function handle(OrderCancellationRecorded $event): void
    {
        $cancellation = $event->cancellation;
        if ($cancellation instanceof OrderCancelled) {
            $this->payments->settleCancelledOrder($cancellation->orderId, $cancellation->reason);

            return;
        }

        $this->context->runAs(ContextScope::system('partial cancellation'), fn () => $this->payments->settlePartialCancellation(
            $cancellation->orderId, $cancellation->amount, $cancellation->cancellationId, $cancellation->reason,
        ));
    }
}
