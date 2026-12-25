<?php

declare(strict_types=1);

namespace Modules\Ordering\Application;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Inventory\Contracts\AvailabilityReader;
use Modules\Inventory\Contracts\Data\ReservationLine;
use Modules\Inventory\Contracts\InventoryReservation;
use Modules\Inventory\Contracts\StockUnavailable;
use Modules\Ordering\Contracts\Data\OrderLineComponent;
use Modules\Ordering\Contracts\Data\OrderLineDraft;
use Modules\Ordering\Contracts\LinePricing;
use Modules\Ordering\Contracts\OrderActionRejected;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Domain\LinePromotions;
use Modules\Ordering\Events\OrderAmountChanged;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Ordering\Persistence\Models\OrderFee;
use Modules\Ordering\Persistence\Models\OrderLine;
use Modules\Pricing\Contracts\Data\QuotaLine;
use Modules\Pricing\Contracts\PriceQuotas;

/**
 * Đổi hàng đã đặt sang mẫu khác trước khi hàng rời kho (L117 đợt 3). Phần đổi rời dòng cũ cùng ưu đãi của nó, mẫu mới là dòng
 * mới theo giá bán hiện tại, không khuyến mãi. Điều kiện khuyến mãi của hàng còn lại xét trên cả đơn sau khi đổi. Phí giao giữ
 * nguyên. Đổi size/màu cùng mẫu giữ giá: {@see OrderCommands::changeLineVariant()}.
 *
 * @phpstan-type Plan array{line: OrderLine, removed: array{subtotal: int, discount: int, tax: int, total: int}, draft: OrderLineDraft, marker: string, clawback: array{total: int, lines: array<int, int>, promotions: array<int, int>, detail: array<int, array<int, int>>}, clawback_tax: int, total: int}
 */
final class OrderReplacements
{
    public function __construct(
        private readonly OrderReader $orders,
        private readonly LinePricing $pricing,
        private readonly PriceQuotas $quotas,
        private readonly InventoryReservation $inventory,
        private readonly AvailabilityReader $availability,
        private readonly OrderLineRecorder $lines,
        private readonly PromotionClawback $clawback,
        private readonly AmountChangeRecorder $changes,
    ) {}

    /** Mẫu mới cũng là hàng mua thêm vào đơn: cùng điều kiện với thêm hàng. */
    public static function allowed(Order $order): bool
    {
        return OrderAdditions::allowed($order);
    }

    /**
     * Số cho nhân viên xem trước khi lưu. Chạy đúng phép tính của {@see replace()} rồi bỏ mọi thay đổi.
     *
     * @return array{line: array{variant_id: int, unit_amount: int, compare_at_amount: ?int, total_amount: int, available: ?int}, removed: int, clawback: int, issues: list<string>, total: int}
     */
    public function preview(Order $order, int $lineId, int $variantId, int $quantity): array
    {
        if (! self::allowed($order)) {
            throw OrderActionRejected::cannotReplaceLine();
        }
        DB::beginTransaction();
        try {
            $plan = $this->plan($order, $this->linesOf($order), $lineId, $variantId, $quantity);
            $issues = $this->quotaIssues($order, $plan['draft']);
        } finally {
            DB::rollBack();
        }
        $draft = $plan['draft'];
        $available = $this->availability->forVariants([$variantId])[$variantId] ?? 0;

        return [
            'line' => [
                'variant_id' => $variantId, 'unit_amount' => $draft->unitAmount, 'compare_at_amount' => $draft->compareAtAmount, 'total_amount' => $draft->totalAmount,
                'available' => $available >= AvailabilityReader::UNLIMITED ? null : $available,
            ],
            'removed' => $plan['removed']['total'], 'clawback' => $plan['clawback']['total'], 'issues' => $issues, 'total' => $plan['total'],
        ];
    }

    /**
     * @param  int  $expectedTotal  tổng mới nhân viên đã thấy và báo khách; giá đổi giữa chừng → từ chối
     */
    public function replace(int $orderId, int $lineId, int $variantId, int $quantity, string $reason, int $expectedLockVersion, int $expectedTotal, bool $customerAgreed): void
    {
        DB::transaction(function () use ($orderId, $lineId, $variantId, $quantity, $reason, $expectedLockVersion, $expectedTotal, $customerAgreed): void {
            $order = $this->changes->lock($orderId, $expectedLockVersion);
            if (! self::allowed($order)) {
                throw OrderActionRejected::cannotReplaceLine();
            }
            $lines = $this->linesOf($order, lock: true);
            ['line' => $line, 'removed' => $removed, 'draft' => $draft, 'marker' => $marker, 'clawback' => $clawback, 'clawback_tax' => $clawbackTax, 'total' => $total]
                = $this->plan($order, $lines, $lineId, $variantId, $quantity);
            $issues = $this->quotaIssues($order, $draft);
            if ($issues !== []) {
                throw OrderActionRejected::addedLinesOverQuota($issues);
            }
            if ($total !== $expectedTotal) {
                throw OrderActionRejected::invalidReplacement('price_changed');
            }
            $fromTotal = $order->total_amount;
            $this->changes->requireAgreement($fromTotal, $total, $customerAgreed);

            $changeId = (string) Str::ulid();
            try {
                $this->inventory->swapQuantities((string) $order->reservation_key,
                    [new ReservationLine($line->variant_id, $quantity, OrderLineComponent::quantities($line->componentData()))],
                    [new ReservationLine($variantId, $quantity, OrderLineComponent::quantities($draft->components))],
                    "order_line_replaced:{$changeId}");
            } catch (StockUnavailable $exception) {
                throw OrderActionRejected::addedLineOutOfStock($draft->sku, $exception->available);
            }
            $this->quotas->consume($order->id, self::customerId($order), [self::quotaLine($draft)]);

            $lines->each(fn (OrderLine $changed): bool => $changed->save());
            [$added] = $this->lines->record($order, [$draft], [$marker => $changeId]);
            $order->update([
                'subtotal_amount' => $order->subtotal_amount - $removed['subtotal'] + $draft->subtotalAmount,
                'discount_amount' => $order->discount_amount - $removed['discount'] - $clawback['total'],
                'tax_amount' => $order->tax_amount - $removed['tax'] + $clawbackTax + $draft->taxAmount,
                'total_amount' => $total, 'lock_version' => $order->lock_version + 1,
            ]);
            $this->clawback->record($order, $lines, $clawback, $clawbackTax, $changeId);

            $data = [
                'line_id' => $line->id, 'new_line_id' => $added->id, 'quantity' => $quantity,
                'from' => ['variant_id' => $line->variant_id, 'sku' => $line->sku, 'label' => $line->product_name],
                'to' => ['variant_id' => $variantId, 'sku' => $draft->sku, 'label' => $draft->productName],
                'removed' => $removed, 'added' => $draft->totalAmount, 'promotion_clawback' => $clawback['total'],
            ];
            $this->changes->record($order, $changeId, OrderAmountChanged::LINE_REPLACED, 'line_replaced', $fromTotal, $reason,
                ['type' => 'line_replaced', 'label' => __('ordering::texts.order_commands.line_replaced'), 'amount' => $draft->totalAmount - $removed['total'], 'meta' => $data], $data);
        }, attempts: 3);
    }

    /**
     * Tính đơn sau khi đổi ngay trên `$lines` (chưa lưu dòng nào). Suất giá của phần đổi được nhả trước khi tính giá mẫu mới, nên
     * phải gọi trong transaction.
     *
     * @param  Collection<int, OrderLine>  $lines  mọi dòng của đơn, theo id
     * @return Plan
     */
    private function plan(Order $order, Collection $lines, int $lineId, int $variantId, int $quantity): array
    {
        $line = $lines->get($lineId);
        if ($line === null || $quantity < 1 || $quantity > $line->quantity) {
            throw OrderActionRejected::invalidReplacement('quantity');
        }
        // Khắc tên, gói quà theo món: phí tính cho đúng mẫu đó, không chuyển sang mẫu khác được.
        if (OrderFee::query()->where('order_line_id', $line->id)->exists()) {
            throw OrderActionRejected::invalidReplacement('line_fees');
        }
        $this->quotas->release($order->id, [$line->quotaLine($quantity)]);
        $data = $this->orders->find($order->id) ?? throw OrderActionRejected::notFound();
        $draft = $this->pricing->current($data, [$variantId => $quantity])[$variantId] ?? throw OrderActionRejected::invalidReplacement('unavailable');
        if ($variantId === $line->variant_id || $draft->productId === $line->product_id) {
            throw OrderActionRejected::invalidReplacement('same_product');
        }

        // Hàng khách thêm sau khi đặt không tính vào khuyến mãi; đổi nó sang mẫu khác cũng vậy.
        $marker = isset($line->meta[LinePromotions::ADDED]) ? LinePromotions::ADDED : LinePromotions::REPLACED;
        $removed = $line->takeOut($quantity);
        $clawback = $this->clawback->calculate($order, $lines->values()->push($this->unsaved($draft, $marker)), $removed['total']);
        $clawbackTax = $this->clawback->apply($order, $lines, $clawback);
        $total = $order->total_amount - $removed['total'] + $clawback['total'] + $draft->totalAmount;
        if ($total <= 0 && $order->payment_status === 'cod_pending') {
            throw OrderActionRejected::invalidReplacement('zero_total'); // khoản COD không ghi được số 0
        }

        return ['line' => $line, 'removed' => $removed, 'draft' => $draft, 'marker' => $marker, 'clawback' => $clawback, 'clawback_tax' => $clawbackTax, 'total' => $total];
    }

    /** Dòng của mẫu mới để xét điều kiện khuyến mãi, không bao giờ được lưu. */
    private function unsaved(OrderLineDraft $draft, string $marker): OrderLine
    {
        return (new OrderLine)->forceFill([
            'id' => 0, 'variant_id' => $draft->variantId, 'product_id' => $draft->productId, 'brand_id' => $draft->brandId, 'quantity' => $draft->quantity, 'cancelled_quantity' => 0,
            'unit_amount' => $draft->unitAmount, 'compare_at_amount' => $draft->compareAtAmount, 'price_list_code' => $draft->priceListCode,
            'subtotal_amount' => $draft->subtotalAmount, 'discount_amount' => 0, 'total_amount' => $draft->totalAmount, 'meta' => [$marker => ''],
        ]);
    }

    /**
     * @return Collection<int, OrderLine>
     */
    private function linesOf(Order $order, bool $lock = false): Collection
    {
        return OrderLine::query()->with('components')->where('order_id', $order->id)->when($lock, fn (Builder $query): Builder => $query->lockForUpdate())->orderBy('id')->get()->toBase()->keyBy('id');
    }

    /**
     * @return list<string>
     */
    private function quotaIssues(Order $order, OrderLineDraft $draft): array
    {
        return array_column($this->quotas->check([self::quotaLine($draft)], self::customerId($order)), 'message');
    }

    private static function quotaLine(OrderLineDraft $draft): QuotaLine
    {
        return new QuotaLine($draft->variantId, (int) $draft->productId, $draft->quantity, $draft->priceListCode);
    }

    private static function customerId(Order $order): ?int
    {
        return $order->customer_id === null ? null : (int) $order->customer_id;
    }
}
