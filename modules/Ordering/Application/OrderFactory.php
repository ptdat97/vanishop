<?php

declare(strict_types=1);

namespace Modules\Ordering\Application;

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Catalog\Contracts\CustomsDirectory;
use Modules\Extension\Facades\Hook;
use Modules\Ordering\Contracts\Data\OrderDraft;
use Modules\Ordering\Contracts\Data\OrderFeeDraft;
use Modules\Ordering\Contracts\Data\OrderLineDraft;
use Modules\Ordering\Contracts\Data\OrderSettings;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Contracts\Data\PlacedOrder;
use Modules\Ordering\Contracts\OrderWriter;
use Modules\Ordering\Domain\OrderNumber;
use Modules\Ordering\Events\OrderPlaced;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Ordering\Persistence\Models\OrderLine;
use Modules\Shared\Application\NumberSequences;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\ExchangeRates;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\StoreClock;
use Modules\Shared\Support\StoreCurrency;
use Modules\Shared\Support\StoreLocale;

final class OrderFactory implements OrderWriter
{
    public function __construct(
        private readonly NumberSequences $sequences,
        private readonly CurrentContext $context,
        private readonly Settings $settings,
        private readonly ExchangeRates $rates,
        private readonly CustomsDirectory $customs,
    ) {}

    public function create(OrderDraft $draft): PlacedOrder
    {
        $this->assertBalanced($draft);
        $variantIds = array_values(array_unique(array_merge(...array_map(fn (OrderLineDraft $line): array => [$line->variantId, ...array_column($line->components, 'variantId')], $draft->lines))));
        $unitCosts = (array) Hook::filter('vani.pricing.unit_costs', [], $variantIds);
        // Đơn quốc tế: chụp dữ liệu hải quan lúc đặt cho hoá đơn thương mại (ADR-061 §8).
        $customs = $draft->currencyCode === StoreCurrency::code() ? [] : $this->customs->forVariants(array_map(fn (OrderLineDraft $line): int => $line->variantId, $draft->lines));
        $now = StoreClock::now();
        $period = OrderNumber::period($now);
        $number = OrderNumber::format((string) $this->settings->get('core', OrderSettings::NUMBER_PREFIX), $period, $this->sequences->next('order', $period));

        $accessToken = Str::random(40);
        $order = Order::query()->create([
            'customer_phone' => $draft->customer['phone'], 'access_token_hash' => hash('sha256', $accessToken),
            'public_id' => $draft->publicId, 'number' => $number, 'source' => $draft->source, 'locale' => $this->locale(),
            'customer_id' => $draft->customerId, 'currency_code' => $draft->currencyCode,
            'fx_rate_micros' => $draft->currencyCode === StoreCurrency::code() ? null : $this->rates->current($draft->currencyCode)?->rateMicros,
            'order_status' => OrderStatus::Pending, 'payment_status' => $draft->paymentStatus, 'fulfillment_status' => 'unfulfilled', 'return_status' => 'none',
            'payment_method' => $draft->paymentMethod,
            'subtotal_amount' => $draft->subtotalAmount, 'discount_amount' => $draft->discountAmount, 'shipping_amount' => $draft->shippingAmount,
            'fee_amount' => $this->feeTotal($draft), 'tax_amount' => $draft->taxAmount, 'total_amount' => $draft->totalAmount,
            'meta' => $draft->meta === [] ? null : $draft->meta, 'customer_snapshot' => $draft->customer, 'shipping_address' => $draft->shippingAddress, 'shipping_method' => $draft->shippingMethod,
            'note' => $draft->note, 'reservation_key' => $draft->reservationKey, 'source_cart_id' => $draft->sourceCartId, 'parent_order_id' => $draft->parentOrderId, 'placed_at' => now(),
        ]);

        $lineIds = [];
        foreach ($draft->lines as $line) {
            $meta = array_filter(['options' => $line->options, 'promotions' => $line->promotions, 'pricing_trace' => $line->pricingTrace, 'promotions_requested' => $line->promotionsRequested]);
            $unitCost = self::unitCost($line, $unitCosts);
            if ($unitCost !== null) {
                $meta['unit_cost_at_sale'] = $unitCost;
            }
            if (isset($customs[$line->variantId])) {
                $meta['customs'] = $customs[$line->variantId]->toArray();
            }
            /** @var OrderLine $created */
            $created = $order->lines()->create([
                'variant_id' => $line->variantId, 'product_id' => $line->productId, 'sku' => $line->sku, 'product_name' => $line->productName, 'brand_id' => $line->brandId, 'brand_name' => $line->brandName,
                'variant_options' => $line->variantOptions === [] ? null : $line->variantOptions, 'image_url' => $line->imageUrl, 'quantity' => $line->quantity, 'unit_amount' => $line->unitAmount,
                'compare_at_amount' => $line->compareAtAmount, 'subtotal_amount' => $line->subtotalAmount, 'discount_amount' => $line->discountAmount,
                'total_amount' => $line->totalAmount, 'tax_rate_bp' => $line->taxRateBp, 'tax_amount' => $line->taxAmount,
                'meta' => $meta === [] ? null : $meta,
                'price_list_code' => $line->priceListCode,
            ]);
            if ($line->components !== []) {
                $created->replaceComponents($line->components);
            }
            $lineIds[] = $created->id;
        }
        foreach ($draft->fees as $fee) {
            $order->fees()->create([
                'order_line_id' => $fee->lineIndex === null ? null : $lineIds[$fee->lineIndex], 'source' => $fee->source, 'code' => $fee->code, 'label' => $fee->label,
                'amount' => $fee->amount, 'tax_rate_bp' => $fee->taxRateBp, 'tax_amount' => $fee->taxAmount, 'refundable' => $fee->refundable,
                'meta' => $fee->meta === [] ? null : $fee->meta,
            ]);
        }
        foreach ($draft->adjustments as $adjustment) {
            $order->adjustments()->create([
                'type' => $adjustment->type, 'source' => $adjustment->source, 'code' => $adjustment->code, 'label' => $adjustment->label,
                'amount' => $adjustment->amount, 'meta' => $adjustment->meta === [] ? null : $adjustment->meta,
            ]);
        }

        $actor = $this->context->has() ? $this->context->actor() : null;
        DB::table('order_events')->insert([
            'order_id' => $order->id, 'type' => 'placed', 'from_status' => null, 'to_status' => OrderStatus::Pending->value,
            'actor_type' => $actor?->type->value, 'actor_id' => $actor?->id, 'source' => self::eventSource($draft->source), 'correlation_id' => Context::get('correlation_id'),
            'data' => json_encode(['payment_method' => $draft->paymentMethod, 'total' => $draft->totalAmount]), 'created_at' => now(),
        ]);

        event(new OrderPlaced($order->id, $order->public_id, $number, $draft->customerId, $draft->totalAmount, $draft->currencyCode, $order->locale));

        return new PlacedOrder($order->id, $order->public_id, $number, OrderStatus::Pending->value, $draft->paymentStatus, $draft->totalAmount, $draft->currencyCode, $accessToken);
    }

    /**
     * Giá vốn một đơn vị lúc đặt. Set (ADR-059) chưa nhập giá vốn riêng → tổng giá vốn các món; thiếu giá vốn của một món thì
     * coi như chưa biết (báo cáo xếp vào doanh thu thiếu giá vốn, không báo lãi khống).
     *
     * @param  array<int, mixed>  $unitCosts
     */
    private static function unitCost(OrderLineDraft $line, array $unitCosts): ?int
    {
        $known = fn (int $variantId): ?int => is_int($unitCosts[$variantId] ?? null) && $unitCosts[$variantId] >= 0 ? $unitCosts[$variantId] : null;
        $own = $known($line->variantId);
        if ($own !== null || $line->components === []) {
            return $own;
        }
        $total = 0;
        foreach ($line->components as $component) {
            $cost = $known($component->variantId);
            if ($cost === null) {
                return null;
            }
            $total += $cost * $component->quantity;
        }

        return $total;
    }

    /**
     * Ai đặt đơn, theo nguồn đơn (order §3: nguồn của `order_events`): nhân viên tạo hộ (Admin, tại quầy), hệ thống (đơn
     * thay thế khi đổi hàng), còn lại là khách.
     */
    private static function eventSource(string $orderSource): string
    {
        return match ($orderSource) {
            'admin', 'pos' => 'staff',
            'exchange' => 'system',
            default => 'customer',
        };
    }

    /**
     * Ngôn ngữ của request đặt hàng (trang web theo URL, Storefront API theo header); không hợp lệ → mặc định.
     */
    private function locale(): string
    {
        $locale = (string) $this->context->locale();

        return StoreLocale::isSupported($locale) ? $locale : StoreLocale::default();
    }

    /**
     * Invariant snapshot: tổng dòng khớp tổng đơn (không để Checkout lưu số lệch).
     */
    private function feeTotal(OrderDraft $draft): int
    {
        return array_sum(array_map(fn (OrderFeeDraft $fee): int => $fee->amount, $draft->fees));
    }

    private function assertBalanced(OrderDraft $draft): void
    {
        $lines = array_sum(array_map(fn (OrderLineDraft $line): int => $line->totalAmount, $draft->lines));
        $subtotal = array_sum(array_map(fn (OrderLineDraft $line): int => $line->subtotalAmount, $draft->lines));
        $discount = array_sum(array_map(fn (OrderLineDraft $line): int => $line->discountAmount, $draft->lines));
        // Từng dòng: tạm tính = đơn giá × số lượng, 0 ≤ giảm giá ≤ tạm tính, thành tiền = tạm tính − giảm giá (huỷ một phần,
        // trả hàng, thu hồi khuyến mãi tính theo tỷ lệ trên các số này).
        $unbalancedLines = array_filter($draft->lines, fn (OrderLineDraft $line): bool => $line->quantity < 1 || $line->unitAmount < 0
            || $line->subtotalAmount !== $line->unitAmount * $line->quantity || $line->discountAmount < 0
            || $line->discountAmount > $line->subtotalAmount || $line->totalAmount !== $line->subtotalAmount - $line->discountAmount);

        if ($draft->lines === [] || $unbalancedLines !== [] || $subtotal !== $draft->subtotalAmount || $discount !== $draft->discountAmount
            || $lines + $draft->shippingAmount + $this->feeTotal($draft) !== $draft->totalAmount || $draft->totalAmount < 0
            || array_filter($draft->fees, fn (OrderFeeDraft $fee): bool => $fee->amount <= 0 || ($fee->lineIndex !== null && ! isset($draft->lines[$fee->lineIndex]))) !== []) {
            throw new InvalidArgumentException('Số liệu đơn không cân: tổng dòng/giảm giá/phí không khớp tổng đơn.');
        }
    }

    public function reassignCustomer(int $fromCustomerId, int $toCustomerId): int
    {
        return DB::transaction(function () use ($fromCustomerId, $toCustomerId): int {
            $orders = Order::query()->withoutGlobalScopes()->where('customer_id', $fromCustomerId)->lockForUpdate()->get(['id']);
            foreach ($orders as $order) {
                Order::query()->withoutGlobalScopes()->whereKey($order->id)->update(['customer_id' => $toCustomerId, 'updated_at' => now()]);
                $actor = $this->context->has() ? $this->context->actor() : null;
                DB::table('order_events')->insert([
                    'order_id' => $order->id, 'type' => 'customer_reassigned', 'from_status' => null, 'to_status' => null, 'reason' => 'customer_merge',
                    'actor_type' => $actor?->type->value, 'actor_id' => $actor?->id, 'source' => 'staff', 'correlation_id' => Context::get('correlation_id'),
                    'data' => json_encode(['from' => $fromCustomerId, 'to' => $toCustomerId]), 'created_at' => now(),
                ]);
            }

            return $orders->count();
        }, attempts: 3);
    }
}
