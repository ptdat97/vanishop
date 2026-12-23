<?php

declare(strict_types=1);

namespace Plugin\BankStatement\Infrastructure;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Payment\Contracts\Payments;
use Modules\Payment\Contracts\Reconciliations;
use Modules\Shared\Domain\BusinessRuleViolation;
use Plugin\BankStatement\BankStatementServiceProvider;

/**
 * Khớp sao kê với đơn chuyển khoản (EP v3 X5): nội dung chuyển khoản chứa số đơn (cửa hàng hướng dẫn "nội dung = số đơn")
 * + số tiền đúng bằng khoản chờ → xác nhận đã nhận tiền (`Payments::confirmManually`). Thiếu/thừa tiền, không thấy số đơn,
 * đơn không chờ chuyển khoản, cổng không cho xác nhận tay → dòng lệch trong `Reconciliations`. Chỉ đọc tiền vào: dòng ghi
 * nợ (số âm) bị bỏ qua. Idempotent theo mã giao dịch ngân hàng.
 */
final class StatementMatcher
{
    private const array REFERENCE_HEADERS = ['ma gd', 'ma giao dich', 'so tham chieu', 'reference'];

    private const array AMOUNT_HEADERS = ['so tien', 'so tien ghi co', 'amount', 'credit'];

    private const array CONTENT_HEADERS = ['noi dung', 'dien giai', 'mo ta', 'description'];

    public function __construct(private readonly OrderReader $orders, private readonly Payments $payments, private readonly Reconciliations $ledger) {}

    /**
     * @param  list<list<string>>  $rows
     * @return array{confirmed: int, mismatched: int, duplicate: int}
     */
    public function import(array $rows): array
    {
        $header = array_map(fn (string $cell): string => trim(Str::lower(Str::ascii($cell))), $rows[0] ?? []);
        $column = fn (array $names): ?int => ($index = array_search(true, array_map(fn (string $cell): bool => in_array($cell, $names, true), $header), true)) === false ? null : $index;
        [$ref, $amount, $content] = [$column(self::REFERENCE_HEADERS), $column(self::AMOUNT_HEADERS), $column(self::CONTENT_HEADERS)];
        if ($ref === null || $amount === null || $content === null) {
            throw ValidationException::withMessages(['file' => __('vani-bank-statement::texts.statement_matcher.statement_needs_columns_m_gd')]);
        }

        $result = ['confirmed' => 0, 'mismatched' => 0, 'duplicate' => 0];
        foreach (array_slice($rows, 1) as $row) {
            $reference = trim((string) ($row[$ref] ?? ''));
            $paid = self::credit((string) ($row[$amount] ?? ''));
            if ($reference === '' || $paid === null || $paid <= 0) {
                continue;
            }
            $outcome = $this->match($reference, $paid, (string) ($row[$content] ?? ''));
            $result[$outcome]++;
        }

        return $result;
    }

    /**
     * @return 'confirmed'|'mismatched'|'duplicate'
     */
    private function match(string $reference, int $paid, string $content): string
    {
        $order = null;
        foreach (self::orderNumbers($content) as $number) {
            $order ??= $this->orders->findByNumber($number);
        }
        $payment = $order === null ? null : $this->payments->latestForOrder($order->id);
        $paymentId = $payment === null ? null : $this->payments->paymentId($payment->publicId);
        $record = fn (bool $matched, ?string $note) => $this->ledger->record(BankStatementServiceProvider::ID, $reference, $matched, $order?->id, $paymentId, $payment?->amount, $paid, $note);

        if ($payment === null || $paymentId === null) {
            return $record(false, __('vani-bank-statement::texts.statement_matcher.no_order_number_found_description').mb_substr($content, 0, 120)) ? 'mismatched' : 'duplicate';
        }
        if (! in_array($payment->status, ['pending', 'failed', 'expired'], true) || $payment->amount !== $paid) {
            $note = $payment->amount !== $paid ? __('vani-bank-statement::texts.statement_matcher.order_number_amount_does_not', ['number' => $order->number]) : __('vani-bank-statement::texts.statement_matcher.order_number_not_awaiting_bank', ['number' => $order->number, 'status' => $payment->status]);

            return $record(false, $note) ? 'mismatched' : 'duplicate';
        }

        try {
            $confirmed = DB::transaction(function () use ($record, $order, $paymentId, $reference): bool {
                if (! $record(true, __('vani-bank-statement::texts.statement_matcher.order_number', ['number' => $order->number]))) {
                    return false;
                }
                $this->payments->confirmManually($paymentId, __('vani-bank-statement::texts.statement_matcher.bank_statement_reference', ['reference' => $reference]));

                return true;
            });
        } catch (BusinessRuleViolation $rejected) {
            $note = __('vani-bank-statement::texts.statement_matcher.order_number_cannot_confirm', ['number' => $order->number, 'reason' => $rejected->getMessage()]);

            return $record(false, $note) ? 'mismatched' : 'duplicate';
        }

        return $confirmed ? 'confirmed' : 'duplicate';
    }

    /**
     * Số đơn có thể có trong nội dung. Ngân hàng hay bỏ dấu gạch hoặc thay bằng khoảng trắng: "VN2612-000053" thành
     * "VN2612000053", "VN2612 000053"; tiền tố cửa hàng cũng có thể có gạch ("VS-2612-000053").
     *
     * @return list<string>
     */
    private static function orderNumbers(string $content): array
    {
        preg_match_all('/[A-Z0-9]+-\d{4,}/i', $content, $exact);
        $numbers = $exact[0];
        preg_match_all('/(?<![A-Z0-9])([A-Z0-9-]{0,10}?)[-._ ]?(\d{4})[-._ ]?(\d{6})(?!\d)/i', $content, $loose, PREG_SET_ORDER);
        foreach ($loose as [, $prefix, $period, $sequence]) {
            $prefix = rtrim($prefix, '-');
            $number = "{$period}-{$sequence}";
            array_push($numbers, $prefix.$number, "{$prefix}-{$number}", $number);
        }

        return array_values(array_unique($numbers));
    }

    /**
     * Số tiền ghi có (₫): "330.000", "330,000.00", "330.000,00" → 330000. Ghi nợ ("-330.000", "(330.000)") → null.
     */
    private static function credit(string $cell): ?int
    {
        $cell = trim($cell);
        if (preg_match('/^[^\d]*[-−(]/u', $cell) === 1) {
            return null;
        }

        return (int) preg_replace('/\D+/', '', (string) preg_replace('/[.,]\d{1,2}$/', '', $cell));
    }
}
