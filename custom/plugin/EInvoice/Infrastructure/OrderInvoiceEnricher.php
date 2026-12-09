<?php

declare(strict_types=1);

namespace Plugin\EInvoice\Infrastructure;

use Modules\Storefront\Contracts\StorefrontEnricher;
use Plugin\EInvoice\Contracts\Data\InvoiceDraft;
use Plugin\EInvoice\Domain\InvoiceStatus;
use Plugin\EInvoice\Persistence\Invoice;

/**
 * Đơn của khách (Storefront API `extensions.vani.einvoice`): hoá đơn đã phát hành — ký hiệu, số, mã + link tra cứu.
 */
final class OrderInvoiceEnricher implements StorefrontEnricher
{
    public function resource(): string
    {
        return 'order';
    }

    public function enrich(array $items, string $locale): array
    {
        $publicIds = array_values(array_filter(array_map(fn (array $item): string => (string) ($item['id'] ?? ''), $items)));
        if ($publicIds === []) {
            return [];
        }
        $rows = Invoice::query()->whereIn('order_public_id', $publicIds)->where('status', InvoiceStatus::Issued->value)->orderBy('id')->get();
        $result = [];
        foreach ($rows as $invoice) {
            $result[$invoice->order_public_id]['invoices'][] = [
                'kind' => $invoice->kind,
                'number' => $invoice->number,
                'template_code' => $invoice->template_code,
                'series' => $invoice->series,
                'issued_at' => $invoice->issued_at?->toIso8601String(),
                'total' => $invoice->kind === InvoiceDraft::ADJUSTMENT ? -$invoice->total_amount : $invoice->total_amount,
                'lookup_code' => $invoice->lookup_code,
                'lookup_url' => $invoice->lookup_url,
            ];
        }

        return $result;
    }
}
