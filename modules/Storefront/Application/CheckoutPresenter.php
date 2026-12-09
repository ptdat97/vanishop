<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Modules\Catalog\Contracts\Data\VariantOptionsText;
use Modules\Checkout\Contracts\CheckoutFieldPolicy;
use Modules\Checkout\Contracts\Data\Adjustment;
use Modules\Checkout\Contracts\Data\CheckoutQuote;
use Modules\Checkout\Contracts\Data\Fee;
use Modules\Checkout\Contracts\Data\PlaceOrderResult;
use Modules\Checkout\Contracts\Data\ShippingOption;
use Modules\Checkout\Contracts\Data\TotalsLine;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Extension\Contracts\PluginDirectory;
use Modules\Promotion\Contracts\Data\VoucherRejection;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\MoneyFormatter;

final class CheckoutPresenter
{
    public function __construct(private readonly MoneyFormatter $money, private readonly PaymentPresenter $payments, private readonly PluginDirectory $plugins) {}

    /**
     * Phản hồi đặt hàng: tiền theo quy ước chung {amount, currency, formatted} (G22), khoản thanh toán theo `payment.v1`.
     * Định dạng lúc trả nên phản hồi phát lại theo Idempotency-Key cũng đúng.
     *
     * @return array<string, mixed>
     */
    public function placed(PlaceOrderResult $result): array
    {
        $body = $result->body;
        $body['total'] = $this->money->toArray(Money::of((int) $body['total']['amount'], (string) $body['total']['currency']));
        if ($result->payment !== null) {
            $body['payment'] = $this->payments->present($result->payment);
        }

        return $body;
    }

    /**
     * @return array<string, mixed>
     */
    public function quote(CheckoutQuote $quote): array
    {
        $totals = $quote->totals;

        return [
            'currency' => $totals->currencyCode,
            'cart_ready' => $quote->cartReady,
            'lines' => array_map(fn (TotalsLine $line): array => [
                'cart_line_id' => $line->key,
                'variant_id' => $line->variantId,
                'sku' => $line->sku,
                'name' => $line->name,
                // Tóm tắt đơn hiện ảnh + phân loại như giỏ (0.5.173, G42) — Blade và Storefront API cùng dữ liệu.
                'variant_label' => VariantOptionsText::label($line->variantOptions),
                'image_url' => $line->imageUrl,
                'quantity' => $line->quantity,
                'unit_price' => $this->money->toArray($line->unitPrice),
                'subtotal' => $this->money->toArray($line->subtotal),
                'discount' => $this->money->toArray($line->discount),
                'total' => $this->money->toArray($line->total()),
                'options' => $line->options,
            ], $totals->lines),
            'adjustments' => array_map(fn (Adjustment $adjustment): array => [
                'type' => $adjustment->type,
                'code' => $adjustment->code,
                'label' => $adjustment->label,
                'amount' => $this->money->toArray($adjustment->amount),
            ], $totals->adjustments),
            'rejected_vouchers' => array_map(fn (VoucherRejection $rejection): array => ['code' => $rejection->code, 'reason' => $rejection->reason, 'message' => CartVoucher::describe($rejection)], $totals->rejectedVouchers),
            'shipping' => $totals->shipping === null ? null : $this->option($totals->shipping),
            'shipping_options' => array_map($this->option(...), $quote->shippingOptions),
            'payment_methods' => $quote->paymentMethods,
            'subtotal' => $this->money->toArray($totals->subtotal),
            'discount' => $this->money->toArray($totals->discount),
            'shipping_fee' => $this->money->toArray($totals->shippingFee()),
            // Phí dịch vụ (khắc tên, gói quà… — FeeProvider, 0.5.185): `cart_line_id` null = phí cả đơn. Khuyến mãi không giảm vào phí.
            'fees' => array_map(fn (Fee $fee): array => [
                'code' => $fee->code, 'label' => $fee->label, 'source' => $fee->source, 'cart_line_id' => $fee->lineKey, 'amount' => $this->money->toArray($fee->amount),
            ], $totals->fees),
            'fees_total' => $this->money->toArray($totals->feeTotal()),
            'tax_included' => $this->money->toArray($totals->tax),
            'total' => $this->money->toArray($totals->grandTotal),
            'extra_fields' => $this->extraFields(),
        ];
    }

    /**
     * Trường plugin cần khách nhập (G25): gửi giá trị trong `extra[plugin][key]`. Nhãn theo ngôn ngữ của request.
     *
     * @return list<array<string, mixed>>
     */
    public function extraFields(): array
    {
        $fields = [];
        foreach ($this->plugins->checkoutFields() as $pluginId => $definitions) {
            foreach (CheckoutFieldPolicy::supported($definitions) as $field) {
                $fields[] = [
                    'plugin' => $pluginId,
                    'key' => $field->key,
                    'label' => (string) __($field->label),
                    'type' => $field->type,
                    'required' => $field->required,
                    'max' => in_array($field->type, ['string', 'text'], true) ? $field->max : null,
                    'options' => $field->type === 'select' ? $this->options($field) : null,
                    'help' => $field->help === null ? null : (string) __($field->help),
                ];
            }
        }

        return $fields;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function options(FieldDefinition $field): array
    {
        return array_map(fn (int|string $value, string $label): array => ['value' => (string) $value, 'label' => (string) __($label)], array_keys($field->options), $field->options);
    }

    /**
     * @return array<string, mixed>
     */
    private function option(ShippingOption $option): array
    {
        return ['code' => $option->code, 'label' => $option->label, 'fee' => $this->money->toArray($option->fee)];
    }
}
