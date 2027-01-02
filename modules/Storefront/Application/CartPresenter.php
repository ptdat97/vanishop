<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Modules\Cart\Contracts\Data\CartLineView;
use Modules\Cart\Contracts\Data\CartView;
use Modules\Catalog\Contracts\Data\VariantOptionsText;
use Modules\Extension\Contracts\PluginDirectory;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\MoneyFormatter;

/**
 * Định dạng giỏ cho Storefront API / native storefront (tiền có "formatted" theo locale VN).
 */
final class CartPresenter
{
    public function __construct(
        private readonly MoneyFormatter $money,
        private readonly Enrichment $enrichment,
        private readonly SetLineItems $setItems,
        private readonly PluginDirectory $plugins,
    ) {}

    /**
     * @param  array<string, mixed>  $progress  `CheckoutPresenter::promotionProgress()` ở lệnh xem giỏ, để enricher `cart` đọc được
     * @return array<string, mixed>
     */
    public function present(CartView $cart, array $progress = []): array
    {
        $components = $this->setItems->forLines(array_column(array_map(fn (CartLineView $line): array => ['id' => $line->id, 'variant_id' => $line->variantId, 'quantity' => $line->quantity], $cart->lines), null, 'id'));

        return $this->enrichment->applyOne('cart', [
            'id' => $cart->id,
            'status' => $cart->status,
            'currency' => $cart->currencyCode,
            'item_count' => $cart->itemCount,
            'subtotal' => $this->money->toArray($cart->subtotal),
            // Phần sẽ đặt hàng (dòng đã chọn, 0.3.64); `subtotal`/`item_count` vẫn tính cả giỏ.
            'selected_subtotal' => $this->money->toArray($cart->selectedSubtotal()),
            'selected_count' => array_sum(array_map(fn (CartLineView $line): int => $line->quantity, $cart->selectedLines())),
            'checkout_ready' => $cart->isCheckoutReady(),
            // Mã giảm giá gắn với giỏ (ADR-044): đặt bằng PUT /carts/{id}/vouchers; quote/đặt hàng tính trên các mã này.
            'voucher_codes' => $cart->voucherCodes,
            // Dòng mua được (không hết hàng/ngừng bán, 0.3.95): nút "Thanh toán" chọn lại các dòng này khi giỏ chưa sẵn sàng
            // chỉ vì khách bỏ chọn — không để giỏ còn hàng mà không bấm thanh toán được.
            'payable_line_ids' => array_values(array_map(fn (CartLineView $line): int => $line->id, array_filter($cart->lines, fn (CartLineView $line): bool => $line->variant !== null && ! $line->blocksCheckout()))),
            'lines' => array_map(fn (CartLineView $line): array => [
                'id' => $line->id,
                'variant_id' => $line->variantId,
                'quantity' => $line->quantity,
                'selected' => $line->selected,
                'sku' => $line->variant?->sku,
                'product' => $line->variant === null ? null : [
                    'id' => $line->variant->productId,
                    'slug' => $line->variant->slug,
                    'name' => $line->variant->name,
                    // Tổ hợp tuỳ chọn của SKU (ADR-045): {type, name, code, value} theo thứ tự trục; `variant_label` = "Trắng ngà / M".
                    'variant_options' => $line->variant->options,
                    'variant_label' => VariantOptionsText::label($line->variant->options),
                    'image_url' => $line->variant->imageUrl,
                ],
                'unit_price' => $this->optional($line->unitPrice),
                'compare_at' => $this->optional($line->compareAt),
                'price_when_added' => $this->optional($line->snapshotPrice),
                'line_total' => $this->optional($line->lineTotal),
                'issues' => $line->issues,
                'options' => $this->plugins->byFeature($line->options),
                // Món của set (ADR-059), số lượng của cả dòng; rỗng với SKU thường.
                'components' => $components[$line->id] ?? [],
            ], $cart->lines),
            ...$progress,
        ]);
    }

    /**
     * Giỏ mini cho header (§3.8): tổng số lượng, 3 dòng thêm gần nhất, tạm tính cả giỏ — không chạy khuyến mãi.
     *
     * @return array{count: int, subtotal: array<string, mixed>, lines: list<array<string, mixed>>}
     */
    public function mini(CartView $cart): array
    {
        $recent = array_slice(array_reverse($cart->lines), 0, 3);

        return [
            'count' => $cart->itemCount,
            'subtotal' => $this->money->toArray($cart->subtotal),
            'lines' => array_map(fn (CartLineView $line): array => [
                'id' => $line->id,
                'name' => $line->variant?->name,
                'variant' => $line->variant === null ? null : VariantOptionsText::label($line->variant->options),
                'image_url' => $line->variant?->imageUrl,
                'quantity' => $line->quantity,
                'line_total' => $this->optional($line->lineTotal),
            ], $recent),
        ];
    }

    /**
     * Thay đổi giỏ cho sự kiện trình duyệt `vani:cart-updated` (đo quảng cáo, 0.3.43) — form POST (flash) và JSON dùng chung.
     *
     * @param  'add'|'remove'  $action
     * @return array{action: string, variant_id: int, sku: string|null, name: string|null, quantity: int, unit_amount: int|null, currency: string|null}
     */
    public function change(string $action, CartLineView $line, int $quantity): array
    {
        return [
            'action' => $action, 'variant_id' => $line->variantId, 'sku' => $line->variant?->sku, 'name' => $line->variant?->name,
            'quantity' => $quantity, 'unit_amount' => $line->unitPrice?->amount, 'currency' => $line->unitPrice?->currency->code,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function optional(?Money $money): ?array
    {
        return $money === null ? null : $this->money->toArray($money);
    }
}
