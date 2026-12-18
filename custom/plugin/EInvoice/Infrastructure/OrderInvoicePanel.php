<?php

declare(strict_types=1);

namespace Plugin\EInvoice\Infrastructure;

use Illuminate\Support\Facades\Gate;
use Modules\Ordering\Contracts\Data\OrderDetail;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\StoreClock;
use Plugin\EInvoice\Application\Invoices;
use Plugin\EInvoice\Contracts\Data\InvoiceDraft;
use Plugin\EInvoice\Domain\InvoiceStatus;
use Plugin\EInvoice\Persistence\Invoice;
use Plugin\EInvoice\Persistence\InvoiceEvent;

/**
 * Thẻ "Hoá đơn điện tử" trên trang đơn Admin (slot vani.admin.order.sidebar) và các bước phát hành trong lịch sử đơn
 * (slot vani.admin.order.timeline).
 */
final readonly class OrderInvoicePanel
{
    public function __construct(private Invoices $invoices, private MoneyFormatter $money) {}

    /**
     * @return array{title: string, rows: list<array{label: string, value: string}>, link?: array{label: string, url: string}, actions: list<array<string, mixed>>}|null
     */
    public function __invoke(OrderDetail $order): ?array
    {
        if (! Gate::allows('einvoice.view')) {
            return null;
        }
        $manage = Gate::allows('einvoice.manage');
        $base = route('admin.plugins.vani-einvoice.invoices.index');
        $statuses = (array) __('vani-einvoice::labels.status');
        $kinds = (array) __('vani-einvoice::labels.kind');
        $invoices = Invoice::query()->where('order_id', $order->id)->orderBy('id')->get();
        $rows = [];
        $actions = [];
        foreach ($invoices as $invoice) {
            $rows[] = ['label' => $kinds[$invoice->kind] ?? $invoice->kind, 'value' => ($statuses[$invoice->status->value] ?? $invoice->status->value)
                .($invoice->number !== null ? ' · '.$invoice->label() : '').($invoice->total_amount !== 0 ? ' · '.$this->money->formatAmount($invoice->total_amount, $order->currencyCode) : '')];
            $buyer = (array) $invoice->buyer;
            if ($invoice->kind !== InvoiceDraft::ADJUSTMENT) {
                $rows[] = ['label' => __('vani-einvoice::texts.panel.buyer'), 'value' => trim((string) ($buyer['name'] ?? '')).(($buyer['tax_code'] ?? null) ? ' · '.__('vani-einvoice::texts.panel.tax_code').' '.$buyer['tax_code'] : '')];
            }
            if ($invoice->error !== null && $invoice->status !== InvoiceStatus::Issued) {
                $rows[] = ['label' => __('vani-einvoice::texts.panel.note'), 'value' => $invoice->error];
            }
            if ($invoice->lookup_url !== null && $invoice->status === InvoiceStatus::Issued) {
                $rows[] = ['label' => __('vani-einvoice::texts.panel.lookup'), 'value' => $invoice->lookup_url.($invoice->lookup_code ? " ({$invoice->lookup_code})" : '')];
            }
            if ($manage) {
                array_push($actions, ...$this->actions($invoice, "{$base}/{$invoice->id}"));
            }
        }
        if ($invoices->isEmpty()) {
            $rows[] = ['label' => __('vani-einvoice::texts.panel.no_invoice'), 'value' => ''];
            if ($manage && $order->orderStatus !== 'cancelled') {
                $actions[] = ['key' => 'einvoice-issue', 'label' => __('vani-einvoice::texts.panel.issue_now'), 'url' => route('admin.plugins.vani-einvoice.orders.issue', $order->id), 'tone' => 'secondary',
                    'confirm' => __('vani-einvoice::texts.panel.issue_now_confirm')];
            }
        }

        return [
            'title' => __('vani-einvoice::texts.panel.title'),
            'rows' => $rows,
            'link' => ['label' => __('vani-einvoice::texts.panel.all_invoices'), 'url' => $base],
            'actions' => $actions,
        ];
    }

    /**
     * @return list<array{ts: int, at: string, title: string, detail: string|null, source: string}>
     */
    public function timeline(OrderDetail $order): array
    {
        if (! Gate::allows('einvoice.view')) {
            return [];
        }
        $types = (array) __('vani-einvoice::labels.event');
        $ids = Invoice::query()->where('order_id', $order->id)->pluck('id');

        return InvoiceEvent::query()->whereIn('invoice_id', $ids)->orderBy('id')->get()
            ->map(fn (InvoiceEvent $event): array => [
                'ts' => $event->created_at->getTimestamp(),
                'at' => (string) StoreClock::format($event->created_at),
                'title' => __('vani-einvoice::texts.panel.timeline_title', ['event' => $types[$event->type] ?? $event->type]),
                'detail' => $event->message,
                'source' => 'einvoice',
                // Hoá đơn là chứng từ tài chính: lọc chung nhóm "Thanh toán" của lịch sử đơn.
                'kind' => 'payment',
            ])->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function actions(Invoice $invoice, string $url): array
    {
        $buyer = (array) $invoice->buyer;
        $buyerFields = [
            ['key' => 'name', 'label' => __('vani-einvoice::texts.fields.buyer_name'), 'required' => true, 'value' => (string) ($buyer['name'] ?? '')],
            ['key' => 'tax_code', 'label' => __('vani-einvoice::texts.fields.tax_code_optional'), 'value' => (string) ($buyer['tax_code'] ?? '')],
            ['key' => 'address', 'label' => __('vani-einvoice::texts.fields.company_address'), 'value' => (string) ($buyer['address'] ?? '')],
            ['key' => 'email', 'label' => __('vani-einvoice::texts.fields.invoice_email'), 'value' => (string) ($buyer['email'] ?? '')],
        ];
        $key = "einvoice-{$invoice->id}";
        if ($invoice->status->open()) {
            $actions = [];
            if ($invoice->status === InvoiceStatus::Failed || $this->invoices->provider()?->automatic()) {
                $actions[] = ['key' => "{$key}-retry", 'label' => __('vani-einvoice::texts.panel.retry'), 'url' => "{$url}/retry", 'tone' => 'secondary'];
            }
            $actions[] = ['key' => "{$key}-record", 'label' => __('vani-einvoice::texts.panel.record'), 'url' => "{$url}/record", 'tone' => 'primary', 'primary' => $invoice->provider === ManualProvider::CODE,
                'fields' => [
                    ['key' => 'number', 'label' => __('vani-einvoice::texts.fields.number'), 'required' => true],
                    ['key' => 'series', 'label' => __('vani-einvoice::texts.fields.series'), 'value' => (string) ($invoice->series ?? '')],
                    ['key' => 'lookup_code', 'label' => __('vani-einvoice::texts.fields.lookup_code')],
                    ['key' => 'lookup_url', 'label' => __('vani-einvoice::texts.fields.lookup_url')],
                ]];
            if ($invoice->kind !== InvoiceDraft::ADJUSTMENT) {
                $actions[] = ['key' => "{$key}-buyer", 'label' => __('vani-einvoice::texts.panel.edit_buyer'), 'url' => "{$url}/buyer", 'tone' => 'secondary', 'fields' => $buyerFields];
            }

            return $actions;
        }
        if ($invoice->status !== InvoiceStatus::Issued) {
            return [];
        }
        $actions = [['key' => "{$key}-cancel", 'label' => __('vani-einvoice::texts.panel.cancel'), 'url' => "{$url}/cancel", 'tone' => 'danger',
            'fields' => [['key' => 'reason', 'label' => __('vani-einvoice::texts.fields.reason'), 'required' => true]]]];
        if ($invoice->kind !== InvoiceDraft::ADJUSTMENT) {
            $actions[] = ['key' => "{$key}-replace", 'label' => __('vani-einvoice::texts.panel.replace'), 'url' => "{$url}/replace", 'tone' => 'secondary',
                'fields' => [...$buyerFields, ['key' => 'reason', 'label' => __('vani-einvoice::texts.fields.reason'), 'required' => true]]];
        }

        return $actions;
    }
}
