<?php

declare(strict_types=1);

namespace Plugin\EInvoice\Testing;

use Closure;
use Modules\Shared\Domain\Money\Money;
use Plugin\EInvoice\Contracts\Data\InvoiceDraft;
use Plugin\EInvoice\Contracts\Data\InvoiceLine;
use Plugin\EInvoice\Contracts\Data\InvoiceParty;
use Plugin\EInvoice\Contracts\Data\IssuedInvoice;
use Plugin\EInvoice\Contracts\EInvoiceProvider;
use Plugin\EInvoice\Contracts\EInvoiceRejected;

/**
 * Contract test cho plugin nhà cung cấp hoá đơn điện tử (gọi trong test của plugin, với API giả/sandbox):
 *
 *   EInvoiceProviderContract::define('vnpt', fn () => app(VnptProvider::class));
 *
 * Kiểm tra: mã + nhãn; nhà cung cấp tự động trả IssuedInvoice có số, đúng mã nhà cung cấp, gửi lại cùng `reference` không
 * ra số mới (idempotent), điều chỉnh/thay thế trả hoá đơn mới; không tự động thì từ chối phát hành, không thử lại.
 */
final class EInvoiceProviderContract
{
    /**
     * @param  Closure(): EInvoiceProvider  $provider
     */
    public static function define(string $label, Closure $provider): void
    {
        describe("EInvoiceProvider contract: {$label}", function () use ($provider): void {
            it('có mã và nhãn', function () use ($provider): void {
                expect($provider()->code())->toMatch('/^[a-z][a-z0-9_.-]*$/')
                    ->and(trim($provider()->label()))->not->toBe('');
            });

            it('phát hành idempotent theo reference; điều chỉnh và thay thế ra hoá đơn mới', function () use ($provider): void {
                $subject = $provider();
                if (! $subject->automatic()) {
                    try {
                        $subject->issue(EInvoiceProviderContract::draft('CT-MANUAL'));
                        expect(false)->toBeTrue('Nhà cung cấp không tự động phải từ chối phát hành.');
                    } catch (EInvoiceRejected $rejected) {
                        expect($rejected->retryable)->toBeFalse();
                    }

                    return;
                }
                $reference = 'CT-'.bin2hex(random_bytes(4));
                $issued = $subject->issue(EInvoiceProviderContract::draft($reference));
                expect($issued)->toBeInstanceOf(IssuedInvoice::class)
                    ->and($issued->provider)->toBe($subject->code())
                    ->and(trim($issued->number))->not->toBe('')
                    ->and($subject->issue(EInvoiceProviderContract::draft($reference))->number)->toBe($issued->number);

                $adjusted = $subject->adjust($issued, EInvoiceProviderContract::draft("{$reference}-R1", InvoiceDraft::ADJUSTMENT, 100_000));
                $replaced = $subject->replace($issued, EInvoiceProviderContract::draft("{$reference}-T1", InvoiceDraft::REPLACEMENT));
                expect($adjusted->number)->not->toBe($issued->number)
                    ->and($replaced->number)->not->toBe($issued->number);
            });
        });
    }

    /** Draft mẫu: 2 áo 250.000đ (VAT 10% đã gồm), phí giao 30.000đ, người mua là công ty. */
    public static function draft(string $reference, string $kind = InvoiceDraft::ORIGINAL, ?int $goods = null): InvoiceDraft
    {
        $goods ??= 500_000;
        $lines = [new InvoiceLine('goods', 'Áo sơ mi lụa — Trắng / M', 'Cái', 2, Money::vnd(intdiv($goods, 2)), Money::vnd(0), Money::vnd($goods), 1000,
            Money::vnd($goods)->includedTax(1000), 'SM-01-W-M')];
        if ($kind !== InvoiceDraft::ADJUSTMENT) {
            $lines[] = new InvoiceLine('shipping', 'Phí vận chuyển', 'Lần', 1, Money::vnd(30_000), Money::vnd(0), Money::vnd(30_000), 1000, Money::vnd(30_000)->includedTax(1000));
        }
        $total = Money::vnd(0);
        $tax = Money::vnd(0);
        foreach ($lines as $line) {
            $total = $total->add($line->total);
            $tax = $tax->add($line->tax);
        }

        return new InvoiceDraft($reference, $kind, 'VS-CONTRACT', new InvoiceParty('Cửa hàng Mẫu', true, '0100109106', '1 Tràng Tiền, Hà Nội'),
            new InvoiceParty('Công ty TNHH Mẫu', true, '0312345678', '2 Lê Lợi, TP.HCM', 'ketoan@example.com'), $lines, 'VND', $total, $tax, date('Y-m-d'));
    }
}
