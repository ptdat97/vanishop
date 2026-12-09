<?php

declare(strict_types=1);

namespace Plugin\EInvoice\Contracts;

use Plugin\EInvoice\Contracts\Data\InvoiceDraft;
use Plugin\EInvoice\Contracts\Data\IssuedInvoice;

/**
 * Extension point của plugin `vani.einvoice` (tag {@see self::TAG}) cho plugin nhà cung cấp hoá đơn điện tử (VNPT, Viettel,
 * MISA…). Plugin nhà cung cấp khai `requires.plugins: {"vani.einvoice": "^1.0"}` và `contribute(EInvoiceProvider::TAG, …)`.
 * Chọn theo cài đặt `provider` của `vani.einvoice`. Chỉ được gọi trong job hàng đợi (có I/O mạng).
 *
 * Lỗi: ném {@see EInvoiceRejected}. `issue`/`adjust`/`replace` với cùng `InvoiceDraft::$reference` phải idempotent.
 * Contract test: `Plugin\EInvoice\Testing\EInvoiceProviderContract`.
 */
interface EInvoiceProvider
{
    public const string TAG = 'vani.einvoice.providers';

    public function code(): string;

    public function label(): string;

    /** true = phát hành qua API; false = nhân viên nhập số hoá đơn xuất ở nơi khác (vd. `manual`). */
    public function automatic(): bool;

    public function issue(InvoiceDraft $draft): IssuedInvoice;

    /** Hoá đơn điều chỉnh giảm cho `$original` (trả hàng). */
    public function adjust(IssuedInvoice $original, InvoiceDraft $adjustment): IssuedInvoice;

    public function replace(IssuedInvoice $original, InvoiceDraft $replacement): IssuedInvoice;

    public function cancel(IssuedInvoice $invoice, string $reason): void;
}
