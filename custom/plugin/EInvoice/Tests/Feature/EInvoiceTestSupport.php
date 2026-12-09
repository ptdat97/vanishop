<?php

declare(strict_types=1);

namespace Plugin\EInvoice\Tests\Feature;

use Plugin\EInvoice\Contracts\Data\InvoiceDraft;
use Plugin\EInvoice\Contracts\Data\IssuedInvoice;
use Plugin\EInvoice\Contracts\EInvoiceProvider;
use Plugin\EInvoice\Contracts\EInvoiceRejected;

/**
 * Nhà cung cấp giả cho test: phát hành idempotent theo reference; `$failures` = lỗi lần lượt ném trước khi thành công.
 */
final class FakeEInvoiceProvider implements EInvoiceProvider
{
    /** @var list<EInvoiceRejected> */
    public static array $failures = [];

    /** @var array<string, IssuedInvoice> */
    public static array $issued = [];

    /** @var list<InvoiceDraft> */
    public static array $drafts = [];

    public static function reset(): void
    {
        self::$failures = [];
        self::$issued = [];
        self::$drafts = [];
    }

    public function code(): string
    {
        return 'fake';
    }

    public function label(): string
    {
        return 'Fake';
    }

    public function automatic(): bool
    {
        return true;
    }

    public function issue(InvoiceDraft $draft): IssuedInvoice
    {
        return $this->send($draft);
    }

    public function adjust(IssuedInvoice $original, InvoiceDraft $adjustment): IssuedInvoice
    {
        return $this->send($adjustment);
    }

    public function replace(IssuedInvoice $original, InvoiceDraft $replacement): IssuedInvoice
    {
        return $this->send($replacement);
    }

    public function cancel(IssuedInvoice $invoice, string $reason): void {}

    private function send(InvoiceDraft $draft): IssuedInvoice
    {
        if (self::$failures !== []) {
            throw array_shift(self::$failures);
        }
        self::$drafts[] = $draft;

        return self::$issued[$draft->reference] ??= new IssuedInvoice('fake', str_pad((string) (count(self::$issued) + 1), 7, '0', STR_PAD_LEFT), '1', 'C26TAA',
            'LK'.count(self::$issued), 'https://tracuu.example/'.urlencode($draft->reference));
    }
}
