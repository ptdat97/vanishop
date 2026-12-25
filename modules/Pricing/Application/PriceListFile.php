<?php

declare(strict_types=1);

namespace Modules\Pricing\Application;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\Data\VariantData;
use Modules\Catalog\Contracts\Data\VariantOptionsText;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Pricing\Persistence\Models\Price;
use Modules\Pricing\Persistence\Models\PriceList;
use Modules\Shared\Domain\Money\Currency;
use Modules\Shared\Support\DurableCache;

/**
 * Xuất/nhập file của một bảng giá (thao tác gọn — đợt 3). File xuất cũng là mẫu nhập: sửa cột "Giá" (và "Giá gạch") rồi
 * nhập lại. Nhập: nhận ra cột theo tiêu đề (không phân biệt hoa thường/dấu): SKU, Giá (giá bán, price), Giá gạch
 * (compare_at); cột khác bị bỏ qua. Ô giá trống = giữ nguyên; 0 hợp lệ (giá 0đ).
 *
 * Nhập hai bước: xem trước (so với giá đang có, lưu tạm 30 phút theo token) → áp dụng. Dòng lỗi (SKU không có, giá sai, giá
 * gạch không lớn hơn giá) bị bỏ, các dòng khác ghi qua PriceListService::setPrices (lịch sử giá, audit).
 */
final class PriceListFile
{
    public const array HEADER = ['SKU', 'Sản phẩm', 'Tuỳ chọn', 'Giá niêm yết', 'Giá', 'Giá gạch']; // i18n-ignore: tiêu đề cột file

    private const array SKU_HEADERS = ['sku', 'ma sku', 'ma bien the'];

    private const array PRICE_HEADERS = ['gia', 'gia ban', 'gia moi', 'gia trong bang', 'price', 'amount'];

    private const array COMPARE_HEADERS = ['gia gach', 'gia goc', 'compare_at', 'compare at'];

    /** Số SKU mỗi lần ghi (giới hạn một lô của setPrices). */
    private const int CHUNK = 500;

    /** Số dòng trả về trang xem trước; tổng theo trạng thái vẫn tính trên mọi dòng. */
    private const int PREVIEW_LINES = 1000;

    private const string CACHE_PREFIX = 'pricing:price-import:';

    public function __construct(
        private readonly PriceListWorkspace $workspace,
        private readonly PriceListService $lists,
        private readonly VariantDirectory $variants,
    ) {}

    /**
     * @return list<list<string|int|null>>
     */
    public function export(PriceList $list): array
    {
        $ids = $this->workspace->variantIds($list);
        $found = $this->variants->find($ids);
        $prices = Price::query()->where('price_list_id', $list->id)->where('min_qty', 1)->whereIn('variant_id', $ids)->get()->keyBy('variant_id');
        $base = $this->workspace->baseAmounts($ids, $list->currency_code);
        $currency = Currency::of($list->currency_code);
        $cell = fn (?int $amount): string|int|null => $amount === null || $currency->exponent === 0 ? $amount : number_format($amount / 10 ** $currency->exponent, $currency->exponent, '.', '');
        $rows = [self::HEADER];
        foreach ($ids as $id) {
            $variant = $found[$id] ?? null;
            if ($variant === null) {
                continue;
            }
            $price = $prices->get($id);
            $rows[] = [$variant->sku, $variant->productName, VariantOptionsText::label($variant->options), $cell($base[$id] ?? null), $cell($price?->amount), $cell($price?->compare_at_amount)];
        }

        return $rows;
    }

    /**
     * Đọc file và so với giá đang có trong bảng; chưa ghi gì. Trả token (null khi không có giá nào đổi) và các dòng để xem
     * trước: dòng lỗi và dòng đổi lên đầu khi file dài. Một SKU nhiều dòng hợp lệ: dòng sau cùng được dùng.
     *
     * @param  list<list<string>>  $rows
     * @return array{token: string|null, file: string, lines: list<array<string, mixed>>, hidden_lines: int, summary: array<string, int>}
     */
    public function preview(PriceList $list, array $rows, string $fileName): array
    {
        $lines = $this->compare($list, $this->parse($rows, Currency::of($list->currency_code)));
        $changes = [];
        foreach ($lines as $line) {
            if (in_array($line['status'], ['change', 'new'], true)) {
                $changes[] = ['variant_id' => $line['variant_id'], 'sku' => $line['sku'], 'amount' => $line['new'], 'compare_at_amount' => $line['new_compare'], 'expected' => [$line['current'], $line['current_compare']]];
            }
        }
        $token = null;
        if ($changes !== []) {
            $token = Str::random(40);
            DurableCache::store()->put(self::CACHE_PREFIX.$token, ['list' => $list->id, 'changes' => $changes], now()->addMinutes(30));
        }

        $shown = $lines;
        if (count($shown) > self::PREVIEW_LINES) {
            $rank = fn (string $status): int => match ($status) {
                'same' => 2, 'change', 'new' => 1, default => 0
            };
            usort($shown, fn (array $a, array $b): int => [$rank($a['status']), $a['line']] <=> [$rank($b['status']), $b['line']]);
        }

        return [
            'token' => $token, 'file' => $fileName,
            'lines' => array_map(fn (array $line): array => Arr::except($line, 'variant_id'), array_slice($shown, 0, self::PREVIEW_LINES)),
            'hidden_lines' => max(0, count($lines) - self::PREVIEW_LINES),
            'summary' => array_count_values(array_column($lines, 'status')),
        ];
    }

    /**
     * Ghi các giá đã xem trước (token dùng một lần). Giá đã đổi sau khi xem trước, hoặc SKU không còn, thì bỏ qua và báo lại.
     *
     * @return array{changed: int, conflicts: list<string>, missing: list<string>}|null SKU bị bỏ qua; null khi bản xem trước đã hết hạn
     */
    public function apply(PriceList $list, string $token): ?array
    {
        $pending = DurableCache::store()->pull(self::CACHE_PREFIX.$token);
        if (! is_array($pending) || $pending['list'] !== $list->id) {
            return null;
        }

        $result = ['changed' => 0, 'conflicts' => [], 'missing' => []];
        foreach (array_chunk($pending['changes'], self::CHUNK) as $chunk) {
            $known = $this->variants->find(array_column($chunk, 'variant_id'));
            $result = DB::transaction(function () use ($list, $chunk, $known, $result): array {
                $current = $this->prices($list, array_column($chunk, 'variant_id'), lock: true);
                $updates = [];
                foreach ($chunk as $change) {
                    $price = $current->get($change['variant_id']);
                    if (! isset($known[$change['variant_id']])) {
                        $result['missing'][] = $change['sku'];
                    } elseif ([$price?->amount, $price?->compare_at_amount] !== $change['expected']) {
                        $result['conflicts'][] = $change['sku'];
                    } else {
                        $updates[] = ['variant_id' => $change['variant_id'], 'amount' => $change['amount'], 'compare_at_amount' => $change['compare_at_amount']];
                    }
                }
                $result['changed'] += $updates === [] ? 0 : $this->lists->setPrices($list, $updates);

                return $result;
            });
        }

        return $result;
    }

    /**
     * @param  list<list<string>>  $rows
     * @return list<array{line: int, sku: string, amount: int|null, compare: int|null, status: string|null}> status null = dòng hợp lệ
     */
    private function parse(array $rows, Currency $currency): array
    {
        $header = array_map(fn (string $cell): string => trim(Str::lower(Str::ascii($cell))), $rows[0] ?? []);
        $skuColumn = $this->column($header, self::SKU_HEADERS);
        $priceColumn = $this->column($header, self::PRICE_HEADERS);
        $compareColumn = $this->column($header, self::COMPARE_HEADERS);
        if ($skuColumn === null || $priceColumn === null) {
            throw ValidationException::withMessages(['file' => __('pricing::messages.import_header')]);
        }

        $parsed = [];
        $last = [];
        foreach (array_slice($rows, 1) as $index => $row) {
            $sku = trim((string) ($row[$skuColumn] ?? ''));
            $amountCell = trim((string) ($row[$priceColumn] ?? ''));
            if ($sku === '' || $amountCell === '') {
                continue;
            }
            $amount = $this->money($amountCell, $currency);
            $compareCell = $compareColumn === null ? '' : trim((string) ($row[$compareColumn] ?? ''));
            $compare = $compareCell === '' ? null : $this->money($compareCell, $currency);
            $status = match (true) {
                $amount === null || ($compareCell !== '' && $compare === null) => 'invalid',
                $compare !== null && $compare <= $amount => 'compare',
                default => null,
            };
            if ($status === null) {
                if (isset($last[$sku])) {
                    $parsed[$last[$sku]]['status'] = 'duplicate';
                }
                $last[$sku] = count($parsed);
            }
            $parsed[] = ['line' => $index + 2, 'sku' => $sku, 'amount' => $amount, 'compare' => $compare, 'status' => $status];
        }

        return $parsed;
    }

    /**
     * @param  list<array{line: int, sku: string, amount: int|null, compare: int|null, status: string|null}>  $parsed
     * @return list<array{line: int, sku: string, product: string|null, variant_id: int|null, current: int|null, new: int|null, current_compare: int|null, new_compare: int|null, status: string}>
     */
    private function compare(PriceList $list, array $parsed): array
    {
        $known = [];
        foreach (array_chunk(array_values(array_unique(array_column($parsed, 'sku'))), self::CHUNK) as $skus) {
            $known += $this->variants->findBySkus($skus);
        }
        $prices = $this->prices($list, array_values(array_map(fn (VariantData $variant): int => $variant->id, $known)));

        return array_map(function (array $row) use ($known, $prices): array {
            $variant = $known[$row['sku']] ?? null;
            $price = $variant === null ? null : $prices->get($variant->id);

            return [
                'line' => $row['line'], 'sku' => $row['sku'], 'variant_id' => $variant?->id,
                'product' => $variant === null ? null : trim($variant->productName.' · '.VariantOptionsText::label($variant->options), ' ·'),
                'current' => $price?->amount, 'new' => $row['amount'], 'current_compare' => $price?->compare_at_amount, 'new_compare' => $row['compare'],
                'status' => match (true) {
                    $row['status'] !== null => $row['status'],
                    $variant === null => 'unknown_sku',
                    $price === null => 'new',
                    $price->amount === $row['amount'] && $price->compare_at_amount === $row['compare'] => 'same',
                    default => 'change',
                },
            ];
        }, $parsed);
    }

    /**
     * Giá đang có (từ số lượng 1) của bảng theo variant id.
     *
     * @param  list<int>  $variantIds
     * @return Collection<int, Price>
     */
    private function prices(PriceList $list, array $variantIds, bool $lock = false): Collection
    {
        $found = new Collection;
        foreach (array_chunk($variantIds, self::CHUNK) as $ids) {
            $found = $found->concat(Price::query()->where('price_list_id', $list->id)->where('min_qty', 1)->whereIn('variant_id', $ids)
                ->when($lock, fn (Builder $query): Builder => $query->lockForUpdate())->get());
        }

        return $found->keyBy('variant_id');
    }

    /**
     * @param  list<string>  $header
     * @param  list<string>  $names
     */
    private function column(array $header, array $names): ?int
    {
        foreach ($header as $index => $cell) {
            if (in_array($cell, $names, true)) {
                return $index;
            }
        }

        return null;
    }

    /**
     * "199.000", "199,000 đ", "199000" → 199000. Dấu chấm/phẩy chỉ nhận làm phân cách hàng nghìn (nhóm 3 chữ số) — "199.5",
     * số âm, chữ → null (VND không có phần lẻ). Tiền tệ có phần lẻ: "19.99", "19,99", "1,234.50" → số minor unit.
     */
    private function money(string $cell, Currency $currency): ?int
    {
        if ($currency->exponent > 0) {
            return $this->fractionalMoney($cell, $currency);
        }
        $value = trim((string) preg_replace('/\s|\p{Sc}|đ|'.$currency->code.'/iu', '', $cell));
        if (preg_match('/^\d{1,13}$/', $value) !== 1 && preg_match('/^\d{1,3}([.,]\d{3})+$/', $value) !== 1) {
            return null;
        }
        $amount = (int) str_replace(['.', ','], '', $value);

        return $amount <= PriceListService::MAX_AMOUNT ? $amount : null;
    }

    private function fractionalMoney(string $cell, Currency $currency): ?int
    {
        $value = trim((string) preg_replace('/\s|\p{Sc}|'.$currency->code.'/iu', '', $cell));
        $digits = $currency->exponent;
        if (preg_match('/^(\d{1,10}|\d{1,3}(?:([.,])\d{3})+)(?:([.,])(\d{1,'.$digits.'}))?$/', $value, $match) !== 1 || (($match[2] ?? '') !== '' && ($match[2] === ($match[3] ?? '')))) {
            return null;
        }
        $amount = (int) str_replace(['.', ','], '', $match[1]) * 10 ** $digits + (int) str_pad($match[4] ?? '', $digits, '0');

        return $amount <= PriceListService::MAX_AMOUNT ? $amount : null;
    }
}
