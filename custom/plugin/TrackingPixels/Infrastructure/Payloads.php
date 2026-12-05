<?php

declare(strict_types=1);

namespace Plugin\TrackingPixels\Infrastructure;

use Modules\Shared\Domain\Money\Currency;

/**
 * Dữ liệu sự kiện thương mại điện tử theo dạng GA4 (`items`, `value`, `currency`…) dựng từ dữ liệu storefront của Core.
 * Tiền trong dữ liệu Core là số nguyên đơn vị nhỏ nhất (`amount`); nền tảng quảng cáo nhận đơn vị chính.
 */
final class Payloads
{
    /** Số sản phẩm tối đa đưa vào sự kiện danh sách. */
    public const int LIST_LIMIT = 30;

    /**
     * @param  array<string, mixed>  $product  ProductViews::detail
     * @return array<string, mixed>
     */
    public static function viewItem(array $product): array
    {
        // SKU mặc định (`variants[].is_default`) — giá và tổ hợp tuỳ chọn ("Trắng ngà / M") của SKU đó.
        $variant = collect((array) ($product['variants'] ?? []))->firstWhere('is_default', true) ?? ($product['variants'][0] ?? null);
        $amount = $variant['price']['amount'] ?? $product['price']['min'] ?? null;
        $item = self::item((string) ($variant['sku'] ?? $product['product_code'] ?? $product['id']), (string) $product['name'], $product['brand']['name'] ?? null, $amount, 1, $variant === null ? null : self::variantLabel($product, $variant));

        return ['currency' => $amount['currency'] ?? null, 'value' => $item['price'], 'items' => [$item]];
    }

    /**
     * @param  array{type: string, category: array<string, mixed>|null, brand: array<string, mixed>|null}  $context
     * @param  array<string, mixed>  $listing  ProductViews::listing
     * @return array<string, mixed>
     */
    public static function viewItemList(array $context, array $listing): array
    {
        $name = $context['category']['name'] ?? $context['brand']['name'] ?? 'search';
        $items = [];
        foreach (array_slice($listing['items'], 0, self::LIST_LIMIT) as $index => $card) {
            $items[] = [...self::cardItem($card), 'index' => $index];
        }

        return ['item_list_name' => $name, 'items' => $items];
    }

    /**
     * Một sản phẩm trong danh sách (`view_item_list`): storefront ngoài nhận ở `extensions.vani.tracking-pixels.item` của
     * thẻ sản phẩm, thêm `index` theo vị trí và `item_list_name` của danh sách (G41).
     *
     * @param  array<string, mixed>  $card  ProductViews card
     * @return array<string, mixed>
     */
    public static function cardItem(array $card): array
    {
        return self::item((string) ($card['product_code'] ?? $card['id']), (string) $card['name'], $card['brand']['name'] ?? null, $card['price']['min'] ?? null, 1);
    }

    /**
     * `begin_checkout` từ giỏ cho storefront ngoài (G41): các dòng đã chọn còn sản phẩm; `value` = tạm tính phần đã chọn
     * (chưa gồm giảm giá và phí giao — trang thanh toán Blade dùng tổng của quote). Giỏ trống → null.
     *
     * @param  array<string, mixed>  $cart  CartPresenter::present
     * @return array<string, mixed>|null
     */
    public static function beginCheckoutFromCart(array $cart): ?array
    {
        $lines = array_values(array_filter((array) ($cart['lines'] ?? []), fn (array $line): bool => ($line['selected'] ?? true) && $line['product'] !== null));
        if ($lines === []) {
            return null;
        }
        $items = array_map(fn (array $line): array => self::item((string) ($line['sku'] ?? $line['variant_id']), (string) $line['product']['name'], null, $line['unit_price'], (int) $line['quantity'], $line['product']['variant_label'] ?? null), $lines);

        return ['currency' => $cart['currency'], 'value' => self::major($cart['selected_subtotal']), 'items' => $items];
    }

    /**
     * @param  array<string, mixed>  $quote  CheckoutPresenter::quote
     * @return array<string, mixed>
     */
    public static function beginCheckout(array $quote): array
    {
        $items = array_map(fn (array $line): array => self::item((string) $line['sku'], (string) $line['name'], null, $line['unit_price'], (int) $line['quantity']), $quote['lines']);

        return ['currency' => $quote['currency'], 'value' => self::major($quote['total']), 'items' => $items];
    }

    /**
     * @param  array<string, mixed>  $order  OrderPresenter::present
     * @return array<string, mixed>
     */
    public static function purchase(array $order): array
    {
        $items = array_map(fn (array $line): array => self::item((string) $line['sku'], (string) $line['name'], null, $line['unit_price'], (int) $line['quantity'], $line['variant_label'] ?? null), $order['lines']);

        return [
            'transaction_id' => (string) $order['number'],
            'event_id' => self::purchaseEventId((string) $order['id']),
            'currency' => $order['total']['currency'] ?? null,
            'value' => self::major($order['total']),
            'tax' => self::major($order['tax_included']),
            'shipping' => self::major($order['shipping_fee']),
            'coupon' => implode(',', $order['pricing']['vouchers'] ?? []),
            'payment_type' => (string) $order['payment_method'],
            'items' => $items,
        ];
    }

    /**
     * Mã sự kiện mua dùng chung trình duyệt và server (Meta khử trùng theo mã này).
     */
    public static function purchaseEventId(string $orderPublicId): string
    {
        return 'purchase-'.$orderPublicId;
    }

    /**
     * @param  array{amount: int, currency: string}|null  $price
     * @return array{item_id: string, item_name: string, item_brand?: string, item_variant?: string, price: float|int, quantity: int}
     */
    public static function item(string $id, string $name, ?string $brand, ?array $price, int $quantity, ?string $variant = null): array
    {
        return array_filter([
            'item_id' => $id, 'item_name' => $name, 'item_brand' => $brand, 'item_variant' => $variant === '' ? null : $variant, 'price' => self::major($price), 'quantity' => $quantity,
        ], fn (string|float|int|null $value): bool => $value !== null);
    }

    /**
     * Tổ hợp tuỳ chọn của SKU theo thứ tự trục, vd. "Trắng ngà / M" (`option_values` trỏ `options[].values[].id`).
     *
     * @param  array<string, mixed>  $product
     * @param  array<string, mixed>  $variant
     */
    private static function variantLabel(array $product, array $variant): string
    {
        $names = [];
        foreach ((array) ($product['options'] ?? []) as $option) {
            $valueId = collect((array) ($variant['option_values'] ?? []))->firstWhere('option', $option['code'])['value_id'] ?? null;
            $value = collect((array) $option['values'])->firstWhere('id', $valueId);
            if ($value !== null) {
                $names[] = (string) ($value['name'] ?? $value['code']);
            }
        }

        return implode(' / ', $names);
    }

    /**
     * @param  array{amount: int, currency: string}|null  $money
     */
    public static function major(?array $money): float|int
    {
        if ($money === null) {
            return 0;
        }
        $exponent = Currency::of((string) $money['currency'])->exponent;

        return $exponent === 0 ? (int) $money['amount'] : round($money['amount'] / 10 ** $exponent, $exponent);
    }
}
