<?php

declare(strict_types=1);

namespace Plugin\EInvoice\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Plugin\EInvoice\Application\Invoices;

/**
 * Phát hành một hoá đơn qua nhà cung cấp. Lỗi tạm do Invoices tự hẹn giờ thử lại (lệnh `vani:einvoice:process`), job không tự thử lại.
 */
final class ProcessInvoice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public readonly int $invoiceId) {}

    public function handle(Invoices $invoices): void
    {
        $invoices->process($this->invoiceId);
    }
}
