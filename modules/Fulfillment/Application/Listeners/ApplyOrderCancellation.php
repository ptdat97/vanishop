<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Application\Listeners;

use Illuminate\Support\Facades\DB;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Ordering\Events\OrderCancellationRecorded;
use Modules\Ordering\Events\OrderCancelled;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

final class ApplyOrderCancellation
{
    public function __construct(
        private readonly FulfillmentService $fulfillment,
        private readonly RebuildShipmentsOnLinesChanged $rebuild,
        private readonly CurrentContext $context,
    ) {}

    public function handle(OrderCancellationRecorded $event): void
    {
        $cancellation = $event->cancellation;
        $requiresCarrier = $this->fulfillment->requiresCarrierCancellation($cancellation->orderId);

        if ($cancellation instanceof OrderCancelled) {
            $cancel = fn () => $this->context->runAs(ContextScope::system('cancel shipments'), fn () => $this->fulfillment
                ->cancelOpenShipments($cancellation->orderId, $cancellation->reason, atomic: ! $requiresCarrier));

            if ($requiresCarrier) {
                DB::afterCommit($cancel);
            } else {
                $cancel();
            }

            return;
        }

        if ($requiresCarrier) {
            DB::afterCommit(fn () => $this->rebuild->handle($cancellation));
        } else {
            $this->rebuild->rebuild($cancellation->orderId, 'lines_cancelled', atomic: true);
        }
    }
}
