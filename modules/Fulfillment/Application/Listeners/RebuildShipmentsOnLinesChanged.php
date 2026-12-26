<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Application\Listeners;

use Illuminate\Support\Facades\Log;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Application\FulfillmentSettings;
use Modules\Fulfillment\Contracts\FulfillmentRejected;
use Modules\Ordering\Events\OrderLinesCancelled;
use Modules\Ordering\Events\OrderLineVariantChanged;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Throwable;

/**
 * Huỷ một phần, đổi size/màu (L41): vận đơn chưa rời kho được huỷ (cả ở hãng) và tạo lại theo dòng + hàng giữ hiện tại,
 * thu hộ theo tổng mới. Lỗi → log, nhân viên tạo vận đơn thủ công (đơn đã commit).
 */
final class RebuildShipmentsOnLinesChanged
{
    public function __construct(
        private readonly FulfillmentService $fulfillment,
        private readonly CurrentContext $context,
        private readonly FulfillmentSettings $fulfillmentSettings,
    ) {}

    public function handle(OrderLinesCancelled|OrderLineVariantChanged $event): void
    {
        try {
            $this->rebuild($event->orderId, $event instanceof OrderLinesCancelled ? 'lines_cancelled' : 'line_variant_changed');
        } catch (FulfillmentRejected $exception) {
            // Cả đơn bị huỷ ngay sau khi sửa dòng (listener chạy sau commit): vận đơn mở đã huỷ, không cần dựng lại.
            if ($exception->errorCode() === 'shipment.order_not_ready' && ($exception->details()['status'] ?? null) === 'cancelled') {
                Log::info('Đơn đã huỷ trước khi dựng lại vận đơn — bỏ qua.', ['order_id' => $event->orderId]);

                return;
            }
            Log::error('Không dựng lại được vận đơn sau khi sửa dòng đơn — nhân viên xử lý thủ công.', ['order_id' => $event->orderId, 'exception' => $exception]);
        } catch (Throwable $exception) {
            Log::error('Không dựng lại được vận đơn sau khi sửa dòng đơn — nhân viên xử lý thủ công.', ['order_id' => $event->orderId, 'exception' => $exception]);
        }
    }

    public function rebuild(int $orderId, string $reason, bool $atomic = false): void
    {
        $this->context->runAs(ContextScope::system('rebuild shipments'), function () use ($orderId, $reason, $atomic): void {
            $this->fulfillment->cancelOpenShipments($orderId, $reason, $atomic);
            // Bỏ phần hoàn về của đơn đã giao xong: không còn hàng nào cần vận đơn.
            if ($this->fulfillmentSettings->autoCreate() && $this->fulfillment->missingQuantities($orderId) !== []) {
                $this->fulfillment->createForOrder($orderId);
            }
        });
    }
}
