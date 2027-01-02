<?php

declare(strict_types=1);

namespace Modules\Ordering\Application;

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Contracts\Data\VariantOptionsText;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Extension\Facades\Hook;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Inventory\Contracts\Data\ReservationLine;
use Modules\Inventory\Contracts\InventoryReservation;
use Modules\Inventory\Contracts\StockUnavailable;
use Modules\Ordering\Contracts\Data\LineCancellationCause;
use Modules\Ordering\Contracts\Data\OrderLineComponent;
use Modules\Ordering\Contracts\Data\OrderSettings;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Contracts\LineComponents;
use Modules\Ordering\Contracts\OrderActionRejected;
use Modules\Ordering\Contracts\OrderActions;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Contracts\OrderTransitionRejected;
use Modules\Ordering\Contracts\OrderTransitions;
use Modules\Ordering\Contracts\UndeliveredLines;
use Modules\Ordering\Domain\LinePromotions;
use Modules\Ordering\Domain\OrderPolicy;
use Modules\Ordering\Events\OrderAmountChanged;
use Modules\Ordering\Events\OrderCancellationRecorded;
use Modules\Ordering\Events\OrderLinesCancelled;
use Modules\Ordering\Events\OrderLineVariantChanged;
use Modules\Ordering\Events\OrderRecipientChangeRecorded;
use Modules\Ordering\Events\UndeliveredLinesSettled;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Ordering\Persistence\Models\OrderFee;
use Modules\Ordering\Persistence\Models\OrderLine;
use Modules\Pricing\Contracts\Data\QuotaLine;
use Modules\Pricing\Contracts\PriceQuotas;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Contracts\ShippingAddresses;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\ContactMask;
use Modules\Shared\Support\Countries;
use Modules\Shared\Support\Phones;
use Modules\Shared\Support\StoreCurrency;

/**
 * Thao tác trên đơn ngoài luồng đặt hàng: xác nhận, huỷ, đổi địa chỉ, đổi size/màu, sửa phí giao, ghi chú. Mọi thao tác ghi order_events.
 */
final class OrderCommands implements OrderActions, UndeliveredLines
{
    public function __construct(
        private readonly OrderTransitions $transitions,
        private readonly CurrentContext $context,
        private readonly AuditLogger $audit,
        private readonly ShippingAddresses $addresses,
        private readonly InventoryReservation $inventory,
        private readonly PromotionClawback $clawback,
        private readonly Settings $settings,
        private readonly OrderReader $orders,
        private readonly CancellationReasons $cancellationReasons,
        private readonly CatalogReader $catalog,
        private readonly VariantDirectory $variants,
        private readonly LineComponents $components,
        private readonly PriceQuotas $quotas,
        private readonly AmountChangeRecorder $amounts,
    ) {}

    /**
     * Xác nhận đơn — nhân viên (trang đơn, hàng loạt) và tự động hoá của plugin (`OrderActions`, nguồn `system:<plugin>`)
     * đi chung lệnh này. Đơn trả trước chưa nhận được tiền bị từ chối: ghi nhận đã nhận tiền thì đơn tự xác nhận. Hook chặn
     * `vani.order.before_confirm` (EP v3 X2) trả lý do → từ chối, đơn giữ nguyên.
     *
     * @throws OrderActionRejected chưa nhận tiền trả trước, hoặc plugin chặn
     * @throws OrderTransitionRejected đơn không còn ở trạng thái xác nhận được
     */
    public function confirm(int $orderId, string $reason, string $source = 'staff', ?string $reasonCode = null): void
    {
        $order = $this->orders->find($orderId);
        if ($order !== null) {
            if ($order->status === OrderStatus::Pending && OrderPolicy::awaitsPrepayment($order->paymentStatus, $order->totalAmount)) {
                throw OrderActionRejected::statusChangeBlocked(__('ordering::messages.confirm_unpaid'));
            }
            $blocked = array_values(array_filter(Hook::collect('vani.order.before_confirm', $order), fn (mixed $message): bool => is_string($message) && $message !== ''));
            if ($blocked !== []) {
                throw OrderActionRejected::confirmBlocked($blocked);
            }
        }
        $this->transitions->transition($orderId, OrderStatus::Confirmed, $reason, $source, $reasonCode);
        $this->audit->record('order.confirmed', 'order', $orderId, ['reason' => $reason, 'source' => $source]);
    }

    /**
     * Nhân viên hoàn tất đơn (0.3.98) — xem OrderPolicy::staffCanComplete.
     */
    public function complete(int $orderId, string $reason, ?string $reasonCode = null): void
    {
        DB::transaction(function () use ($orderId, $reason, $reasonCode): void {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            if (! OrderPolicy::staffCanComplete($order->order_status, (string) $order->fulfillment_status, (string) $order->return_status)) {
                throw OrderActionRejected::cannotComplete();
            }
            $this->transitions->transition($order->id, OrderStatus::Completed, 'staff_completed: '.$reason, 'staff', $reasonCode);
        }, attempts: 3);
        $this->audit->record('order.completed', 'order', $orderId, ['reason' => $reason]);
    }

    public function cancel(int $orderId, string $reason, string $source, ?string $reasonCode = null): void
    {
        if ($reasonCode !== null) {
            $label = $this->cancellationReasons->options()[$reasonCode] ?? null;
            if ($label === null) {
                throw ValidationException::withMessages(['reason_code' => __('ordering::messages.invalid_cancellation_reason')]);
            }
            $reason = trim($reason) === '' ? $label : $reason;
        }
        DB::transaction(function () use ($orderId, $reason, $source, $reasonCode): void {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            $allowed = $source === 'customer'
                ? OrderPolicy::customerCanCancel($order->order_status, (string) $order->fulfillment_status)
                : OrderPolicy::staffCanCancel($order->order_status, (string) $order->fulfillment_status);
            if (! $allowed) {
                throw OrderActionRejected::cannotCancel();
            }

            $this->transitions->transition($order->id, OrderStatus::Cancelled, $reason, $source, $reasonCode);
            if ($source !== 'customer') {
                $this->audit->record('order.cancelled', 'order', $orderId, ['reason' => $reason, 'source' => $source, 'reason_code' => $reasonCode]);
            }
        }, attempts: 3);
    }

    /**
     * Có danh mục địa giới: mã vùng, thành phố phải hợp lệ, tên lấy theo danh mục (cùng quy tắc checkout). Vận đơn đã đặt ở hãng:
     * Fulfillment từ chối (L148).
     *
     * @param  array{region_code?: string|null, region?: string|null, city_code?: string|null, city?: string|null, postal_code?: string|null, street_line: string}  $address
     */
    public function changeShippingAddress(int $orderId, array $address, string $reason, int $expectedLockVersion): void
    {
        $address = array_map(fn (?string $value): string => trim((string) $value), $address);
        // Đổi địa chỉ không đổi nước giao: phí, tiền tệ và thuế của đơn đã tính theo nước đó.
        $address['country_code'] = (string) (Order::query()->findOrFail($orderId)->shipping_address['country_code'] ?? '');
        $address = $this->addresses->normalize($address) ?? throw OrderActionRejected::invalidAddress();
        if ($this->addresses->missing($address) !== []) {
            throw OrderActionRejected::invalidAddress();
        }

        DB::transaction(function () use ($orderId, $address, $reason, $expectedLockVersion): void {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            if ($order->lock_version !== $expectedLockVersion) {
                throw OrderActionRejected::stale();
            }
            if (! OrderPolicy::canChangeAddress($order->order_status, (string) $order->fulfillment_status)) {
                throw OrderActionRejected::cannotChangeAddress();
            }

            $old = $order->shipping_address;
            $order->update(['shipping_address' => $address, 'lock_version' => $order->lock_version + 1]);
            $this->event($order->id, 'address_changed', $reason, ['from' => $old, 'to' => $address]);
            $this->audit->record('order.address_changed', 'order', $order->id, ['reason' => $reason]);
            event(new OrderRecipientChangeRecorded($order->id));
        }, attempts: 3);
    }

    /**
     * Sửa số điện thoại liên hệ của đơn trước khi hàng rời kho (L144). Chỉ đơn này đổi: hồ sơ khách và `customer_id` giữ
     * nguyên, kể cả khi số mới là của khách khác. Số đọc theo luật của nước giao. Vận đơn đã đặt ở hãng: Fulfillment từ chối.
     * Lịch sử và audit chỉ ghi số đã che, vì người không có `customers.pii` cũng đọc được.
     */
    public function changePhone(int $orderId, string $phone, string $reason, int $expectedLockVersion): void
    {
        DB::transaction(function () use ($orderId, $phone, $reason, $expectedLockVersion): void {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            if ($order->lock_version !== $expectedLockVersion) {
                throw OrderActionRejected::stale();
            }
            if (! OrderPolicy::canChangeAddress($order->order_status, (string) $order->fulfillment_status)) {
                throw OrderActionRejected::cannotChangePhone();
            }
            $new = Phones::parse($phone, $this->addresses->country($order->shipping_address))->e164
                ?? throw ValidationException::withMessages(['phone' => __('ordering::messages.phone_invalid')]);
            $old = (string) $order->customer_phone;
            if ($new === $old) {
                throw ValidationException::withMessages(['phone' => __('ordering::messages.phone_unchanged')]);
            }

            $order->update([
                'customer_phone' => $new, 'customer_snapshot' => [...$order->customer_snapshot, 'phone' => $new],
                'lock_version' => $order->lock_version + 1,
            ]);
            $masked = ['from' => ContactMask::phone($old), 'to' => ContactMask::phone($new)];
            $this->event($order->id, 'phone_changed', $reason, $masked);
            $this->audit->record('order.phone_changed', 'order', $order->id, ['reason' => $reason, ...$masked]);
            event(new OrderRecipientChangeRecorded($order->id));
        }, attempts: 3);
    }

    /**
     * Huỷ một phần (nhân viên): giảm số lượng + tiền của dòng theo tỷ lệ (giảm giá, thuế phân bổ), giảm tổng đơn, nhả hàng
     * giữ của phần huỷ, giảm thu hộ hoặc lập khoản hoàn và cập nhật vận đơn thủ công. OrderLinesCancelled báo sau commit.
     * Phí giao và phí cả đơn giữ nguyên; phí gắn dòng (khắc tên…) giảm theo cùng tỷ lệ (0.5.185).
     *
     * Khách yêu cầu bớt hàng (`$cause = Customer`): phần khuyến mãi mà hàng còn lại không còn đủ điều kiện được thu hồi
     * (adjustment `promotion_clawback`), tối đa bằng số tiền phần huỷ — tiền hoàn/giảm thu hộ là phần chênh ròng.
     *
     * @param  array<int, int>  $quantities  order_line_id => số lượng huỷ
     */
    public function cancelLines(int $orderId, array $quantities, string $reason, int $expectedLockVersion, LineCancellationCause $cause = LineCancellationCause::Shop): void
    {
        $quantities = array_filter($quantities, fn (int $quantity): bool => $quantity > 0);
        if ($quantities === []) {
            throw OrderActionRejected::invalidCancelQuantities();
        }

        DB::transaction(function () use ($orderId, $quantities, $reason, $expectedLockVersion, $cause): void {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            if ($order->lock_version !== $expectedLockVersion) {
                throw OrderActionRejected::stale();
            }
            if (! OrderPolicy::staffCanCancelLines($order->order_status, (string) $order->fulfillment_status, (string) $order->payment_status)) {
                throw OrderActionRejected::cannotCancelLines();
            }

            $this->takeOut($order, $quantities, $reason, $cause);
        }, attempts: 3);
    }

    public function cancelUndelivered(int $orderId, array $quantities, int $collected, string $reason): void
    {
        DB::transaction(function () use ($orderId, $quantities, $collected, $reason): void {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            if (! OrderPolicy::canCancelUndelivered($order->order_status, (string) $order->fulfillment_status, (string) $order->payment_status)) {
                throw OrderActionRejected::cannotCancelUndelivered();
            }
            $fromTotal = $order->total_amount;
            $this->takeOut($order, $quantities, $reason, LineCancellationCause::Shop);

            // Phí giao nằm trong tiền thu hộ của kiện hoàn về: không còn kiện nào thu, giữ lại thì khoản COD không bao giờ đủ.
            $uncollected = $order->total_amount - $collected;
            if ($order->payment_status === 'cod_pending' && $collected > 0 && $uncollected > 0 && $uncollected <= $order->shipping_amount) {
                $this->applyShippingFee($order, $order->shipping_amount - $uncollected, $reason);
            }
            event(new UndeliveredLinesSettled($order->id, $order->public_id, (string) Str::ulid(), $fromTotal, $order->total_amount, $reason));
        }, attempts: 3);
    }

    /**
     * Phần chung của huỷ một phần; gọi trong transaction đã khoá đơn.
     *
     * @param  array<int, int>  $quantities  order_line_id => số lượng huỷ (> 0)
     */
    private function takeOut(Order $order, array $quantities, string $reason, LineCancellationCause $cause): void
    {
        $lines = OrderLine::query()->with('components')->where('order_id', $order->id)->lockForUpdate()->get()->keyBy('id');
        $lineFees = OrderFee::query()->where('order_id', $order->id)->whereNotNull('order_line_id')->lockForUpdate()->get()->groupBy('order_line_id');
        $remainingUnits = $lines->sum('quantity');
        foreach ($quantities as $lineId => $quantity) {
            $line = $lines->get($lineId);
            if ($line === null || $quantity > $line->quantity) {
                throw OrderActionRejected::invalidCancelQuantities();
            }
            $remainingUnits -= $quantity;
        }
        if ($remainingUnits <= 0) {
            throw OrderActionRejected::invalidCancelQuantities();
        }

        $cancelled = [];
        $breakdown = [];
        $totals = ['subtotal' => 0, 'discount' => 0, 'tax' => 0, 'total' => 0];
        $fees = ['amount' => 0, 'tax' => 0];
        $release = [];
        foreach ($quantities as $lineId => $quantity) {
            $line = $lines->get($lineId);
            $share = fn (int $amount): int => intdiv($amount * $quantity, $line->quantity);
            $feePart = ['amount' => 0, 'tax' => 0];
            foreach ($lineFees->get($line->id, collect()) as $fee) {
                /** @var OrderFee $fee */
                $amount = $share($fee->amount);
                $tax = $share($fee->tax_amount);
                $fee->update(['amount' => $fee->amount - $amount, 'cancelled_amount' => $fee->cancelled_amount + $amount, 'tax_amount' => $fee->tax_amount - $tax]);
                $feePart = ['amount' => $feePart['amount'] + $amount, 'tax' => $feePart['tax'] + $tax];
            }
            $fees = ['amount' => $fees['amount'] + $feePart['amount'], 'tax' => $fees['tax'] + $feePart['tax']];
            $part = $line->takeOut($quantity);
            $line->save();
            foreach ($totals as $key => $value) {
                $totals[$key] = $value + $part[$key];
            }
            $release[] = new ReservationLine($line->variant_id, $quantity, OrderLineComponent::quantities($line->componentData()));
            $cancelled[] = ['order_line_id' => $line->id, 'variant_id' => $line->variant_id, 'quantity' => $quantity, 'amount' => $part['total'] + $feePart['amount']];
            // Đủ để lập chứng từ điều chỉnh (hoá đơn/VAT): tạm tính, giảm giá, thuế của phần huỷ theo dòng.
            $breakdown[] = ['order_line_id' => $line->id, 'quantity' => $quantity, 'subtotal' => $part['subtotal'], 'discount' => $part['discount'], 'tax' => $part['tax'], 'total' => $part['total'], 'unit_amount' => $line->unit_amount, 'tax_rate_bp' => $line->tax_rate_bp, 'fee' => $feePart['amount'], 'fee_tax' => $feePart['tax']];
        }

        $clawback = $cause === LineCancellationCause::Customer
            ? $this->clawback->calculate($order, $lines, $totals['total'])
            : ['total' => 0, 'lines' => [], 'promotions' => [], 'detail' => []];
        $clawbackTax = $this->clawback->apply($order, $lines, $clawback);
        $lines->each(fn (OrderLine $line): bool => $line->save());
        $net = $totals['total'] + $fees['amount'] - $clawback['total'];

        $order->update([
            'subtotal_amount' => $order->subtotal_amount - $totals['subtotal'], 'discount_amount' => $order->discount_amount - $totals['discount'] - $clawback['total'],
            'tax_amount' => $order->tax_amount - $totals['tax'] - $fees['tax'] + $clawbackTax, 'total_amount' => $order->total_amount - $net,
            'fee_amount' => $order->fee_amount - $fees['amount'],
            'lock_version' => $order->lock_version + 1,
        ]);
        $cancellationId = (string) Str::ulid();
        DB::table('order_adjustments')->insert([
            'order_id' => $order->id, 'type' => 'cancellation', 'source' => 'core', 'code' => $cancellationId, 'label' => __('ordering::texts.order_commands.partial_cancellation').$reason,
            'amount' => -($totals['total'] + $fees['amount']), 'meta' => json_encode(['lines' => $breakdown, 'totals' => [...$totals, 'fee' => $fees['amount'], 'fee_tax' => $fees['tax']]], JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->clawback->record($order, $lines, $clawback, $clawbackTax, $cancellationId);
        $this->inventory->releaseQuantities((string) $order->reservation_key, $release, "order_lines_cancelled:{$cancellationId}");
        $this->quotas->release($order->id, array_map(fn (int $lineId, int $quantity): QuotaLine => $lines->get($lineId)->quotaLine($quantity), array_keys($quantities), $quantities));
        $this->event($order->id, 'lines_cancelled', $reason, [
            'cancellation_id' => $cancellationId, 'cause' => $cause->value, 'lines' => $breakdown,
            'totals' => [...$totals, 'fee' => $fees['amount'], 'fee_tax' => $fees['tax'], 'promotion_clawback' => $clawback['total'], 'net' => $net],
        ]);
        $this->audit->record('order.lines_cancelled', 'order', $order->id, ['reason' => $reason, 'cause' => $cause->value, 'lines' => $cancelled, 'amount' => $net, 'promotion_clawback' => $clawback['total']]);

        $cancellation = new OrderLinesCancelled($order->id, $order->public_id, $cancellationId, $cancelled, $net, $reason, 'staff', $cause->value, $clawback['total']);
        event(new OrderCancellationRecorded($cancellation));
        event($cancellation);
    }

    /**
     * Đổi size/màu cùng mẫu trước khi hàng rời kho (L41): `$quantity` đơn vị của dòng chuyển sang variant khác **cùng sản
     * phẩm**, đang bán và đủ hàng. Đơn giá, giảm giá, thuế, tổng đơn giữ nguyên (như đổi hàng cùng mẫu — không tính chênh);
     * snapshot SKU/tuỳ chọn/ảnh theo variant mới. Đổi một phần → tách dòng: tiền và khuyến mãi theo dòng chia theo tỷ lệ
     * (như huỷ một phần). Hàng giữ chuyển sang variant mới trong cùng transaction; sau commit: OrderLineVariantChanged
     * (dựng lại vận đơn).
     *
     * @return int id dòng mang variant mới
     */
    public function changeLineVariant(int $orderId, int $lineId, int $variantId, int $quantity, string $reason, int $expectedLockVersion): int
    {
        return DB::transaction(function () use ($orderId, $lineId, $variantId, $quantity, $reason, $expectedLockVersion): int {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            if ($order->lock_version !== $expectedLockVersion) {
                throw OrderActionRejected::stale();
            }
            if (! OrderPolicy::staffCanChangeVariant($order->order_status, (string) $order->fulfillment_status)) {
                throw OrderActionRejected::cannotChangeVariant();
            }

            $line = OrderLine::query()->where('order_id', $orderId)->whereKey($lineId)->lockForUpdate()->first();
            if ($line === null || $quantity < 1 || $quantity > $line->quantity) {
                throw OrderActionRejected::invalidVariantChange('quantity');
            }
            if ($line->variant_id === $variantId) {
                throw OrderActionRejected::invalidVariantChange('same_variant');
            }
            $target = $this->catalog->sellableVariants([$variantId], app()->getLocale(), now()->getTimestamp())[$variantId]
                ?? throw OrderActionRejected::invalidVariantChange('unavailable');
            $productId = $line->product_id ?? ($this->variants->find([(int) $line->variant_id])[(int) $line->variant_id] ?? null)?->productId;
            if ($productId === null || $target->productId !== $productId) {
                throw OrderActionRejected::invalidVariantChange('other_product');
            }
            $partial = $quantity < $line->quantity;
            if ($partial && OrderFee::query()->where('order_line_id', $line->id)->exists()) {
                throw OrderActionRejected::invalidVariantChange('line_fees');
            }

            $changeId = (string) Str::ulid();
            $components = $this->components->snapshot([$variantId])[$variantId] ?? [];
            try {
                $this->inventory->swapQuantities((string) $order->reservation_key,
                    [new ReservationLine((int) $line->variant_id, $quantity, OrderLineComponent::quantities($line->componentData()))],
                    [new ReservationLine($variantId, $quantity, OrderLineComponent::quantities($components))],
                    "order_line_variant_changed:{$changeId}");
            } catch (StockUnavailable) {
                throw OrderActionRejected::invalidVariantChange('out_of_stock');
            }

            $this->quotas->move($order->id, $line->quotaLine($quantity), $variantId);

            $from = ['variant_id' => (int) $line->variant_id, 'sku' => $line->sku, 'label' => VariantOptionsText::label((array) $line->variant_options)];
            $snapshot = [
                'variant_id' => $variantId, 'product_id' => $productId, 'sku' => $target->sku,
                'variant_options' => $target->options === [] ? null : $target->options, 'image_url' => $target->imageUrl ?? $line->image_url,
            ];
            // Cùng sản phẩm nên chỉ khối lượng trên chứng từ hải quan đổi theo SKU mới (ADR-061 §8).
            $customs = isset($line->meta['customs']) ? ['customs' => [...$line->meta['customs'], 'weight_gram' => $target->weightGram]] : [];
            if (! $partial) {
                $line->update([...$snapshot, ...($customs === [] ? [] : ['meta' => [...$line->meta, ...$customs]])]);
                $changed = $line;
            } else {
                // Phần chuyển sang dòng mới: q/Q đơn vị, làm tròn xuống (cùng quy tắc huỷ một phần); dòng gốc giữ phần còn lại.
                $share = $line->shareOf($quantity);
                $part = ['subtotal_amount' => $share['subtotal'], 'discount_amount' => $share['discount'], 'tax_amount' => $share['tax'], 'total_amount' => $share['total']];
                [$keptMeta, $movedMeta] = $this->splitLineMeta($line, $quantity);

                $changed = $line->replicate();
                $changed->fill([...$snapshot, ...$part, 'quantity' => $quantity, 'cancelled_quantity' => 0, 'meta' => $customs === [] ? $movedMeta : [...(array) $movedMeta, ...$customs]])->save();
                $line->update([
                    'quantity' => $line->quantity - $quantity, 'meta' => $keptMeta,
                    'subtotal_amount' => $line->subtotal_amount - $part['subtotal_amount'], 'discount_amount' => $line->discount_amount - $part['discount_amount'],
                    'tax_amount' => $line->tax_amount - $part['tax_amount'], 'total_amount' => $line->total_amount - $part['total_amount'],
                ]);
            }

            if ($components !== [] || $changed->components()->exists()) {
                $changed->replaceComponents($components);
            }

            $order->update(['lock_version' => $order->lock_version + 1]);
            $to = ['variant_id' => $variantId, 'sku' => $target->sku, 'label' => VariantOptionsText::label($target->options)];
            $this->event($order->id, 'line_variant_changed', $reason, [
                'change_id' => $changeId, 'line_id' => $line->id, 'new_line_id' => $changed->id, 'quantity' => $quantity, 'from' => $from, 'to' => $to,
            ]);
            $this->audit->record('order.line_variant_changed', 'order', $order->id, ['reason' => $reason, 'line_id' => $line->id, 'new_line_id' => $changed->id, 'quantity' => $quantity, 'from' => $from['sku'], 'to' => $to['sku']]);

            event(new OrderLineVariantChanged($order->id, $order->public_id, $line->id, $changed->id, $from['variant_id'], $variantId, $quantity, $reason, 'staff', $changeId));

            return $changed->id;
        }, attempts: 3);
    }

    /**
     * Sửa phí giao trước khi hàng rời kho (L117). Hàng, giá và khuyến mãi giữ nguyên; tổng đơn đổi đúng bằng chênh lệch phí.
     * Cùng transaction: Payment đổi số thu hộ, tạo phần thu thêm khi giao (đơn đã trả) hoặc lập khoản hoàn; Fulfillment dựng
     * lại vận đơn theo số phải thu mới. Tổng tăng → nhân viên phải xác nhận khách đã đồng ý.
     */
    public function changeShippingFee(int $orderId, int $amount, string $reason, int $expectedLockVersion, bool $customerAgreed = false): void
    {
        DB::transaction(function () use ($orderId, $amount, $reason, $expectedLockVersion, $customerAgreed): void {
            $order = $this->amounts->lock($orderId, $expectedLockVersion);
            if (! self::canChangeAmounts($order)) {
                throw OrderActionRejected::cannotChangeShippingFee();
            }
            $old = $order->shipping_amount;
            $fromTotal = $order->total_amount;
            $toTotal = $fromTotal - $old + $amount;
            match (true) {
                $amount < 0 => throw OrderActionRejected::invalidShippingFee('negative'),
                $amount === $old => throw OrderActionRejected::invalidShippingFee('unchanged'),
                // Khoản COD không ghi được số 0.
                $toTotal <= 0 && $order->payment_status === 'cod_pending' => throw OrderActionRejected::invalidShippingFee('zero_total'),
                default => null,
            };
            $this->amounts->requireAgreement($fromTotal, $toTotal, $customerAgreed);

            $this->applyShippingFee($order, $amount, $reason);
        }, attempts: 3);
    }

    /** Ghi phí giao mới, chênh lệch tổng và thuế đã gồm trong phí (thuế suất lúc đặt); gọi trong transaction đã khoá đơn. */
    private function applyShippingFee(Order $order, int $amount, string $reason): void
    {
        $old = $order->shipping_amount;
        $fromTotal = $order->total_amount;
        $tax = fn (int $fee): int => Money::of($fee, $order->currency_code)->includedTax($order->shipping_tax_rate_bp)->amount;
        $order->update([
            'tax_amount' => $order->tax_amount - $tax($old) + $tax($amount),
            'shipping_amount' => $amount, 'total_amount' => $fromTotal - $old + $amount, 'shipping_method' => [...$order->shipping_method, 'fee' => $amount],
            'lock_version' => $order->lock_version + 1,
        ]);
        $fees = ['from' => $old, 'to' => $amount];
        $this->amounts->record($order, (string) Str::ulid(), OrderAmountChanged::SHIPPING_FEE, 'shipping_fee_changed', $fromTotal, $reason,
            ['type' => 'shipping_fee', 'label' => __('ordering::texts.order_commands.shipping_fee_changed'), 'amount' => $amount - $old, 'meta' => $fees], $fees);
    }

    /** Đơn còn sửa được phần tiền (L117); đơn quốc tế thì chưa. */
    public static function canChangeAmounts(Order $order): bool
    {
        return OrderPolicy::staffCanChangeAmounts($order->order_status, (string) $order->fulfillment_status, (string) $order->payment_status,
            international: $order->currency_code !== StoreCurrency::code() || $order->shipping_address['country_code'] !== Countries::store());
    }

    /**
     * Tách `meta` của dòng khi `$quantity` đơn vị sang dòng mới: khuyến mãi theo dòng (`promotions`, `promotions_requested`)
     * tính theo mốc `promotions_basis_qty` — dòng gốc giữ mốc cũ (số lượng giảm thì phần của nó tự giảm theo tỷ lệ), dòng
     * mới mang phần của `$quantity` đơn vị với mốc `$quantity`.
     *
     * @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null} [meta dòng gốc, meta dòng mới]
     */
    private function splitLineMeta(OrderLine $line, int $quantity): array
    {
        $meta = $line->meta;
        if (! LinePromotions::known($meta)) {
            return [$meta, $meta];
        }
        $basis = (int) ($meta['promotions_basis_qty'] ?? ($line->quantity + $line->cancelled_quantity));
        $moved = ['promotions_basis_qty' => $quantity];
        foreach (['promotions', 'promotions_requested'] as $key) {
            if (isset($meta[$key]) && is_array($meta[$key])) {
                $moved[$key] = array_map(fn (mixed $amount): int => intdiv((int) $amount * $quantity, max(1, $basis)), $meta[$key]);
            }
        }

        return [[...$meta, 'promotions_basis_qty' => $basis], [...$meta, ...$moved]];
    }

    /**
     * Khách xác nhận đã nhận hàng (§3.11-1). `$waiveReturns`: khách xác nhận không đổi trả. Bật
     * `core`/`ordering.complete_on_customer_confirm` + đã giao hết + không có đổi trả + (khách bỏ quyền đổi trả hoặc đã
     * qua hạn đổi trả) → hoàn tất đơn ngay. Gọi lại khi đã xác nhận: không làm gì.
     */
    public function confirmReceived(int $orderId, bool $waiveReturns, string $source): void
    {
        DB::transaction(function () use ($orderId, $waiveReturns, $source): void {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            if (isset($order->meta['received_confirmed_at'])) {
                return;
            }
            if (! OrderReceipt::canConfirm($order)) {
                throw OrderActionRejected::cannotConfirmReceipt();
            }

            $order->update(['meta' => [...($order->meta ?? []), 'received_confirmed_at' => now()->toIso8601String(), 'returns_waived' => $waiveReturns], 'lock_version' => $order->lock_version + 1]);
            $actor = $this->context->has() ? $this->context->actor() : null;
            DB::table('order_events')->insert([
                'order_id' => $order->id, 'type' => 'received_confirmed', 'from_status' => null, 'to_status' => null, 'reason' => $waiveReturns ? 'returns_waived' : null,
                'actor_type' => $actor?->type->value, 'actor_id' => $actor?->id, 'source' => $source, 'correlation_id' => Context::get('correlation_id'),
                'data' => json_encode(['returns_waived' => $waiveReturns]), 'created_at' => now(),
            ]);

            $deliveredAt = OrderReceipt::changedAt($order->id, 'delivered');
            $windowPassed = $deliveredAt !== null && $deliveredAt->lt(now()->subDays((int) $this->settings->get('core', OrderSettings::RETURN_WINDOW_DAYS)));
            if ((bool) $this->settings->get('core', OrderReceipt::SETTING_COMPLETE, false) && $order->fulfillment_status === 'delivered'
                && $order->return_status === 'none' && ($waiveReturns || $windowPassed)) {
                $this->transitions->transition($order->id, OrderStatus::Completed, 'customer_confirmed_received', $source);
            }
        }, attempts: 3);
    }

    public function addNote(int $orderId, string $note, string $source = 'staff'): void
    {
        $this->event($orderId, 'note', null, ['note' => $note], $source);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function event(int $orderId, string $type, ?string $reason, array $data, string $source = 'staff'): void
    {
        $actor = $this->context->has() ? $this->context->actor() : null;
        DB::table('order_events')->insert([
            'order_id' => $orderId, 'type' => $type, 'from_status' => null, 'to_status' => null, 'reason' => $reason,
            'actor_type' => $actor?->type->value, 'actor_id' => $actor?->id, 'source' => $source, 'correlation_id' => Context::get('correlation_id'),
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'created_at' => now(),
        ]);
    }
}
