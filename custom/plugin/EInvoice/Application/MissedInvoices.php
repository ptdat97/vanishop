<?php

declare(strict_types=1);

namespace Plugin\EInvoice\Application;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Returns\Contracts\ReturnStatistics;
use Plugin\EInvoice\Contracts\Data\InvoiceDraft;
use Plugin\EInvoice\Domain\InvoiceStatus;
use Plugin\EInvoice\Persistence\Invoice;

/**
 * Tìm hoá đơn bị thiếu do mất sự kiện (R40, L127). Hoá đơn điều chỉnh của đơn đã có hoá đơn gốc thì lập bù. Hoá đơn gốc chỉ
 * báo: đơn giao trước khi bật plugin hoặc đổi cài đặt trông giống hệt đơn mất sự kiện, mà hoá đơn là chứng từ pháp lý.
 */
final readonly class MissedInvoices
{
    /** Listener của việc vừa commit có thể còn đang chạy. */
    private const int GRACE_MINUTES = 10;

    /** Trả hàng có thể đến lâu sau khi giao: hạn trả tối đa 90 ngày, cộng thời gian xử lý. */
    private const int RETURN_LOOKBACK_DAYS = 180;

    private const int CHUNK = 200;

    public function __construct(
        private OrderReader $orders,
        private ReturnStatistics $returns,
        private EInvoiceSettings $settings,
        private Invoices $invoices,
    ) {}

    /**
     * @return array{adjusted: int, missing: list<string>} số hoá đơn điều chỉnh vừa lập bù; số đơn chưa có hoá đơn gốc
     */
    public function check(int $days): array
    {
        $settled = CarbonImmutable::now()->subMinutes(self::GRACE_MINUTES);
        $result = [
            'adjusted' => $this->adjustReturns(CarbonImmutable::now()->subDays(max($days, self::RETURN_LOOKBACK_DAYS)), $settled),
            'missing' => $this->ordersWithoutInvoice(CarbonImmutable::now()->subDays($days), $settled),
        ];
        if ($result['adjusted'] > 0 || $result['missing'] !== []) {
            Log::warning('Hoá đơn điện tử bị thiếu.', ['adjusted' => $result['adjusted'], 'missing' => count($result['missing']), 'sample' => array_slice($result['missing'], 0, 20)]);
        }

        return $result;
    }

    private function adjustReturns(CarbonImmutable $from, CarbonImmutable $settled): int
    {
        $adjusted = 0;
        Invoice::query()->where('kind', InvoiceDraft::ORIGINAL)->where('status', '!=', InvoiceStatus::Cancelled->value)->where('created_at', '>=', $from)
            ->chunkById(self::CHUNK, function (Collection $originals) use ($settled, &$adjusted): void {
                $originals = $originals->keyBy('order_id');
                $known = Invoice::query()->whereIn('order_id', $originals->keys())->whereNotNull('return_id')->pluck('return_id')->flip();
                foreach ($this->returns->resolvedByOrders($originals->keys()->all()) as $orderId => $returns) {
                    foreach ($returns as $return) {
                        $resolvedAt = $return['resolved_at'] === null ? null : CarbonImmutable::parse($return['resolved_at']);
                        // Trả hàng xong trước khi lập hoá đơn gốc: listener vốn không lập điều chỉnh, không phải sự kiện bị mất.
                        if ($resolvedAt === null || $resolvedAt->gt($settled) || $resolvedAt->lt($originals[$orderId]->created_at) || $known->has($return['return_id'])) {
                            continue;
                        }
                        $adjusted += $this->invoices->adjustForReturn($orderId, $return['return_id'], $return['lines']) === null ? 0 : 1;
                    }
                }
            });

        return $adjusted;
    }

    /**
     * @return list<string>
     */
    private function ordersWithoutInvoice(CarbonImmutable $since, CarbonImmutable $settled): array
    {
        $missing = [];
        $afterId = null;
        do {
            $page = $this->orders->changedSince($since, $afterId, self::CHUNK);
            $invoiced = Invoice::query()->where('kind', InvoiceDraft::ORIGINAL)->whereIn('order_id', array_map(fn (OrderData $order): int => $order->id, $page))->pluck('order_id')->flip();
            foreach ($page as $order) {
                $since = CarbonImmutable::parse((string) $order->updatedAt)->setTimezone((string) config('app.timezone')); // cột lưu theo giờ ứng dụng
                $afterId = $order->id;
                if ($since->gt($settled)) {
                    return $missing; // theo thứ tự thời gian: các đơn sau còn mới hơn
                }
                if (! $invoiced->has($order->id) && $this->shouldHaveInvoice($order)) {
                    $missing[] = $order->number;
                }
            }
        } while (count($page) === self::CHUNK);

        return $missing;
    }

    /** Cùng điều kiện với listener: đúng thời điểm lập trong cài đặt, đơn còn hiệu lực, khách cần hoá đơn. */
    private function shouldHaveInvoice(OrderData $order): bool
    {
        $due = match ($this->settings->issueOn()) {
            EInvoiceSettings::ISSUE_DELIVERED => $order->fulfillmentStatus === 'delivered' && $order->status !== OrderStatus::Cancelled,
            EInvoiceSettings::ISSUE_COMPLETED => $order->status === OrderStatus::Completed,
            default => false,
        };

        return $due && $order->totalAmount > 0 && Invoices::issuesAutomatically($order) && ($this->settings->consumerInvoices() || BuyerDetails::fromOrder($order)->company);
    }
}
