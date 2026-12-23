<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Payment\Contracts\Payments;
use Modules\Payment\Contracts\Reconciliations;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\DurableCache;
use Modules\Shared\Support\MoneyFormatter;

/**
 * Đối soát bảng kê COD của hãng vận chuyển (stabilization A9): mỗi dòng (mã vận đơn, tiền thu hộ, phí) → tìm vận đơn, so số
 * tiền với COD của vận đơn. Khớp → ghi "đã khớp" vào sổ đối soát (và ghi nhận đã thu nếu khoản COD chưa được ghi — vd. shop tự
 * đánh dấu giao); lệch tiền, không có vận đơn, vận đơn chưa giao → hàng đợi "Đối soát lệch". Xem trước rồi mới ghi; nhập lại
 * cùng dòng được nhận ra (sổ đối soát idempotent theo nguồn + mã vận đơn).
 *
 * Phí hãng (L42): kiện đã khớp và kiện hoàn (đang hoàn/đã hoàn, thu hộ 0đ — chỉ ghi phí, không vào hàng lệch) ghi phí lần
 * đầu; phí khác số đã ghi chỉ ghi đè khi nhân viên chọn lúc áp dụng (CarrierFees::adjust, có nhật ký). Cột của file nhận theo
 * tên tiêu đề; nhân viên chọn lại cột ở trang xem trước, lựa chọn được nhớ theo bộ tiêu đề (mẫu bảng kê của từng hãng).
 */
final class CodStatement
{
    public const string SOURCE = 'cod_statement';

    /** Cột đã chọn theo bộ tiêu đề file (`core`): chữ ký tiêu đề → {tracking, amount, fee}. */
    public const string COLUMNS_SETTING = 'fulfillment.cod_statement_columns';

    private const int REMEMBERED_TEMPLATES = 50;

    /** Dòng chỉ hiện ở xem trước, không ghi gì. */
    private const array SKIPPED = ['already', 'duplicate', 'invalid', 'header_missing', 'ambiguous', 'returned_no_fee'];

    /** Kiện hoàn: hãng báo thu hộ 0đ, chỉ còn phí (gồm phí hoàn). */
    private const array RETURN_STATUSES = ['returning', 'returned'];

    private const string CACHE_PREFIX = 'payment:cod-statement:';

    private const array TRACKING_HEADERS = ['ma van don', 'van don', 'ma vd', 'tracking', 'tracking number', 'ma don hang hang van chuyen', 'ma don hvc', 'label', 'ma label'];

    private const array AMOUNT_HEADERS = ['tien thu ho', 'thu ho', 'cod', 'tien cod', 'so tien thu ho', 'so tien cod', 'amount', 'cod amount'];

    private const array FEE_HEADERS = ['phi', 'phi van chuyen', 'phi ship', 'cuoc', 'cuoc phi', 'phi giao hang', 'tong phi', 'fee'];

    public function __construct(
        private readonly Payments $payments,
        private readonly Reconciliations $ledger,
        private readonly AuditLogger $audit,
        private readonly CarrierFees $fees,
        private readonly Settings $settings,
        private readonly MoneyFormatter $money,
    ) {}

    /**
     * Phân loại file vừa tải. Cột: `$columns` (nhân viên chọn) → cột đã nhớ cho bộ tiêu đề này → nhận theo tên tiêu đề.
     *
     * @param  list<list<string>>  $rows
     * @param  array{tracking: int|null, amount: int|null, fee: int|null}|null  $columns
     * @return array{token: string|null, writable: bool, file: string, columns: array{headers: list<string>, tracking: int|null, amount: int|null, fee: int|null, remembered: bool}, lines: list<array<string, mixed>>, summary: array<string, int>, total: int, fee_conflicts: int}
     */
    public function preview(array $rows, string $fileName, ?array $columns = null, ?string $token = null): array
    {
        $headers = array_map(fn (mixed $cell): string => trim((string) $cell), $rows[0] ?? []);
        $remembered = $this->remembered($headers);
        $columns = $this->validColumns($columns ?? $remembered ?? $this->detect($headers), count($headers));
        $lines = $this->classify($rows, $columns);
        $summary = array_count_values(array_column($lines, 'status'));
        if ($token === null && $headers !== []) {
            $token = Str::random(40);
        }
        if ($token !== null) {
            DurableCache::store()->put(self::CACHE_PREFIX.$token, ['file' => $fileName, 'rows' => $rows, 'columns' => $columns], now()->addMinutes(30));
        }

        return [
            'token' => $token, 'writable' => array_diff(array_keys($summary), self::SKIPPED) !== [], 'file' => $fileName,
            'columns' => ['headers' => $headers, ...$columns, 'remembered' => $remembered !== null && $remembered === $columns],
            'lines' => $lines, 'summary' => $summary,
            'total' => array_sum(array_map(fn (array $line): int => (int) $line['amount'], array_filter($lines, fn (array $line): bool => $line['status'] === 'matched'))),
            'fee_conflicts' => count(array_filter($lines, fn (array $line): bool => $line['fee_state'] === 'conflict')),
        ];
    }

    /**
     * Xem lại file đã tải với cột nhân viên chọn. null = bản xem trước hết hạn.
     *
     * @param  array{tracking: int|null, amount: int|null, fee: int|null}  $columns
     * @return array<string, mixed>|null như {@see self::preview()}
     */
    public function remap(string $token, array $columns): ?array
    {
        $pending = DurableCache::store()->get(self::CACHE_PREFIX.$token);

        return is_array($pending) && isset($pending['rows'])
            ? $this->preview($pending['rows'], (string) ($pending['file'] ?? ''), $columns, $token)
            : null;
    }

    /**
     * Ghi file đã xem trước và chỉ xoá token khi áp dụng xong. Lần thử lại bỏ qua các dòng đã ghi. `$overwriteFees`: dòng
     * có phí khác số đã ghi được ghi đè theo bảng kê (nhật ký `fulfillment.carrier_fee_adjusted`). Cột đã dùng được nhớ cho
     * bộ tiêu đề của file.
     *
     * @return array{matched: int, mismatched: int, skipped: int, fees: int}|null null = token hết hạn
     */
    public function apply(string $token, bool $overwriteFees = false): ?array
    {
        $cacheKey = self::CACHE_PREFIX.$token;
        $pending = DurableCache::store()->get($cacheKey);
        if (! is_array($pending) || ! isset($pending['rows'])) {
            return null;
        }
        $headers = array_map(fn (mixed $cell): string => trim((string) $cell), $pending['rows'][0] ?? []);
        $columns = $this->validColumns($pending['columns'] ?? $this->detect($headers), count($headers));
        $result = ['matched' => 0, 'mismatched' => 0, 'skipped' => 0, 'fees' => 0];
        foreach ($this->classify($pending['rows'], $columns) as $line) {
            if (in_array($line['status'], self::SKIPPED, true)) {
                $result['skipped']++;

                continue;
            }
            [$recorded, $feeRecorded] = DB::transaction(function () use ($line, $overwriteFees, $pending): array {
                $feeRecorded = match ($line['fee_state']) {
                    'new' => $this->fees->record((int) $line['shipment_id'], (int) $line['fee']),
                    'conflict' => $overwriteFees && $this->fees->adjust((int) $line['shipment_id'], (int) $line['fee'], __('fulfillment::texts.cod_statement.fee_from_statement', ['file' => (string) ($pending['file'] ?? '')]), self::SOURCE),
                    default => false,
                };
                if (! in_array($line['status'], ['matched', 'amount_mismatch', 'not_found', 'not_delivered'], true)) {
                    return [false, $feeRecorded];
                }
                $matched = $line['status'] === 'matched';
                $note = $this->note($line);
                $recorded = $this->ledger->record(self::SOURCE, $line['tracking'], $matched, $line['order_id'], null, $line['expected'], $line['amount'], $note);
                if ($matched) {
                    $recorded = $recorded || $this->ledger->matchOpen(self::SOURCE, $line['tracking'], (int) $line['order_id'], (int) $line['expected'], (int) $line['amount'], $note);
                    if ($recorded) {
                        $this->payments->collectCod((int) $line['order_id'], (int) $line['amount'], "shipment:{$line['shipment_id']}", (int) $line['expected']);
                    }
                }

                return [$recorded, $feeRecorded];
            });
            if ($recorded) {
                $result[$line['status'] === 'matched' ? 'matched' : 'mismatched']++;
            }
            if ($feeRecorded) {
                $result['fees']++;
            }
            if (! $recorded && ! $feeRecorded) {
                $result['skipped']++;
            }
        }
        $this->remember($headers, $columns);
        $this->audit->record('payment.cod_statement.imported', 'reconciliation', null, ['file' => (string) ($pending['file'] ?? ''), 'overwrite_fees' => $overwriteFees, ...$result]);
        DurableCache::store()->forget($cacheKey);

        return $result;
    }

    /**
     * @param  list<list<string>>  $rows
     * @param  array{tracking: int|null, amount: int|null, fee: int|null}  $columns
     * @return list<array{line: int, tracking: string, amount: int|null, fee: int|null, expected: int|null, existing_fee: int|null, fee_state: string|null, order_id: int|null, shipment_id: int|null, status: string}>
     */
    private function classify(array $rows, array $columns): array
    {
        ['tracking' => $tracking, 'amount' => $amount, 'fee' => $fee] = $columns;
        if ($tracking === null || $amount === null) {
            return [['line' => 1, 'tracking' => '', 'amount' => null, 'fee' => null, 'expected' => null, 'existing_fee' => null, 'fee_state' => null, 'order_id' => null, 'shipment_id' => null, 'status' => 'header_missing']];
        }

        $parsed = [];
        foreach (array_slice($rows, 1) as $index => $row) {
            $code = mb_strtoupper(trim((string) ($row[$tracking] ?? '')));
            if ($code !== '') {
                $parsed[] = ['line' => $index + 2, 'tracking' => $code, 'amount' => self::parseMoney((string) ($row[$amount] ?? '')), 'fee' => $fee === null ? null : self::parseMoney((string) ($row[$fee] ?? ''))];
            }
        }
        $shipments = $this->shipments(array_column($parsed, 'tracking'));
        $recorded = $this->ledger->statuses(self::SOURCE, array_column($parsed, 'tracking'));
        $seen = [];
        $lines = [];
        foreach ($parsed as $row) {
            $candidates = $shipments[$row['tracking']] ?? [];
            $active = array_filter($candidates, fn (array $candidate): bool => $candidate['status'] !== ShipmentStatus::Cancelled->value);
            $shipment = count($active) > 1 ? null : (array_values($active)[0] ?? $candidates[0] ?? null);
            $existingFee = $shipment['actual_carrier_fee'] ?? null;
            $status = match (true) {
                $row['amount'] === null => 'invalid',
                count($active) > 1 => 'ambiguous',
                $shipment === null => 'not_found',
                in_array($shipment['status'], self::RETURN_STATUSES, true) && $row['amount'] === 0 => 'returned',
                $shipment['status'] !== 'delivered' => 'not_delivered',
                $row['amount'] !== $shipment['cod_amount'] => 'amount_mismatch',
                default => 'matched',
            };
            // Phí ghi cho kiện đã giao khớp tiền hoặc kiện hoàn; kiện lệch/chưa giao chưa chắc là kiện của mình → chỉ ghi chú.
            $feeState = match (true) {
                ! in_array($status, ['matched', 'returned'], true) || $row['fee'] === null => null,
                $existingFee === null => 'new',
                $existingFee !== $row['fee'] => 'conflict',
                default => 'same',
            };
            $previous = $recorded[$row['tracking']] ?? null;
            if (isset($seen[$row['tracking']])) {
                [$status, $feeState] = ['duplicate', null];
            } elseif ($previous !== null && ! in_array($status, ['invalid', 'ambiguous'], true) && ($previous !== 'mismatch' || ! in_array($status, ['matched', 'returned'], true))) {
                $status = match ($feeState) {
                    'new' => 'fee_only',
                    'conflict' => 'fee_conflict',
                    default => 'already',
                };
            } elseif ($status === 'returned' && ! in_array($feeState, ['new', 'conflict'], true)) {
                $status = 'returned_no_fee';
            }
            $seen[$row['tracking']] = true;
            $lines[] = [...$row, 'expected' => $shipment['cod_amount'] ?? null, 'existing_fee' => $existingFee, 'fee_state' => $feeState,
                'order_id' => $shipment['order_id'] ?? null, 'shipment_id' => $shipment['id'] ?? null, 'status' => $status];
        }

        return $lines;
    }

    /**
     * Các vận đơn theo mã (khoá viết hoa).
     *
     * @param  list<string>  $trackingNumbers
     * @return array<string, list<array{id: int, order_id: int, status: string, cod_amount: int, actual_carrier_fee: int|null}>>
     */
    private function shipments(array $trackingNumbers): array
    {
        $result = [];
        foreach (array_chunk(array_values(array_unique($trackingNumbers)), 500) as $chunk) {
            foreach (Shipment::query()->whereIn('tracking_number', $chunk)->orderBy('id')->get(['id', 'order_id', 'status', 'cod_amount', 'tracking_number', 'actual_carrier_fee']) as $shipment) {
                $key = mb_strtoupper((string) $shipment->tracking_number);
                $result[$key][] = ['id' => $shipment->id, 'order_id' => $shipment->order_id, 'status' => $shipment->status->value, 'cod_amount' => $shipment->cod_amount, 'actual_carrier_fee' => $shipment->actual_carrier_fee];
            }
        }

        return $result;
    }

    /**
     * @param  array{amount: int|null, fee: int|null, expected: int|null, status: string}  $line
     */
    private function note(array $line): string
    {
        $fee = $line['fee'] === null ? '' : __('fulfillment::texts.cod_statement.carrier_fee_fee', ['fee' => $this->money->format(Money::vnd($line['fee']))]);

        return match ($line['status']) {
            'matched' => __('fulfillment::texts.cod_statement.matched_cod_statement').$fee,
            'amount_mismatch' => __('fulfillment::texts.cod_statement.carrier_recorded_cod_amount_shipment', ['amount' => $this->money->format(Money::vnd((int) $line['amount'])), 'expected' => $this->money->format(Money::vnd((int) $line['expected']))]).$fee,
            'not_delivered' => __('fulfillment::texts.cod_statement.statement_but_shipment_not_delivered').$fee,
            'not_found' => __('fulfillment::texts.cod_statement.shipment_does_not_exist_system').$fee,
            default => $line['status'],
        };
    }

    /**
     * "199.000", "199,000 đ", "199000", "0" → số nguyên VND; chữ/số âm → null.
     */
    private static function parseMoney(string $cell): ?int
    {
        $value = preg_replace('/\s|đ|₫|vnd/iu', '', $cell) ?? '';
        if (preg_match('/^\d{1,3}([.,]\d{3})+$/', $value) === 1) {
            $value = str_replace(['.', ','], '', $value);
        }

        if (! ctype_digit($value)) {
            return null;
        }
        $amount = filter_var(ltrim($value, '0') ?: '0', FILTER_VALIDATE_INT);

        return $amount === false ? null : $amount;
    }

    /**
     * Nhận cột theo tên tiêu đề (bỏ dấu, chữ thường).
     *
     * @param  list<string>  $headers
     * @return array{tracking: int|null, amount: int|null, fee: int|null}
     */
    private function detect(array $headers): array
    {
        $normalized = array_map(fn (string $cell): string => trim(Str::lower(Str::ascii($cell))), $headers);
        $find = function (array $names) use ($normalized): ?int {
            foreach ($normalized as $index => $cell) {
                if (in_array($cell, $names, true)) {
                    return $index;
                }
            }

            return null;
        };

        return ['tracking' => $find(self::TRACKING_HEADERS), 'amount' => $find(self::AMOUNT_HEADERS), 'fee' => $find(self::FEE_HEADERS)];
    }

    /**
     * @param  array<string, mixed>  $columns
     * @return array{tracking: int|null, amount: int|null, fee: int|null}
     */
    private function validColumns(array $columns, int $count): array
    {
        $pick = fn (mixed $index): ?int => is_int($index) && $index >= 0 && $index < $count ? $index : null;

        return ['tracking' => $pick($columns['tracking'] ?? null), 'amount' => $pick($columns['amount'] ?? null), 'fee' => $pick($columns['fee'] ?? null)];
    }

    /**
     * @param  list<string>  $headers
     * @return array{tracking: int|null, amount: int|null, fee: int|null}|null
     */
    private function remembered(array $headers): ?array
    {
        $saved = $this->settings->get('core', self::COLUMNS_SETTING, []);
        $columns = is_array($saved) ? ($saved[self::signature($headers)] ?? null) : null;

        return is_array($columns) ? $this->validColumns($columns, count($headers)) : null;
    }

    /**
     * Nhớ cột cho bộ tiêu đề khi khác cách nhận theo tên (mẫu bảng kê riêng của hãng); giữ tối đa 50 mẫu gần nhất.
     *
     * @param  list<string>  $headers
     * @param  array{tracking: int|null, amount: int|null, fee: int|null}  $columns
     */
    private function remember(array $headers, array $columns): void
    {
        if ($headers === []) {
            return;
        }
        $saved = $this->settings->get('core', self::COLUMNS_SETTING, []);
        $saved = is_array($saved) ? $saved : [];
        $signature = self::signature($headers);
        $isDetected = $columns === $this->detect($headers);
        if (($isDetected && ! isset($saved[$signature])) || ($saved[$signature] ?? null) === $columns) {
            return;
        }
        unset($saved[$signature]);
        if (! $isDetected) {
            $saved[$signature] = $columns;
        }
        $this->settings->set('core', self::COLUMNS_SETTING, array_slice($saved, -self::REMEMBERED_TEMPLATES, null, true));
    }

    /**
     * @param  list<string>  $headers
     */
    private static function signature(array $headers): string
    {
        return sha1(implode('|', array_map(fn (string $cell): string => trim(Str::lower(Str::ascii($cell))), $headers)));
    }
}
