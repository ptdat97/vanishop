<?php

declare(strict_types=1);

namespace Plugin\EInvoice\Application;

use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\Data\OrderLineData;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\StoreClock;
use Plugin\EInvoice\Contracts\Data\InvoiceDraft;
use Plugin\EInvoice\Contracts\Data\InvoiceLine;
use Plugin\EInvoice\Contracts\Data\InvoiceParty;
use Plugin\EInvoice\Contracts\EInvoiceRejected;
use Plugin\EInvoice\Persistence\Invoice;

/**
 * Dựng InvoiceDraft từ đơn (số liệu đã chốt trên đơn — OrderReader): dòng hàng theo số lượng hiện tại (đã trừ phần huỷ),
 * phí dịch vụ, phí giao (thuế suất theo cài đặt `shipping_tax_rate_bp`). Tổng các dòng phải khớp tổng đơn.
 */
final readonly class InvoiceDrafts
{
    public function __construct(private OrderReader $orders, private EInvoiceSettings $settings) {}

    public function original(Invoice $invoice): InvoiceDraft
    {
        $order = $this->order($invoice->order_id);
        $breakdown = $this->orders->priceBreakdown($order->id);
        $currency = $order->currencyCode;
        $lines = [];
        foreach ($this->orders->lines($order->id) as $line) {
            if ($line->quantity <= 0) {
                continue;
            }
            $lines[] = new InvoiceLine('goods', self::lineName($line), __('vani-einvoice::texts.units.item'), $line->quantity, Money::of($line->unitAmount, $currency),
                Money::of($line->discountAmount, $currency), Money::of($line->totalAmount, $currency), $line->taxRateBp, Money::of($line->taxAmount, $currency), $line->sku);
        }
        foreach ($breakdown->feeLines ?? [] as $fee) {
            if ($fee['amount'] <= 0) {
                continue;
            }
            $amount = Money::of($fee['amount'], $currency);
            $lines[] = new InvoiceLine('fee', $fee['label'], __('vani-einvoice::texts.units.service'), 1, $amount, Money::zero($currency), $amount, $fee['tax_rate_bp'],
                Money::of($fee['tax_amount'], $currency));
        }
        $shipping = $breakdown->shipping ?? 0;
        if ($shipping > 0) {
            $amount = Money::of($shipping, $currency);
            $rate = $this->settings->shippingTaxRateBp();
            $lines[] = new InvoiceLine('shipping', __('vani-einvoice::texts.lines.shipping'), __('vani-einvoice::texts.units.service'), 1, $amount, Money::zero($currency), $amount,
                $rate, $amount->includedTax($rate));
        }
        $draft = $this->draft($invoice, $order, InvoiceParty::fromArray($invoice->buyer), $lines);
        if ($breakdown !== null && $draft->total->amount !== $breakdown->total) {
            throw EInvoiceRejected::invalid(__('vani-einvoice::texts.drafts.total_mismatch', ['lines' => $draft->total->amount, 'order' => $breakdown->total]));
        }

        return $draft;
    }

    /**
     * Hoá đơn điều chỉnh giảm theo dòng trả hàng: [order_line_id, quantity, refund_amount] (ReturnResolved::$lines).
     *
     * @param  list<array{order_line_id: int, quantity: int, refund_amount: int}>  $returned
     */
    public function adjustment(Invoice $invoice, array $returned): InvoiceDraft
    {
        $order = $this->order($invoice->order_id);
        $currency = $order->currencyCode;
        $byId = [];
        foreach ($this->orders->lines($order->id) as $line) {
            $byId[$line->id] = $line;
        }
        $lines = [];
        foreach ($returned as $row) {
            $line = $byId[$row['order_line_id']] ?? null;
            if ($line === null || $row['quantity'] <= 0 || $row['refund_amount'] <= 0) {
                continue;
            }
            $total = Money::of($row['refund_amount'], $currency);
            $lines[] = new InvoiceLine('goods', self::lineName($line), __('vani-einvoice::texts.units.item'), $row['quantity'], Money::of(intdiv($row['refund_amount'], $row['quantity']), $currency),
                Money::zero($currency), $total, $line->taxRateBp, $total->includedTax($line->taxRateBp), $line->sku);
        }
        $parent = $invoice->parent;

        return $this->draft($invoice, $order, InvoiceParty::fromArray($invoice->buyer), $lines,
            $parent === null ? null : __('vani-einvoice::texts.drafts.adjusts', ['invoice' => $parent->label()]));
    }

    /**
     * @param  list<InvoiceLine>  $lines
     */
    private function draft(Invoice $invoice, OrderData $order, InvoiceParty $buyer, array $lines, ?string $note = null): InvoiceDraft
    {
        $currency = $order->currencyCode;
        $total = Money::zero($currency);
        $tax = Money::zero($currency);
        foreach ($lines as $line) {
            $total = $total->add($line->total);
            $tax = $tax->add($line->tax);
        }

        return new InvoiceDraft($invoice->reference, $invoice->kind, $order->number, $this->settings->issuer(), $buyer, $lines, $currency, $total, $tax,
            now(StoreClock::timezone())->toDateString(), $this->settings->templateCode(), $this->settings->series(), $note);
    }

    private function order(int $orderId): OrderData
    {
        return $this->orders->find($orderId) ?? throw EInvoiceRejected::invalid(__('vani-einvoice::texts.drafts.order_missing'));
    }

    /** "Đầm lụa — Đỏ / M" — tên sản phẩm kèm tuỳ chọn của SKU lúc đặt. */
    private static function lineName(OrderLineData $line): string
    {
        $values = array_values(array_filter(array_map(self::optionValue(...), $line->variantOptions)));

        return $line->productName.($values === [] ? '' : ' — '.implode(' / ', $values));
    }

    /** Snapshot tuỳ chọn là JSON lưu trên dòng đơn — đọc phòng thủ, thiếu/sai kiểu thành chuỗi rỗng. */
    private static function optionValue(mixed $option): string
    {
        $value = is_array($option) ? ($option['value'] ?? null) : null;

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
