<?php

declare(strict_types=1);

namespace Modules\Ordering\Application;

use Modules\Catalog\Contracts\CustomsDirectory;
use Modules\Extension\Facades\Hook;
use Modules\Ordering\Contracts\Data\OrderLineDraft;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Ordering\Persistence\Models\OrderLine;
use Modules\Shared\Support\StoreCurrency;

/**
 * Ghi dòng hàng vào đơn kèm mọi thứ chụp lúc ghi: giá vốn, dữ liệu hải quan, món của set. Dùng chung cho đặt đơn và thêm hàng.
 */
final class OrderLineRecorder
{
    public function __construct(private readonly CustomsDirectory $customs) {}

    /**
     * @param  list<OrderLineDraft>  $lines
     * @param  array<string, mixed>  $meta  thêm vào `meta` của mọi dòng
     * @return list<OrderLine> theo thứ tự `$lines`
     */
    public function record(Order $order, array $lines, array $meta = []): array
    {
        $variantIds = array_values(array_unique(array_merge(...array_map(fn (OrderLineDraft $line): array => [$line->variantId, ...array_column($line->components, 'variantId')], $lines))));
        $unitCosts = (array) Hook::filter('vani.pricing.unit_costs', [], $variantIds);
        // Đơn quốc tế: chụp dữ liệu hải quan lúc đặt cho hoá đơn thương mại (ADR-061 §8).
        $customs = $order->currency_code === StoreCurrency::code() ? [] : $this->customs->forVariants(array_map(fn (OrderLineDraft $line): int => $line->variantId, $lines));

        $created = [];
        foreach ($lines as $line) {
            $lineMeta = [...array_filter(['options' => $line->options, 'promotions' => $line->promotions, 'pricing_trace' => $line->pricingTrace, 'promotions_requested' => $line->promotionsRequested]), ...$meta];
            $unitCost = self::unitCost($line, $unitCosts);
            if ($unitCost !== null) {
                $lineMeta['unit_cost_at_sale'] = $unitCost;
            }
            if (isset($customs[$line->variantId])) {
                $lineMeta['customs'] = $customs[$line->variantId]->toArray();
            }
            /** @var OrderLine $record */
            $record = $order->lines()->create([
                'variant_id' => $line->variantId, 'product_id' => $line->productId, 'sku' => $line->sku, 'product_name' => $line->productName, 'brand_id' => $line->brandId, 'brand_name' => $line->brandName,
                'variant_options' => $line->variantOptions === [] ? null : $line->variantOptions, 'image_url' => $line->imageUrl, 'quantity' => $line->quantity, 'unit_amount' => $line->unitAmount,
                'compare_at_amount' => $line->compareAtAmount, 'subtotal_amount' => $line->subtotalAmount, 'discount_amount' => $line->discountAmount,
                'total_amount' => $line->totalAmount, 'tax_rate_bp' => $line->taxRateBp, 'tax_amount' => $line->taxAmount,
                'meta' => $lineMeta === [] ? null : $lineMeta,
                'price_list_code' => $line->priceListCode,
            ]);
            if ($line->components !== []) {
                $record->replaceComponents($line->components);
            }
            $created[] = $record;
        }

        return $created;
    }

    /**
     * Giá vốn một đơn vị lúc ghi. Set (ADR-059) chưa nhập giá vốn riêng → tổng giá vốn các món; thiếu giá vốn của một món thì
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
}
