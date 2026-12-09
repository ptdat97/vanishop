<?php

declare(strict_types=1);

namespace Plugin\EInvoice\Infrastructure;

use Plugin\EInvoice\Contracts\Data\InvoiceDraft;
use Plugin\EInvoice\Contracts\Data\IssuedInvoice;
use Plugin\EInvoice\Contracts\EInvoiceProvider;
use Plugin\EInvoice\Contracts\EInvoiceRejected;

/**
 * Nhà cung cấp tham chiếu `manual`: không gọi API — cửa hàng xuất hoá đơn ở phần mềm của nhà cung cấp rồi nhân viên nhập
 * số hoá đơn trên trang đơn. Các thao tác phát hành từ chối (không thử lại); huỷ chỉ ghi nhận ở VaniShop.
 */
final class ManualProvider implements EInvoiceProvider
{
    public const string CODE = 'manual';

    public function code(): string
    {
        return self::CODE;
    }

    public function label(): string
    {
        return __('vani-einvoice::texts.providers.manual');
    }

    public function automatic(): bool
    {
        return false;
    }

    public function issue(InvoiceDraft $draft): IssuedInvoice
    {
        throw EInvoiceRejected::invalid(__('vani-einvoice::texts.invoices.awaiting_manual_number'));
    }

    public function adjust(IssuedInvoice $original, InvoiceDraft $adjustment): IssuedInvoice
    {
        throw EInvoiceRejected::invalid(__('vani-einvoice::texts.invoices.awaiting_manual_number'));
    }

    public function replace(IssuedInvoice $original, InvoiceDraft $replacement): IssuedInvoice
    {
        throw EInvoiceRejected::invalid(__('vani-einvoice::texts.invoices.awaiting_manual_number'));
    }

    public function cancel(IssuedInvoice $invoice, string $reason): void {}
}
