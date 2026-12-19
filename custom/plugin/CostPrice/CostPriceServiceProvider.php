<?php

declare(strict_types=1);

namespace Plugin\CostPrice;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Catalog\Contracts\VariantUsage;
use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\PluginServiceProvider;
use Modules\Pricing\Contracts\BulkPriceMode;
use Modules\Pricing\Contracts\PriceRounding;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\SpreadsheetRows;
use Plugin\CostPrice\Database\CostPriceDemoContent;
use Plugin\CostPrice\Infrastructure\CostMarkupMode;
use Plugin\CostPrice\Infrastructure\CostPrices;
use Plugin\CostPrice\Infrastructure\CostPriceUsage;
use Plugin\CostPrice\Infrastructure\NineThousandRounding;

/**
 * Giá vốn (EP v3 X4 — tham chiếu cho `BulkPriceMode`, `PriceRounding`, hook `vani.pricing.bulk.warnings_batch`; dùng thêm cột +
 * công cụ tải file của X1 trên trang làm việc bảng giá).
 */
final class CostPriceServiceProvider extends PluginServiceProvider
{
    public const string ID = 'vani.cost-price';

    protected function pluginId(): string
    {
        return self::ID;
    }

    public function boot(): void
    {
        $this->translations($this->pluginPath('Resources/lang'), 'vani-cost-price');
        if ($this->app->runningInConsole() && ! $this->app->isProduction()) {
            $this->contribute(DemoContent::TAG, CostPriceDemoContent::class);
        }
        $this->permissions(['cost-price.manage' => 'vani-cost-price::texts.cost_price_service_provider.import_cost_prices']);
        $this->contribute(BulkPriceMode::TAG, CostMarkupMode::class);
        $this->contribute(PriceRounding::TAG, NineThousandRounding::class);
        $this->contribute(VariantUsage::TAG, CostPriceUsage::class);
        $costs = fn (): CostPrices => $this->app->make(CostPrices::class);

        // Cả tập dòng một lượt (trang làm việc, tóm tắt, xem trước, tổng quan giá): giá vốn đọc một truy vấn.
        $this->onFilter('vani.pricing.bulk.warnings_batch', function (array $warnings, array $rows) use ($costs): array {
            $known = $costs()->of(array_values(array_unique(array_map(fn (array $row): int => (int) $row['variant_id'], $rows))));
            foreach ($rows as $index => $row) {
                $cost = $known[(int) $row['variant_id']] ?? null;
                if ($cost !== null && (int) $row['amount'] < $cost) {
                    $warnings[$index] = [...$warnings[$index] ?? [], __('vani-cost-price::texts.cost_price_service_provider.below_cost')];
                }
            }

            return $warnings;
        });
        // Báo cáo lợi nhuận gộp (vani.reports, A10): giá vốn đơn vị theo SKU, một truy vấn cho cả tập.
        $this->onFilter('vani.pricing.unit_costs', fn (array $known, array $variantIds): array => $known + $costs()->of(array_values(array_map('intval', $variantIds))));
        $this->adminColumn('price_list_item', 'cost', 'vani-cost-price::texts.cost_price_service_provider.cost_price', resolve: function (array $variantIds) use ($costs): array {
            $money = $this->app->make(MoneyFormatter::class);

            return array_map(fn (int $amount): string => $money->formatAmount($amount, (string) config('vanishop.currency')), $costs()->of($variantIds));
        });
        $this->adminTool('price_list_item', 'import_cost', 'vani-cost-price::texts.cost_price_service_provider.import_cost_prices', 'cost-price.manage', handle: function (UploadedFile $file) use ($costs): string {
            $rows = SpreadsheetRows::fromUpload($file);
            $header = array_map(fn (string $cell): string => mb_strtolower(trim($cell)), $rows[0] ?? []);
            $sku = array_search('sku', $header, true);
            $cost = array_search(__('vani-cost-price::texts.cost_price_service_provider.cost_price_2'), $header, true);
            if ($sku === false || $cost === false) {
                throw ValidationException::withMessages(['file' => __('vani-cost-price::texts.cost_price_service_provider.file_needs_columns_sku_gi')]);
            }
            $values = [];
            foreach (array_slice($rows, 1) as $row) {
                $amount = self::amount((string) ($row[$cost] ?? ''));
                if (trim((string) ($row[$sku] ?? '')) !== '' && $amount !== null) {
                    $values[trim((string) $row[$sku])] = $amount;
                }
            }
            $found = $this->app->make(VariantDirectory::class)->findBySkus(array_map('strval', array_keys($values)));
            foreach ($found as $code => $variant) {
                $costs()->set($variant->id, $values[$code]);
            }

            return __('vani-cost-price::texts.cost_price_service_provider.imported_cost_prices').count($found).' SKU'.(count($values) > count($found) ? '; '.(count($values) - count($found)).__('vani-cost-price::texts.cost_price_service_provider.skus_not_found') : '.');
        }, help: 'vani-cost-price::texts.cost_price_service_provider.xlsx_csv_file_columns_sku');
    }

    /**
     * Ô giá vốn (₫): "120.000", "120,000.00", "120.000,00" → 120000. Trống hoặc số âm → null (bỏ qua dòng).
     */
    private static function amount(string $cell): ?int
    {
        $cell = trim($cell);
        if (preg_match('/^[^\d]*[-−(]/u', $cell) === 1) {
            return null;
        }
        $digits = (string) preg_replace('/\D+/', '', (string) preg_replace('/[.,]\d{1,2}$/', '', $cell));

        return $digits === '' ? null : (int) $digits;
    }
}
