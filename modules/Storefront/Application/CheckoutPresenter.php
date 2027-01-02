<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Modules\Catalog\Contracts\Data\VariantOptionsText;
use Modules\Checkout\Contracts\CheckoutFields;
use Modules\Checkout\Contracts\Data\Adjustment;
use Modules\Checkout\Contracts\Data\CheckoutQuote;
use Modules\Checkout\Contracts\Data\Fee;
use Modules\Checkout\Contracts\Data\PlaceOrderResult;
use Modules\Checkout\Contracts\Data\ShippingOption;
use Modules\Checkout\Contracts\Data\Totals;
use Modules\Checkout\Contracts\Data\TotalsLine;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Extension\Contracts\PluginDirectory;
use Modules\Pricing\Contracts\Data\DiscountCap;
use Modules\Promotion\Contracts\Data\PromotionHint;
use Modules\Promotion\Contracts\Data\PromotionResult;
use Modules\Promotion\Contracts\Data\VoucherRejection;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\StoreCurrency;

final class CheckoutPresenter
{
    public function __construct(
        private readonly MoneyFormatter $money,
        private readonly PaymentPresenter $payments,
        private readonly CheckoutFields $fields,
        private readonly Settings $settings,
        private readonly SetLineItems $setItems,
        private readonly Enrichment $enrichment,
        private readonly PluginDirectory $plugins,
    ) {}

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
        $components = $this->setItems->forLines(array_column(array_map(fn (TotalsLine $line): array => ['key' => $line->key, 'variant_id' => $line->variantId, 'quantity' => $line->quantity], $totals->lines), null, 'key'));

        $presented = [
            'currency' => $totals->currencyCode,
            'cart_ready' => $quote->cartReady,
            // Gửi lại khi đặt hàng: giỏ đổi từ lúc báo giá → 409 `checkout.cart_changed`.
            'cart_version' => $quote->cartVersion,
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
                'options' => $this->plugins->byFeature($line->options),
                'components' => $components[$line->key] ?? [],
            ], $totals->lines),
            'adjustments' => array_map(fn (Adjustment $adjustment): array => [
                'type' => $adjustment->type,
                'code' => $adjustment->code,
                'label' => $adjustment->label,
                'amount' => $this->money->toArray($adjustment->amount),
                // Giải thích cho khách (0.5.199): khuyến mãi bị kẹp trần giảm, khuyến mãi bị mã này thay thế.
                'requested_amount' => isset($adjustment->meta['requested_amount']) ? $this->money->toArray(Money::of((int) $adjustment->meta['requested_amount'], $totals->currencyCode)) : null,
                'note' => $this->adjustmentNote($adjustment, $totals->currencyCode),
            ], $totals->adjustments),
            'rejected_vouchers' => array_map(fn (VoucherRejection $rejection): array => ['code' => $rejection->code, 'reason' => $rejection->reason, 'message' => CartVoucher::describe($rejection)], $totals->rejectedVouchers),
            // Khuyến mãi tự động gần đạt + phần giảm phí giao (0.5.193) — thanh tiến độ freeship của plugin đọc từ đây.
            ...$this->promotionProgress($totals->promotions, $totals->currencyCode),
            'shipping' => $totals->shipping === null ? null : $this->option($totals->shipping),
            'shipping_options' => array_map($this->option(...), $quote->shippingOptions),
            'payment_methods' => $quote->paymentMethods,
            'subtotal' => $this->money->toArray($totals->subtotal),
            'discount' => $this->money->toArray($totals->discount),
            'shipping_fee' => $this->money->toArray($totals->shippingFee()),
            // Phí dịch vụ (khắc tên, gói quà… — FeeProvider, 0.5.185): `cart_line_id` null = phí cả đơn. Khuyến mãi không giảm vào phí.
            'fees' => array_map(fn (Fee $fee): array => [
                'code' => $fee->code, 'label' => $fee->label, 'feature' => $fee->source === null ? null : $this->plugins->featureOf($fee->source), 'cart_line_id' => $fee->lineKey, 'amount' => $this->money->toArray($fee->amount),
            ], $totals->fees),
            'fees_total' => $this->money->toArray($totals->feeTotal()),
            'tax_included' => $this->money->toArray($totals->tax),
            // Đơn giao ra nước ngoài (ADR-061 §8): người nhận trả thuế nhập khẩu và phí hải quan, chưa nằm trong `total`.
            'import_duties_excluded' => $totals->currencyCode !== StoreCurrency::code(),
            'total' => $this->money->toArray($totals->grandTotal),
            'extra_fields' => $this->extraFields($totals),
        ];
        // Báo giá không có id riêng: `id` chỉ để ghép dữ liệu enricher, không trả ra.
        $extensions = $this->enrichment->applyOne('quote', ['id' => 'quote', ...$presented])['extensions'] ?? [];

        return $extensions === [] ? $presented : [...$presented, 'extensions' => $extensions];
    }

    /**
     * Trường plugin cần khách nhập (G25): gửi giá trị trong `extra[feature][key]`. Nhãn theo ngôn ngữ của request.
     *
     * @return list<array<string, mixed>>
     */
    public function extraFields(Totals $totals): array
    {
        $fields = [];
        foreach ($this->fields->for($totals) as $pluginId => $definitions) {
            foreach ($definitions as $field) {
                $fields[] = [
                    'feature' => $this->plugins->featureOf($pluginId),
                    'key' => $field->key,
                    'label' => (string) __($field->label),
                    'type' => $field->type,
                    'required' => $field->required,
                    // string/text: độ dài tối đa; int: giá trị lớn nhất (0.5.203).
                    'max' => in_array($field->type, ['string', 'text'], true) ? $field->max : ($field->type === 'int' ? $field->maxValue : null),
                    'min' => $field->type === 'int' ? $field->minValue : null,
                    'options' => $field->type === 'select' ? $this->options($field) : null,
                    'help' => $field->help === null ? null : (string) __($field->help),
                    // Khoá ô bool cùng plugin: chỉ hiện (và chỉ bắt buộc) khi ô đó được tích.
                    'show_when' => $field->showWhen,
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

    /**
     * Tiến độ khuyến mãi của giỏ/báo giá (0.5.193): `promotion_hints` — khuyến mãi tự động suýt đạt ("Mua thêm 120.000đ để
     * được miễn phí giao"); `shipping_discount` — phần phí giao đã được khuyến mãi giảm (> 0 = đã đạt ưu đãi phí giao).
     *
     * @return array{promotion_hints: list<array{name: string, target: string, shortfall: array<string, mixed>, message: string}>, shipping_discount: array<string, mixed>, skipped_promotions: list<array{name: string, reason: string, message: string}>}
     */
    public function promotionProgress(?PromotionResult $promotions, string $currencyCode): array
    {
        return [
            'promotion_hints' => array_map(fn (PromotionHint $hint): array => [
                'name' => $hint->name, 'target' => $hint->target, 'shortfall' => $this->money->toArray($hint->shortfall), 'message' => $hint->message,
            ], $promotions->hints ?? []),
            'shipping_discount' => $this->money->toArray($promotions?->shippingDiscount($currencyCode) ?? Money::zero($currencyCode)),
            // Khuyến mãi tự động không áp thêm vì sản phẩm đã giảm tối đa (0.5.199). Hết ngân sách là thông tin nội bộ, không hiện.
            'skipped_promotions' => array_values(array_map(fn (array $skipped): array => [
                'name' => $skipped['name'], 'reason' => $skipped['reason'],
                'message' => __('storefront::messages.pricing_note.skipped_discount_cap', ['name' => $skipped['name'], 'percent' => $this->capPercent()]),
            ], array_filter($promotions->skipped ?? [], fn (array $skipped): bool => $skipped['reason'] === PromotionResult::SKIPPED_DISCOUNT_CAP))),
        ];
    }

    private function adjustmentNote(Adjustment $adjustment, string $currencyCode): ?string
    {
        $notes = [];
        if (isset($adjustment->meta['requested_amount'])) {
            $notes[] = __('storefront::messages.pricing_note.capped', [
                'applied' => $this->money->format($adjustment->amount->negate()),
                'requested' => $this->money->format(Money::of((int) $adjustment->meta['requested_amount'], $currencyCode)),
                'percent' => $this->capPercent(),
            ]);
        }
        $displaced = array_column((array) ($adjustment->meta['displaced'] ?? []), 'name');
        if ($displaced !== []) {
            $notes[] = __('storefront::messages.pricing_note.displaced', ['promotions' => implode(', ', $displaced)]);
        }

        return $notes === [] ? null : implode(' ', $notes);
    }

    private function capPercent(): int
    {
        return intdiv(DiscountCap::basisPoints($this->settings), 100);
    }
}
