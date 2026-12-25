<?php

declare(strict_types=1);

namespace Modules\Ordering\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Catalog\Contracts\Data\VariantOptionsText;
use Modules\Inventory\Contracts\AvailabilityReader;
use Modules\Inventory\Contracts\Data\ReservationLine;
use Modules\Inventory\Contracts\InventoryReservation;
use Modules\Inventory\Contracts\StockUnavailable;
use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\Data\OrderLineComponent;
use Modules\Ordering\Contracts\Data\OrderLineDraft;
use Modules\Ordering\Contracts\LinePricing;
use Modules\Ordering\Contracts\OrderActionRejected;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Domain\LinePromotions;
use Modules\Ordering\Events\OrderAmountChanged;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Ordering\Persistence\Models\OrderLine;
use Modules\Pricing\Contracts\Data\QuotaLine;
use Modules\Pricing\Contracts\PriceQuotas;

/**
 * Thêm hàng hoặc tăng số lượng trước khi hàng rời kho (L117 đợt 2). Hàng thêm luôn là dòng mới theo giá bán hiện tại, không
 * khuyến mãi, kể cả khi SKU đã có trên đơn: dòng cũ giữ đúng giá và ưu đãi. Phí giao giữ nguyên.
 */
final class OrderAdditions
{
    public function __construct(
        private readonly OrderReader $orders,
        private readonly LinePricing $pricing,
        private readonly PriceQuotas $quotas,
        private readonly InventoryReservation $inventory,
        private readonly AvailabilityReader $availability,
        private readonly OrderLineRecorder $lines,
        private readonly AmountChangeRecorder $changes,
    ) {}

    /** Đơn thay thế khi đổi hàng: giá trị hàng nằm ở đơn gốc và không trả lại được, hàng mua thêm phải ở đơn khác. */
    public static function allowed(Order $order): bool
    {
        return OrderCommands::canChangeAmounts($order) && $order->parent_order_id === null;
    }

    /**
     * Giá, tồn và tổng mới cho nhân viên xem trước khi lưu.
     *
     * @param  array<int, int>  $quantities  variant id => số lượng
     * @return array{lines: list<array{variant_id: int, sku: string, name: string, quantity: int, unit_amount: int, compare_at_amount: ?int, total_amount: int, available: ?int}>, unavailable: list<int>, issues: list<string>, total: int}
     */
    public function preview(Order $order, array $quantities): array
    {
        if (! self::allowed($order)) {
            throw OrderActionRejected::cannotAddLines();
        }
        $drafts = $this->pricing->current($this->data($order), $quantities);
        $stock = $drafts === [] ? [] : $this->availability->forVariants(array_keys($drafts));

        return [
            'lines' => array_values(array_map(function (OrderLineDraft $line) use ($stock): array {
                $available = $stock[$line->variantId] ?? 0;

                return [
                    'variant_id' => $line->variantId, 'sku' => $line->sku, 'name' => trim($line->productName.' '.VariantOptionsText::label($line->variantOptions)),
                    'quantity' => $line->quantity, 'unit_amount' => $line->unitAmount, 'compare_at_amount' => $line->compareAtAmount, 'total_amount' => $line->totalAmount,
                    'available' => $available >= AvailabilityReader::UNLIMITED ? null : $available,
                ];
            }, $drafts)),
            'unavailable' => array_values(array_diff(array_keys($quantities), array_keys($drafts))),
            'issues' => $this->quotaIssues($order, $drafts),
            'total' => $order->total_amount + array_sum(array_column($drafts, 'totalAmount')),
        ];
    }

    /**
     * @param  array<int, int>  $quantities  variant id => số lượng
     * @param  int  $expectedTotal  tổng mới nhân viên đã thấy và báo khách; giá đổi giữa chừng → từ chối
     */
    public function add(int $orderId, array $quantities, string $reason, int $expectedLockVersion, int $expectedTotal, bool $customerAgreed): void
    {
        DB::transaction(function () use ($orderId, $quantities, $reason, $expectedLockVersion, $expectedTotal, $customerAgreed): void {
            $order = $this->changes->lock($orderId, $expectedLockVersion);
            if (! self::allowed($order)) {
                throw OrderActionRejected::cannotAddLines();
            }
            $drafts = $this->pricing->current($this->data($order), $quantities);
            if ($quantities === [] || min($quantities) < 1 || array_diff_key($quantities, $drafts) !== []) {
                throw OrderActionRejected::invalidAddedLines('unavailable');
            }
            $issues = $this->quotaIssues($order, $drafts);
            if ($issues !== []) {
                throw OrderActionRejected::addedLinesOverQuota($issues);
            }
            $fromTotal = $order->total_amount;
            $amount = array_sum(array_column($drafts, 'totalAmount'));
            if ($fromTotal + $amount !== $expectedTotal) {
                throw OrderActionRejected::invalidAddedLines('price_changed');
            }
            $this->changes->requireAgreement($fromTotal, $expectedTotal, $customerAgreed);

            $changeId = (string) Str::ulid();
            try {
                $this->inventory->swapQuantities((string) $order->reservation_key, [],
                    array_values(array_map(fn (OrderLineDraft $line): ReservationLine => new ReservationLine($line->variantId, $line->quantity, OrderLineComponent::quantities($line->components)), $drafts)),
                    "order_lines_added:{$changeId}");
            } catch (StockUnavailable $exception) {
                throw OrderActionRejected::addedLineOutOfStock($drafts[$exception->variantId]->sku ?? '', $exception->available);
            }
            $this->quotas->consume($order->id, $order->customer_id === null ? null : (int) $order->customer_id, $this->quotaLines($drafts));

            $added = $this->lines->record($order, array_values($drafts), [LinePromotions::ADDED => $changeId]);
            $order->update([
                'subtotal_amount' => $order->subtotal_amount + array_sum(array_column($drafts, 'subtotalAmount')),
                'tax_amount' => $order->tax_amount + array_sum(array_column($drafts, 'taxAmount')),
                'total_amount' => $expectedTotal, 'lock_version' => $order->lock_version + 1,
            ]);
            $lines = array_map(fn (OrderLine $line): array => [
                'line_id' => $line->id, 'sku' => $line->sku, 'quantity' => $line->quantity, 'unit_amount' => $line->unit_amount, 'total' => $line->total_amount,
            ], $added);
            $this->changes->record($order, $changeId, OrderAmountChanged::LINES_ADDED, 'lines_added', $fromTotal, $reason,
                ['type' => 'lines_added', 'label' => __('ordering::texts.order_commands.lines_added'), 'amount' => $amount, 'meta' => ['lines' => $lines]],
                ['lines' => $lines]);
        }, attempts: 3);
    }

    private function data(Order $order): OrderData
    {
        return $this->orders->find($order->id) ?? throw OrderActionRejected::notFound();
    }

    /**
     * @param  array<int, OrderLineDraft>  $drafts
     * @return list<string>
     */
    private function quotaIssues(Order $order, array $drafts): array
    {
        return array_column($this->quotas->check($this->quotaLines($drafts), $order->customer_id === null ? null : (int) $order->customer_id), 'message');
    }

    /**
     * @param  array<int, OrderLineDraft>  $drafts
     * @return list<QuotaLine>
     */
    private function quotaLines(array $drafts): array
    {
        return array_values(array_map(fn (OrderLineDraft $line): QuotaLine => new QuotaLine($line->variantId, (int) $line->productId, $line->quantity, $line->priceListCode), $drafts));
    }
}
