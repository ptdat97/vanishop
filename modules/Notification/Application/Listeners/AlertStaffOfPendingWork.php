<?php

declare(strict_types=1);

namespace Modules\Notification\Application\Listeners;

use Modules\Catalog\Contracts\Data\VariantOptionsText;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Inventory\Events\StockRanLow;
use Modules\Notification\Application\StaffAlerts;
use Modules\Notification\Application\StaffAlertSettings;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Payment\Events\RefundAwaitingPayout;
use Modules\Returns\Contracts\Data\ReturnView;
use Modules\Returns\Contracts\Returns;
use Modules\Returns\Events\ReturnRequested;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\MoneyFormatter;

/**
 * Báo nhân viên việc đang chờ họ: khách gửi yêu cầu đổi/trả, khoản hoàn phải tự chuyển, hàng sắp hết. Tin không có tên,
 * SĐT, địa chỉ hay lời nhắn của khách: nhân viên mở Admin để xem theo quyền.
 */
final class AlertStaffOfPendingWork
{
    public const string RETURN_REQUESTED = 'staff_return_requested';

    public const string REFUND_WAITING = 'staff_refund_waiting';

    public const string LOW_STOCK = 'staff_low_stock';

    /** Số SKU liệt kê trong một email; còn lại xem ở lưới tồn. */
    private const int LISTED_VARIANTS = 50;

    public function __construct(
        private readonly StaffAlerts $alerts,
        private readonly OrderReader $orders,
        private readonly Returns $returns,
        private readonly VariantDirectory $variants,
        private readonly MoneyFormatter $money,
    ) {}

    /** Nhân viên tự tạo yêu cầu hộ khách thì đã biết, không báo. */
    public function returnRequested(ReturnRequested $event): void
    {
        if ($event->source === 'staff') {
            return;
        }
        $this->alerts->send(StaffAlertSettings::RETURN_EMAILS, self::RETURN_REQUESTED, (string) $event->returnId, function (string $locale) use ($event): ?array {
            $order = $this->orders->find($event->orderId);
            $return = array_find($this->returns->forOrder($event->orderId), fn (ReturnView $return): bool => $return->id === $event->returnId);

            return $order === null || $return === null ? null : [
                'order_number' => $order->number,
                'return_number' => $return->number,
                'return_reason' => $this->returns->reasonLabel($return->reasonCode, $locale),
                'return_items' => implode("\n", array_map(fn (array $line): string => "- {$line['quantity']} × {$line['name']} ({$line['sku']})", $return->lines)),
                'return_url' => route('admin.returns.returns.show', ['return' => $return->id]),
            ];
        });
    }

    public function refundAwaitingPayout(RefundAwaitingPayout $event): void
    {
        $this->alerts->send(StaffAlertSettings::REFUND_EMAILS, self::REFUND_WAITING, (string) $event->refundId, function (string $locale) use ($event): ?array {
            $order = $this->orders->find($event->orderId);

            return $order === null ? null : [
                'order_number' => $order->number,
                'refund_amount' => $this->money->format(Money::of($event->amount, $order->currencyCode), $locale),
                'order_url' => route('admin.orders.orders.show', ['order' => $order->id]),
                'refunds_url' => route('admin.payment.payments.index').'#refunds',
            ];
        });
    }

    public function stockRanLow(StockRanLow $event): void
    {
        $this->alerts->send(StaffAlertSettings::LOW_STOCK_EMAILS, self::LOW_STOCK, $event->batchId, function (string $locale) use ($event): array {
            $listed = array_slice($event->sellable, 0, self::LISTED_VARIANTS, true);
            $variants = $this->variants->find(array_keys($listed));
            $lines = [];
            foreach ($listed as $variantId => $sellable) {
                $variant = $variants[$variantId] ?? null;
                if ($variant !== null) {
                    $name = implode(' · ', array_filter([$variant->productName, VariantOptionsText::label($variant->options)], fn (string $text): bool => $text !== ''));
                    $lines[] = "- {$name} ({$variant->sku}): ".($sellable === 0
                        ? __('notification::messages.staff_low_stock.out', [], $locale)
                        : __('notification::messages.staff_low_stock.left', ['count' => $sellable], $locale));
                }
            }
            $more = count($event->sellable) - count($listed);
            if ($more > 0) {
                $lines[] = __('notification::messages.staff_low_stock.more', ['count' => $more], $locale);
            }

            return ['stock_count' => (string) count($event->sellable), 'stock_items' => implode("\n", $lines), 'stock_url' => route('admin.inventory.stock.index', ['filter' => max($event->sellable) > 0 ? 'low' : 'out'])];
        });
    }
}
