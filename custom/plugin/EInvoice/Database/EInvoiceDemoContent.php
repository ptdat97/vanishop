<?php

declare(strict_types=1);

namespace Plugin\EInvoice\Database;

use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\Contracts\DemoStore;
use Plugin\EInvoice\Application\Invoices;
use Plugin\EInvoice\Domain\InvoiceStatus;
use Plugin\EInvoice\Persistence\Invoice;

/** Ghi số các hoá đơn cũ của đơn demo, để lại năm hoá đơn mới nhất trong hàng đợi. Số hoá đơn chỉ để minh hoạ. */
final class EInvoiceDemoContent implements DemoContent
{
    private const int WAITING = 5;

    public function __construct(private readonly Invoices $invoices) {}

    public function seed(DemoStore $store): void
    {
        if (Invoice::query()->where('status', InvoiceStatus::Issued)->exists()) {
            return;
        }
        $waiting = Invoice::query()->where('status', InvoiceStatus::Pending)->orderByDesc('id')->limit(self::WAITING)->pluck('id')->all();
        foreach (Invoice::query()->where('status', InvoiceStatus::Pending)->whereKeyNot($waiting)->orderBy('id')->get() as $index => $invoice) {
            $this->invoices->record($invoice, ['number' => sprintf('DEMO%04d', $index + 1)], 'demo');
        }
    }

    public function links(): array
    {
        return [];
    }

    public function homeBlocks(DemoStore $store): array
    {
        return [];
    }
}
