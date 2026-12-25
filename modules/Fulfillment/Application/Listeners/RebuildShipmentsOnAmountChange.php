<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Application\Listeners;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Ordering\Events\OrderAmountChangeRecorded;
use Throwable;

/**
 * Tổng đơn đổi (L117) làm tiền thu hộ đổi → vận đơn chưa rời kho được huỷ và tạo lại. Vận đơn thủ công: cùng transaction;
 * vận đơn đã đặt ở hãng: sau commit (`vani:fulfillment:verify-shipments` báo đơn còn lệch nếu bước này mất).
 */
final class RebuildShipmentsOnAmountChange
{
    public function __construct(
        private readonly FulfillmentService $fulfillment,
        private readonly RebuildShipmentsOnLinesChanged $rebuild,
    ) {}

    public function handle(OrderAmountChangeRecorded $event): void
    {
        $orderId = $event->change->orderId;
        if (! $this->fulfillment->codOutdated($orderId)) {
            return;
        }
        if (! $this->fulfillment->requiresCarrierCancellation($orderId)) {
            $this->rebuild->rebuild($orderId, 'amount_changed', atomic: true);

            return;
        }

        DB::afterCommit(function () use ($orderId): void {
            try {
                $this->rebuild->rebuild($orderId, 'amount_changed');
            } catch (Throwable $exception) {
                Log::error('Không dựng lại được vận đơn sau khi đổi tổng đơn — nhân viên xử lý thủ công.', ['order_id' => $orderId, 'exception' => $exception]);
            }
        });
    }
}
