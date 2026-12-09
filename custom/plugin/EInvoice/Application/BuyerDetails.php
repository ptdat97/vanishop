<?php

declare(strict_types=1);

namespace Plugin\EInvoice\Application;

use Modules\Ordering\Contracts\Data\OrderData;
use Plugin\EInvoice\Contracts\Data\InvoiceParty;
use Plugin\EInvoice\EInvoiceServiceProvider;

/**
 * Người mua trên hoá đơn: thông tin công ty khách nhập ở checkout (orders.meta["vani.einvoice"]), không có thì khách lẻ
 * (họ tên, SĐT, email người nhận).
 */
final class BuyerDetails
{
    /** Mã số thuế: 10 số (doanh nghiệp) hoặc 10 số + "-" + 3 số (chi nhánh). */
    public const string TAX_CODE_PATTERN = '/^\d{10}(-\d{3})?$/';

    public static function fromOrder(OrderData $order): InvoiceParty
    {
        $meta = (array) ($order->meta[EInvoiceServiceProvider::ID] ?? []);
        $email = self::text($meta['invoice_email'] ?? null) ?? self::text($order->recipient['email'] ?? null);
        if ((bool) ($meta['company'] ?? false)) {
            return new InvoiceParty((string) self::text($meta['company_name'] ?? null), true, self::text($meta['tax_code'] ?? null),
                self::text($meta['company_address'] ?? null), $email, self::text($order->recipient['phone'] ?? null));
        }

        return new InvoiceParty(trim((string) ($order->recipient['full_name'] ?? '')), false, null, null, $email, self::text($order->recipient['phone'] ?? null));
    }

    /**
     * Lỗi dữ liệu người mua (trước khi gửi nhà cung cấp).
     *
     * @return list<string>
     */
    public static function problems(InvoiceParty $buyer): array
    {
        if (! $buyer->company) {
            return [];
        }
        $problems = [];
        if ($buyer->name === '') {
            $problems[] = __('vani-einvoice::texts.buyer.company_name_required');
        }
        if ($buyer->taxCode === null || preg_match(self::TAX_CODE_PATTERN, $buyer->taxCode) !== 1) {
            $problems[] = __('vani-einvoice::texts.buyer.tax_code_invalid');
        }
        if ($buyer->address === null) {
            $problems[] = __('vani-einvoice::texts.buyer.company_address_required');
        }

        return $problems;
    }

    private static function text(mixed $value): ?string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value === '' ? null : $value;
    }
}
