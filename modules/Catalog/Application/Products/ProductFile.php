<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Products;

use Closure;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Modules\Catalog\Application\Search\ProductListingProjector;
use Modules\Catalog\Application\Taxonomy\OptionTypeService;
use Modules\Catalog\Application\Taxonomy\TaxonomyService;
use Modules\Catalog\Contracts\VariantFieldProvider;
use Modules\Catalog\Domain\ProductStatus;
use Modules\Catalog\Events\ProductUpdated;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\OptionType;
use Modules\Catalog\Persistence\Models\OptionValue;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\Variant;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Extension\Contracts\Extensions;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Markets;
use Modules\Shared\Support\BulkRun;
use Modules\Shared\Support\Countries;
use Modules\Shared\Support\DurableCache;
use Modules\Shared\Support\StoreLocale;

/**
 * Nhập/xuất sản phẩm bằng file (stabilization A4) — mỗi SKU một dòng, dòng cùng "Mã sản phẩm" là một sản phẩm. File xuất ra là
 * mẫu để nhập lại. Nhập: xem trước (chưa ghi gì, file giữ 30 phút theo token) → áp dụng; ô trống = giữ nguyên. Sản phẩm mới
 * là bản nháp nếu không ghi trạng thái. Thương hiệu, giá trị tuỳ chọn chưa có thì tạo; danh mục, loại tuỳ chọn phải có sẵn.
 * Cột theo SKU của module/plugin khác (giá niêm yết, giá gạch, giá vốn…) lấy từ `VariantFieldProvider` — mỗi trường một cột,
 * chỉ khi người dùng có quyền sửa trường đó. Món của set (ADR-059) ghi sau cùng, khi mọi SKU trong file đã có ({@see ProductFileSets}). Mọi ghi đi qua ProductService/ProductOptions (audit, event, hook như form).
 */
final class ProductFile
{
    public const int MAX_AXES = 3;

    private const string CACHE_PREFIX = 'catalog:product-import:';

    /** Tối đa số dòng của file nhập (xuất 10.000 sản phẩm × 5 SKU vẫn nhập lại được). */
    public const int MAX_ROWS = 60_000;

    /** Tới mức này (sản phẩm ghi được) áp dụng ngay trong request; lớn hơn chạy nền theo lô (BulkRun). */
    public const int SYNC_PRODUCTS = 200;

    /** Số sản phẩm mỗi lô chạy nền. */
    public const int CHUNK_PRODUCTS = 100;

    /** Bộ đếm kết quả của lượt nhập chạy nền. */
    public const array RUN_COUNTERS = ['created', 'updated', 'failed_rows'];

    /** Cột của Catalog: khoá => [tiêu đề khi xuất, các tiêu đề nhận khi nhập (đã bỏ dấu, chữ thường)]. */
    private const array COLUMNS = [
        'code' => ['Mã sản phẩm', ['ma san pham', 'ma', 'product code', 'product_code']], // i18n-ignore: tiêu đề cột file (định dạng file)
        'name' => ['Tên sản phẩm', ['ten san pham', 'ten', 'name']], // i18n-ignore: tiêu đề cột file (định dạng file)
        'status' => ['Trạng thái', ['trang thai', 'status']], // i18n-ignore: tiêu đề cột file (định dạng file)
        'brand' => ['Thương hiệu', ['thuong hieu', 'brand']], // i18n-ignore: tiêu đề cột file (định dạng file)
        'categories' => ['Danh mục (mã, cách nhau bằng |)', ['danh muc (ma, cach nhau bang |)', 'danh muc', 'categories', 'category']], // i18n-ignore: tiêu đề cột file (định dạng file)
        'description' => ['Mô tả', ['mo ta', 'description']], // i18n-ignore: tiêu đề cột file (định dạng file)
        'hs_code' => ['Mã HS', ['ma hs', 'hs code', 'hs_code']], // i18n-ignore: tiêu đề cột file (định dạng file)
        'origin_country' => ['Nước xuất xứ (mã 2 chữ)', ['nuoc xuat xu (ma 2 chu)', 'nuoc xuat xu', 'xuat xu', 'country of origin', 'origin country', 'origin_country']], // i18n-ignore: tiêu đề cột file (định dạng file)
        'customs_description' => ['Mô tả hải quan (tiếng Anh)', ['mo ta hai quan (tieng anh)', 'mo ta hai quan', 'customs description', 'customs_description']], // i18n-ignore: tiêu đề cột file (định dạng file)
        'option1' => ['Tuỳ chọn 1', ['tuy chon 1', 'option 1']], // i18n-ignore: tiêu đề cột file (định dạng file)
        'value1' => ['Giá trị 1', ['gia tri 1', 'value 1']], // i18n-ignore: tiêu đề cột file (định dạng file)
        'option2' => ['Tuỳ chọn 2', ['tuy chon 2', 'option 2']], // i18n-ignore: tiêu đề cột file (định dạng file)
        'value2' => ['Giá trị 2', ['gia tri 2', 'value 2']], // i18n-ignore: tiêu đề cột file (định dạng file)
        'option3' => ['Tuỳ chọn 3', ['tuy chon 3', 'option 3']], // i18n-ignore: tiêu đề cột file (định dạng file)
        'value3' => ['Giá trị 3', ['gia tri 3', 'value 3']], // i18n-ignore: tiêu đề cột file (định dạng file)
        'sku' => ['SKU', ['sku', 'ma sku']],
        'barcode' => ['Barcode', ['barcode', 'ma vach']],
        'weight' => ['Khối lượng (g)', ['khoi luong (g)', 'khoi luong', 'weight', 'weight (g)']], // i18n-ignore: tiêu đề cột file (định dạng file)
        'set' => ['Món trong set (SKU x số lượng, cách nhau bằng |)', ['mon trong set (sku x so luong, cach nhau bang |)', 'mon trong set', 'set items']], // i18n-ignore: tiêu đề cột file (định dạng file)
        'set_discount' => ['Giảm giá set (%)', ['giam gia set (%)', 'giam gia set', 'set discount (%)', 'set discount']], // i18n-ignore: tiêu đề cột file (định dạng file)
    ];

    /** Cột hải quan (theo sản phẩm, lấy ở dòng đầu): cột file => ô của {@see ProductCustoms}. File xuất chỉ có khi cửa hàng bán bằng tiền tệ thứ hai. */
    private const array CUSTOMS = ['hs_code' => 'hs_code', 'origin_country' => 'origin_country', 'customs_description' => 'description'];

    /** Tra SKU món của set khi lập kế hoạch: có trong DB hoặc trong file · chưa kiểm (lô chạy nền, món có thể ở lô khác) · chỉ trong DB. */
    private const string SETS_IN_FILE = 'file';

    private const string SETS_LATER = 'later';

    private const string SETS_IN_DATABASE = 'database';

    /** @var array{products?: array<string, Product>, sku_owners?: array<string, int>, barcodes?: array<string, list<int>>, set_items?: array<string, array{id: int, product_id: int}>, field_values?: array<int, array<string, array<string, scalar|null>>>, lookups?: array<string, mixed>} */
    private array $memo = [];

    public function __construct(
        private readonly ProductService $products,
        private readonly ProductOptions $options,
        private readonly OptionTypeService $optionTypes,
        private readonly TaxonomyService $taxonomy,
        private readonly Extensions $extensions,
        private readonly AuditLogger $audit,
        private readonly ProductListingProjector $listing,
        private readonly ProductFileSets $sets,
        private readonly Markets $markets,
    ) {}

    /**
     * File xuất: tiêu đề + mỗi SKU một dòng (sản phẩm chưa có SKU: một dòng không SKU).
     *
     * @param  list<int>|null  $productIds  null = mọi sản phẩm
     * @return list<list<string|int|null>>
     */
    public function export(?array $productIds = null): array
    {
        $fields = $this->fieldColumns();
        $customs = count($this->markets->currencies()) > 1;
        // Nước xuất xứ luôn có (nhãn hàng hoá); mã HS và mô tả hải quan chỉ khi bán ra nước ngoài.
        $columns = $customs ? self::COLUMNS : array_diff_key(self::COLUMNS, ['hs_code' => true, 'customs_description' => true]);
        $rows = [[...array_map(fn (array $column): string => $column[0], array_values($columns)), ...array_column($fields, 'header')]];
        $statusLabels = (array) __('catalog::labels.product_status');

        Product::query()->withoutGlobalScopes()->with(['translations', 'brand.translations', 'categories', 'options', ...VariantOptions::relations('variants.')])
            ->when($productIds !== null, fn (Builder $query) => $query->whereKey($productIds))
            ->orderBy('product_code')
            ->chunk(200, function (Collection $products) use (&$rows, $fields, $statusLabels, $customs): void {
                $types = OptionType::query()->with('translations')->get()->keyBy('id');
                // Cột của module/plugin: một lần cho cả lô (không N+1 theo sản phẩm).
                $variantIds = $products->flatMap(fn (Product $product) => $product->variants->pluck('id'))->map(fn (mixed $id): int => (int) $id)->all();
                $values = $this->fieldValues($fields, 0, $variantIds);
                $sets = $this->sets->export($variantIds);
                foreach ($products as $product) {
                    /** @var Product $product */
                    $variants = $product->variants->sortBy(fn (Variant $variant): string => VariantOptions::sortKey($variant))->values();
                    $base = [
                        $product->product_code, $product->translate('name'), $statusLabels[$product->status->value] ?? $product->status->value, $product->brand?->name,
                        $product->categories->pluck('slug')->implode(' | '), $product->translate('description'),
                        ...($customs ? [$product->hs_code, $product->origin_country, $product->customs_description] : [$product->origin_country]),
                    ];
                    foreach ($variants->isEmpty() ? [null] : $variants as $variant) {
                        $options = [];
                        $ordered = $variant === null ? [] : VariantOptions::ordered($variant);
                        foreach (range(0, self::MAX_AXES - 1) as $index) {
                            $value = $ordered[$index] ?? null;
                            $options[] = $value === null ? null : $types->get($value->option_type_id)?->translate('name') ?? $types->get($value->option_type_id)?->code;
                            $options[] = $value?->label();
                        }
                        $extra = array_map(fn (array $field): mixed => $variant === null ? null : ($values[$variant->id][$field['provider']][$field['field']->key] ?? null), $fields);
                        $rows[] = [...$base, ...$options, $variant?->sku, $variant?->barcode, $variant?->weight_gram, ...($sets[$variant->id ?? 0] ?? [null, null]), ...$extra];
                    }
                }
            });

        return $rows;
    }

    /**
     * Đọc file, lập kế hoạch (chưa ghi). Có ít nhất một sản phẩm ghi được → token để áp dụng.
     *
     * @param  list<list<string>>  $rows
     * @return array{token: string|null, file: string, products: list<array<string, mixed>>, summary: array{create: int, update: int, error: int}}
     */
    public function preview(array $rows, string $fileName): array
    {
        $plans = $this->plan($rows);
        $summary = ['create' => 0, 'update' => 0, 'error' => 0];
        foreach ($plans as $plan) {
            $summary[$plan['errors'] === [] ? $plan['action'] : 'error']++;
        }
        $token = null;
        if ($summary['create'] + $summary['update'] > 0) {
            $token = Str::random(40);
            DurableCache::store()->put(self::CACHE_PREFIX.$token, ['file' => $fileName, 'rows' => $rows], now()->addMinutes(30));
        }

        return [
            'token' => $token,
            'file' => $fileName,
            // File lớn: gửi tối đa 1.000 sản phẩm cho trang xem trước, sản phẩm lỗi trước (summary vẫn đếm đủ).
            'products' => array_map(fn (array $plan): array => [
                'code' => $plan['code'], 'lines' => $plan['lines'], 'action' => $plan['errors'] === [] ? $plan['action'] : 'error', 'name' => $plan['name'],
                'new_skus' => $plan['new_skus'], 'updated_skus' => $plan['updated_skus'], 'notes' => $plan['notes'], 'errors' => $plan['errors'],
            ], array_slice([...array_filter($plans, fn (array $plan): bool => $plan['errors'] !== []), ...array_filter($plans, fn (array $plan): bool => $plan['errors'] === [])], 0, 1000)),
            'summary' => $summary,
        ];
    }

    /**
     * Áp dụng file đã xem trước: lập lại kế hoạch trên dữ liệu hiện tại (có thể đã đổi từ lúc xem), ghi từng sản phẩm hợp lệ
     * trong một transaction; sản phẩm lỗi bỏ qua và báo lại. Quá SYNC_PRODUCTS sản phẩm → chia lô CHUNK_PRODUCTS chạy nền,
     * trả `queued` (id lượt chạy, xem tiến độ bằng BulkRun::status).
     *
     * @return array{created: int, updated: int, errors: list<string>}|array{queued: string, products: int}|null null = token hết hạn
     */
    public function apply(string $token): ?array
    {
        $pending = DurableCache::store()->pull(self::CACHE_PREFIX.$token);
        if (! is_array($pending) || ! isset($pending['rows'])) {
            return null;
        }
        $file = (string) ($pending['file'] ?? '');
        $rows = $pending['rows'];
        $plans = $this->plan($rows);
        $valid = count(array_filter($plans, fn (array $plan): bool => $plan['errors'] === []));
        if ($valid <= self::SYNC_PRODUCTS) {
            $result = $this->applyPlans($plans);
            $result['errors'] = [...$result['errors'], ...$this->applySets($this->setRows($rows, $plans))];
            $this->audit->record('catalog.products.imported', 'product_file', null, ['file' => $file, 'created' => $result['created'], 'updated' => $result['updated'], 'errors' => count($result['errors'])]);

            return $result;
        }

        // Lô = các dòng của CHUNK_PRODUCTS sản phẩm liền nhau (giữ dòng tiêu đề); mỗi lô lập lại kế hoạch khi chạy.
        // Sản phẩm sai ô set: chỉ kiểm được khi nhìn cả file, nên loại khỏi các lô và báo lỗi ngay.
        $setErrors = array_column(array_filter($plans, fn (array $plan): bool => $plan['set_errors'] !== []), null, 'code');
        $byCode = [];
        foreach (array_slice($rows, 1) as $row) {
            $code = $this->rowCode($rows[0], $row);
            if (! isset($setErrors[$code])) {
                $byCode[$code][] = $row;
            }
        }
        $jobs = [];
        foreach (array_chunk($byCode, self::CHUNK_PRODUCTS, true) as $chunk) {
            $jobs[] = new ApplyProductImportChunkJob([$rows[0], ...array_merge(...array_values($chunk))], app(CurrentContext::class)->scope());
        }
        $setRows = $this->setRows($rows, $plans);
        if ($setRows !== []) {
            $jobs[] = new ApplyProductImportSetsJob($setRows, app(CurrentContext::class)->scope());
        }
        $runId = BulkRun::dispatch(__('catalog::messages.import_run_label', ['file' => $file, 'products' => $valid]), $jobs);
        BulkRun::record($runId, [], array_values(array_map(fn (array $plan): string => "{$plan['code']}: ".implode(' ', $plan['errors']), $setErrors)));
        $this->audit->record('catalog.products.imported', 'product_file', null, ['file' => $file, 'queued' => $runId, 'products' => $valid]);

        return ['queued' => $runId, 'products' => $valid];
    }

    /**
     * Một lô của lượt nhập chạy nền (ApplyProductImportChunkJob): dòng tiêu đề + dòng của một số sản phẩm.
     *
     * @param  list<list<string>>  $rows
     * @return array{created: int, updated: int, errors: list<string>}
     */
    public function applyRows(array $rows): array
    {
        return $this->applyPlans($this->plan($rows, self::SETS_LATER));
    }

    /**
     * Ghi món của các set sau khi mọi sản phẩm trong file đã ghi: đọc lại file trên dữ liệu hiện tại để có id SKU.
     *
     * @param  list<list<string>>  $rows  dòng tiêu đề + các dòng có ô của set ({@see self::setRows()})
     * @return list<string> lỗi theo sản phẩm
     */
    public function applySets(array $rows): array
    {
        $errors = [];
        foreach ($rows === [] ? [] : $this->plan($rows, self::SETS_IN_DATABASE) as $plan) {
            if ($plan['errors'] !== $plan['set_errors']) {
                continue; // sản phẩm không ghi được: lỗi đã báo ở bước trước
            }
            $cells = array_column(array_filter($plan['variants'], fn (array $variant): bool => $variant['variant_id'] !== null && $variant['set'] !== null), 'set', 'variant_id');
            $error = $plan['set_errors'] !== [] ? implode(' ', $plan['set_errors'])
                : ($cells === [] ? null : $this->sets->apply((int) $plan['product_id'], $cells, $plan['set_items']));
            if ($error !== null) {
                $errors[] = "{$plan['code']}: {$error}";
            }
        }

        return $errors;
    }

    /**
     * Dòng có ô của set, thuộc sản phẩm ghi được — kèm dòng tiêu đề; không có dòng nào → [].
     *
     * @param  list<list<string>>  $rows
     * @param  list<array<string, mixed>>  $plans
     * @return list<list<string>>
     */
    private function setRows(array $rows, array $plans): array
    {
        $lines = [];
        foreach ($plans as $plan) {
            foreach ($plan['errors'] === [] ? $plan['variants'] : [] as $variant) {
                if ($variant['set'] !== null) {
                    $lines[] = $rows[$variant['line'] - 1];
                }
            }
        }

        return $lines === [] ? [] : [$rows[0], ...$lines];
    }

    /**
     * @param  list<array<string, mixed>>  $plans
     * @return array{created: int, updated: int, errors: list<string>}
     */
    private function applyPlans(array $plans): array
    {
        $created = $updated = 0;
        $errors = [];
        foreach ($plans as $plan) {
            if ($plan['errors'] !== []) {
                $errors[] = "{$plan['code']}: ".implode(' ', $plan['errors']);

                continue;
            }
            $fieldErrors = $this->execute($plan);
            $plan['action'] === 'create' ? $created++ : $updated++;
            foreach ($fieldErrors as $message) {
                $errors[] = "{$plan['code']}: {$message}";
            }
        }

        return ['created' => $created, 'updated' => $updated, 'errors' => $errors];
    }

    /**
     * @param  list<list<string>>  $rows
     * @param  self::SETS_*  $sets
     * @return list<array<string, mixed>>
     */
    private function plan(array $rows, string $sets = self::SETS_IN_FILE): array
    {
        $header = array_map(fn (string $cell): string => trim(Str::lower(Str::ascii($cell))), $rows[0] ?? []);
        $columns = [];
        foreach (self::COLUMNS as $key => [, $names]) {
            $index = $this->column($header, $names);
            if ($index !== null) {
                $columns[$key] = $index;
            }
        }
        $fields = [];
        foreach ($this->fieldColumns() as $field) {
            $index = $this->column($header, [trim(Str::lower(Str::ascii($field['header'])))]);
            if ($index !== null) {
                $fields[] = [...$field, 'index' => $index];
            }
        }
        if (! isset($columns['code'])) {
            return [['code' => '—', 'lines' => [1], 'action' => 'error', 'name' => null, 'new_skus' => 0, 'updated_skus' => 0, 'notes' => [], 'variants' => [], 'set_items' => [], 'set_errors' => [], 'errors' => [__('catalog::messages.import_header')]]];
        }

        $groups = [];
        foreach (array_slice($rows, 1) as $offset => $row) {
            $cell = fn (string $key): string => isset($columns[$key]) ? trim((string) ($row[$columns[$key]] ?? '')) : '';
            $code = Str::upper($cell('code'));
            if ($code === '') {
                continue;
            }
            $groups[$code] ??= ['code' => $code, 'rows' => []];
            $groups[$code]['rows'][] = ['line' => $offset + 2, 'cell' => $cell, 'fields' => array_map(fn (array $field): array => [...$field, 'raw' => trim((string) ($row[$field['index']] ?? ''))], $fields)];
        }

        // Nạp sẵn và lập kế hoạch theo nhóm 1.000 sản phẩm: bộ nhớ không tăng theo cỡ file (file 50.000 dòng).
        $this->memo = ['lookups' => []];
        $skusInFile = [];
        $fileSkus = match ($sets) {
            self::SETS_LATER => null,
            self::SETS_IN_DATABASE => [],
            default => ! isset($columns['set'], $columns['sku']) ? [] : array_fill_keys(array_map(fn (array $row): string => Str::upper(trim((string) ($row[$columns['sku']] ?? ''))), array_slice($rows, 1)), true),
        };
        $plans = [];
        foreach (array_chunk($groups, 1000, true) as $chunk) {
            $this->preload(array_map('strval', array_keys($chunk)), array_merge(...array_map(fn (array $group): array => array_column($group['rows'], 'cell'), array_values($chunk))), $fields);
            foreach ($chunk as $group) {
                $plans[] = $this->planProduct($group, $skusInFile, $fileSkus);
            }
        }
        $this->memo['products'] = [];

        return $plans;
    }

    /**
     * @param  array{code: string, rows: list<array{line: int, cell: Closure(string): string, fields: list<array<string, mixed>>}>}  $group
     * @param  array<string, string>  $skusInFile  SKU => mã sản phẩm (phát hiện SKU trùng giữa các sản phẩm trong file)
     * @param  array<string, true>|null  $fileSkus  SKU có trong file, dùng được làm món của set; null = chưa kiểm món có tồn tại không
     * @return array<string, mixed>
     */
    private function planProduct(array $group, array &$skusInFile, ?array $fileSkus): array
    {
        $code = $group['code'];
        $first = $group['rows'][0]['cell'];
        $errors = $notes = $setErrors = [];
        $product = $this->memo['products'][$code] ?? null;
        $plan = [
            'code' => $code, 'lines' => array_column($group['rows'], 'line'), 'action' => $product === null ? 'create' : 'update', 'product_id' => $product?->id,
            'name' => $first('name') ?: null, 'description' => $first('description') ?: null, 'status' => null, 'brand' => null, 'category_ids' => null, 'customs' => null,
            'axes' => [], 'variants' => [], 'new_skus' => 0, 'updated_skus' => 0,
        ];

        if ($product === null && ! preg_match('/^[A-Z0-9][A-Z0-9._-]{0,63}$/', $code)) {
            $errors[] = __('catalog::messages.import_code_invalid');
        }
        if ($product === null && $plan['name'] === null) {
            $errors[] = __('catalog::messages.import_name_required');
        }
        if (($status = $first('status')) !== '') {
            $plan['status'] = $this->status($status);
            if ($plan['status'] === null) {
                $errors[] = __('catalog::messages.import_status_invalid', ['value' => $status]);
            }
        }
        if (($brand = $first('brand')) !== '') {
            $plan['brand'] = $brand;
            if (! $this->remember('brand:'.mb_strtolower($brand), fn (): bool => Brand::query()->whereHas('translations', fn (Builder $query) => $query->whereRaw('LOWER(name) = ?', [mb_strtolower($brand)]))->exists())) {
                $notes[] = __('catalog::messages.import_brand_new', ['name' => $brand]);
            }
        }
        if (($categories = $first('categories')) !== '') {
            $plan['category_ids'] = [];
            foreach (array_filter(array_map('trim', preg_split('/[|;,]/', $categories) ?: [])) as $slug) {
                $id = $this->remember('category:'.Str::lower($slug), fn (): mixed => Category::query()->where('slug', Str::lower($slug))->value('id'));
                $id === null ? $errors[] = __('catalog::messages.import_category_missing', ['slug' => $slug]) : $plan['category_ids'][] = (int) $id;
            }
        }

        $customs = $this->customs($first, $errors);
        // Không đổi so với đang có thì bỏ qua: nhập lại file xuất không tính là sửa hải quan.
        if ($product === null ? ! $customs->isEmpty() : $customs->changes($product)) {
            $plan['customs'] = $customs;
        }

        // Trục: loại tuỳ chọn theo thứ tự cột của dòng đầu; mọi dòng phải cùng loại.
        $types = [];
        foreach (range(1, self::MAX_AXES) as $index) {
            if (($name = $first("option{$index}")) === '') {
                continue;
            }
            $type = $this->remember('type:'.mb_strtolower($name), fn (): ?OptionType => OptionType::query()->whereRaw('LOWER(code) = ?', [Str::lower($name)])->first()
                ?? OptionType::query()->whereHas('translations', fn (Builder $query) => $query->whereRaw('LOWER(name) = ?', [mb_strtolower($name)]))->first());
            $type === null ? $errors[] = __('catalog::messages.import_option_type_missing', ['name' => $name]) : $types[$index] = $type;
        }
        $typeIds = array_map(fn (OptionType $type): int => $type->id, array_values($types));
        $currentTypes = $product?->options->pluck('option_type_id')->map(fn (mixed $id): int => (int) $id)->all() ?? [];
        if ($product !== null && $product->variants->isNotEmpty() && $typeIds !== [] && $currentTypes !== [] && array_diff($currentTypes, $typeIds) + array_diff($typeIds, $currentTypes) !== []) {
            $errors[] = __('catalog::messages.import_axes_locked');
        }
        $plan['axes'] = $typeIds;

        $existingByKey = $product?->variants->keyBy('option_key') ?? collect();
        $existingBySku = $product?->variants->keyBy('sku') ?? collect();
        $groupSkus = array_filter(array_map(fn (array $row): string => Str::upper($row['cell']('sku')), $group['rows']));
        foreach ($group['rows'] as $row) {
            $cell = $row['cell'];
            $line = $row['line'];
            $values = [];
            foreach ($types as $index => $type) {
                if ($cell("option{$index}") !== '' && Str::lower(Str::ascii($cell("option{$index}"))) !== Str::lower(Str::ascii($first("option{$index}")))) {
                    $errors[] = __('catalog::messages.import_axes_mismatch', ['line' => $line]);
                }
                $label = $cell("value{$index}");
                if ($label === '') {
                    $errors[] = __('catalog::messages.import_value_missing', ['line' => $line, 'type' => $type->translate('name') ?? $type->code]);

                    continue;
                }
                $value = $this->findValue($type, $label);
                $values[] = ['type_id' => $type->id, 'label' => $label, 'id' => $value?->id];
                if ($value === null) {
                    $notes[] = __('catalog::messages.import_value_new', ['type' => $type->translate('name') ?? $type->code, 'value' => $label]);
                }
            }
            if ($types === [] && $product !== null && $currentTypes !== []) {
                $errors[] = __('catalog::messages.import_values_required', ['line' => $line]);
            }

            $sku = Str::upper($cell('sku'));
            $weight = $cell('weight');
            if ($weight !== '' && ! ctype_digit($weight)) {
                $errors[] = __('catalog::messages.import_weight_invalid', ['line' => $line]);
            }
            $ids = array_column($values, 'id');
            $existing = in_array(null, $ids, true) ? null : $existingByKey->get(Variant::keyFor(array_map('intval', $ids)));
            $existing ??= $sku !== '' ? $existingBySku->get($sku) : null;
            if ($sku !== '') {
                $owner = $this->memo['sku_owners'][$sku] ?? null;
                if (($owner !== null && (int) $owner !== $product?->id) || (isset($skusInFile[$sku]) && $skusInFile[$sku] !== $code)) {
                    $errors[] = __('catalog::messages.import_sku_taken', ['line' => $line, 'sku' => $sku]);
                }
                $skusInFile[$sku] = $code;
            }
            if (($barcode = $cell('barcode')) !== '' && array_diff($this->memo['barcodes'][$barcode] ?? [], [$existing->id ?? 0]) !== []) {
                $errors[] = __('catalog::messages.import_barcode_taken', ['line' => $line, 'barcode' => $barcode]);
            }

            $fieldValues = [];
            foreach ($row['fields'] as $field) {
                if ($field['raw'] === '') {
                    continue;
                }
                $value = $this->fieldValue($field['field'], $field['raw']);
                if ($value === null || Validator::make(['v' => $value], ['v' => array_map(fn (mixed $rule) => $rule === 'required' ? 'nullable' : $rule, $field['field']->rules())])->fails()) {
                    $errors[] = __('catalog::messages.import_field_invalid', ['line' => $line, 'field' => $field['header']]);

                    continue;
                }
                // Không đổi so với đang có thì bỏ qua: file xuất rồi nhập lại không sửa giá tự tính của set khi giá món vừa đổi.
                $current = $existing === null ? null : $this->memo['field_values'][$existing->id][$field['provider']][$field['field']->key] ?? null;
                if ($current === null || (string) $current !== (string) $value) {
                    $fieldValues[$field['provider']][$field['field']->key] = $value;
                }
            }

            $set = $this->sets->read($line, $cell('set'), $cell('set_discount'), $setErrors);
            foreach (array_keys($set['components'] ?? []) as $itemSku) {
                $item = $this->memo['set_items'][$itemSku] ?? null;
                if (($product !== null && $item !== null && $item['product_id'] === $product->id) || in_array((string) $itemSku, $groupSkus, true)) {
                    $setErrors[] = __('catalog::messages.import_line', ['line' => $line, 'message' => __('catalog::messages.set_component_same_product', ['sku' => $itemSku])]);
                } elseif ($item === null && $fileSkus !== null && ! isset($fileSkus[$itemSku])) {
                    $setErrors[] = __('catalog::messages.import_set_item_missing', ['line' => $line, 'sku' => $itemSku]);
                }
            }

            $plan['variants'][] = ['set' => $set, 'line' => $line, 'values' => $values, 'variant_id' => $existing?->id, 'sku' => $sku, 'barcode' => $cell('barcode'), 'weight' => $weight, 'fields' => $fieldValues];
            $existing === null ? $plan['new_skus']++ : $plan['updated_skus']++;
        }

        $setErrors = array_values(array_unique($setErrors));

        $itemIds = [];
        foreach ($plan['variants'] as $variant) {
            foreach (array_keys($variant['set']['components'] ?? []) as $itemSku) {
                $itemIds[$itemSku] = $this->memo['set_items'][$itemSku]['id'] ?? 0;
            }
        }

        return [...$plan, 'set_errors' => $setErrors, 'set_items' => $itemIds,
            'errors' => array_values(array_unique([...$errors, ...$setErrors])), 'notes' => array_values(array_unique($notes))];
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return list<string> lỗi của cột theo SKU (giá…) — phần Catalog đã lưu
     */
    private function execute(array $plan): array
    {
        $variantIds = DB::transaction(fn () => $this->listing->deferring(function () use ($plan): array {
            $brandId = $plan['brand'] === null ? null : $this->brand($plan['brand'])->id;
            $product = $plan['product_id'] === null ? null : Product::query()->withoutGlobalScopes()->findOrFail($plan['product_id']);
            if ($product === null) {
                $locale = StoreLocale::default();
                $product = $this->products->create(new ProductInput(
                    productCode: $plan['code'], slug: ProductIdentifiers::uniqueSlug((string) $plan['name'], $plan['code']), status: $plan['status'] ?? ProductStatus::Draft,
                    translations: [$locale => ['name' => $plan['name'], 'description' => $plan['description']]],
                    categoryIds: $plan['category_ids'] ?? [], primaryCategoryId: ($plan['category_ids'] ?? [])[0] ?? null, brandId: $brandId, customs: $plan['customs'],
                ));
            } elseif ($plan['name'] !== null || $plan['description'] !== null || $plan['status'] !== null || $plan['brand'] !== null || $plan['category_ids'] !== null || $plan['customs'] !== null) {
                $current = $this->products->inputFor($product);
                $translations = $current->translations;
                $locale = StoreLocale::default();
                $translations[$locale] = array_replace($translations[$locale] ?? [], array_filter(['name' => $plan['name'], 'description' => $plan['description']], fn (mixed $value): bool => $value !== null));
                $categoryIds = $plan['category_ids'] ?? $current->categoryIds;
                $product = $this->products->update($product, new ProductInput(
                    productCode: $current->productCode, slug: $current->slug, status: $plan['status'] ?? $current->status, translations: $translations,
                    publishedFrom: $current->publishedFrom, publishedTo: $current->publishedTo, categoryIds: $categoryIds,
                    primaryCategoryId: in_array($current->primaryCategoryId, $categoryIds, true) ? $current->primaryCategoryId : ($categoryIds[0] ?? null),
                    attributes: $current->attributes, brandId: $plan['brand'] === null ? $current->brandId : $brandId, trackInventory: $current->trackInventory,
                    customs: $plan['customs']?->filledFrom($product),
                ), $product->lock_version);
            }

            // Giá trị tuỳ chọn mới → tạo; trục = trục hiện có + giá trị trong file (giữ thứ tự loại của file).
            $variants = $plan['variants'];
            if ($plan['axes'] !== []) {
                foreach ($variants as $index => $variant) {
                    foreach ($variant['values'] as $position => $value) {
                        $variants[$index]['values'][$position]['id'] ??= $this->value($value['type_id'], $value['label'])->id;
                    }
                }
                $product->load('optionValues');
                $current = $product->optionValues->pluck('option_value_id')->map(fn (mixed $id): int => (int) $id)->all();
                $typeOf = OptionValue::query()->whereIn('id', $current)->pluck('option_type_id', 'id');
                $this->options->syncAxes($product, array_map(fn (int $typeId): array => [
                    'option_type_id' => $typeId,
                    'value_ids' => array_values(array_unique([
                        ...array_values(array_filter($current, fn (int $id): bool => (int) $typeOf->get($id) === $typeId)),
                        ...array_merge([], ...array_map(fn (array $variant): array => array_column(array_filter($variant['values'], fn (array $value): bool => $value['type_id'] === $typeId), 'id'), $variants)),
                    ])),
                ], $plan['axes']), fromSingle: $product->options()->doesntExist() && $product->variants()->count() === 1);
            }

            $ids = [];
            $updated = false;
            foreach ($variants as $variant) {
                $valueIds = array_map('intval', array_column($variant['values'], 'id'));
                $data = array_filter(['sku' => $variant['sku'], 'barcode' => $variant['barcode'], 'weight_gram' => $variant['weight'] === '' ? null : (int) $variant['weight']], fn (mixed $value): bool => $value !== null && $value !== '');
                $model = $variant['variant_id'] === null ? null : Variant::query()->find($variant['variant_id']);
                if ($model === null) {
                    $model = $this->options->createVariant($product, $valueIds, $data);
                } elseif ($model->fill($data)->isDirty()) {
                    $model->save();
                    $updated = true;
                }
                $ids[$variant['line']] = $model->id;
            }
            if ($updated) {
                event(new ProductUpdated($product->id, $product->product_code));
            }

            $this->listing->project($product->id);

            return ['product_id' => $product->id, 'ids' => $ids];
        }));

        $errors = [];
        foreach ($this->providers() as $code => $provider) {
            $values = [];
            foreach ($plan['variants'] as $variant) {
                if (isset($variant['fields'][$code], $variantIds['ids'][$variant['line']])) {
                    $values[$variantIds['ids'][$variant['line']]] = $variant['fields'][$code];
                }
            }
            if ($values === []) {
                continue;
            }
            $failed = $this->extensions->call($provider, fn (): array => $provider->save($variantIds['product_id'], $values), [0 => __('catalog::messages.variant_field_failed', ['label' => $provider->label()])], 'catalog.product_file.save');
            foreach ((array) $failed as $message) {
                $errors[] = (string) $message;
            }
        }

        return $errors;
    }

    /**
     * Cột theo SKU của nhà cung cấp người dùng được sửa (giá niêm yết, giá gạch, giá vốn…). Kiểu media/video không nhập file.
     *
     * @return list<array{provider: string, field: FieldDefinition, header: string}>
     */
    private function fieldColumns(): array
    {
        $columns = [];
        foreach ($this->providers() as $code => $provider) {
            foreach ($this->extensions->call($provider, fn (): array => $provider->fields(), [], 'catalog.product_file.fields') as $field) {
                if (in_array($field->type, ['media', 'video'], true)) {
                    continue;
                }
                $columns[] = ['provider' => $code, 'field' => $field, 'header' => "{$provider->label()}: {$field->label}"];
            }
        }

        return $columns;
    }

    /**
     * @return array<string, VariantFieldProvider>
     */
    private function providers(): array
    {
        return array_filter(
            $this->extensions->implementations(VariantFieldProvider::TAG, VariantFieldProvider::class),
            fn (VariantFieldProvider $provider): bool => Gate::allows($provider->permission() ?? 'catalog.manage'),
        );
    }

    /**
     * @param  list<array{provider: string, field: FieldDefinition, header: string}>  $fields
     * @param  list<int>  $variantIds
     * @return array<int, array<string, array<string, scalar|null>>> variant id => provider => field => giá trị
     */
    private function fieldValues(array $fields, int $productId, array $variantIds): array
    {
        $result = [];
        if ($variantIds === []) {
            return $result;
        }
        foreach ($this->providers() as $code => $provider) {
            if (! in_array($code, array_column($fields, 'provider'), true)) {
                continue;
            }
            foreach ($this->extensions->call($provider, fn (): array => $provider->values($productId, $variantIds), [], 'catalog.product_file.values') as $variantId => $values) {
                $result[(int) $variantId][$code] = $values;
            }
        }

        return $result;
    }

    /** Giá trị ô theo kiểu trường; null = không đọc được. */
    private function fieldValue(FieldDefinition $field, string $raw): string|int|bool|null
    {
        return match ($field->type) {
            'int', 'money' => ctype_digit($digits = (string) preg_replace('/[.,\s]|đ|₫|vnd/iu', '', $raw)) ? (int) $digits : null,
            'bool' => match (Str::lower(Str::ascii($raw))) {
                '1', 'co', 'yes', 'true', 'x' => true,
                '0', 'khong', 'no', 'false' => false,
                default => null,
            },
            'select' => array_key_exists($raw, $field->options) ? $raw : (($key = array_search($raw, $field->options, true)) === false ? null : (string) $key),
            default => $raw,
        };
    }

    /** Trạng thái theo mã, nhãn Admin hoặc cách gọi quen của nhân viên ("Ngừng bán", "Mở bán"). */
    private function status(string $value): ?ProductStatus
    {
        $normalized = Str::lower(Str::ascii($value));
        $aliases = ['ngung ban' => ProductStatus::Archived, 'mo ban' => ProductStatus::Active];
        if (isset($aliases[$normalized])) {
            return $aliases[$normalized];
        }
        foreach (ProductStatus::cases() as $status) {
            if ($normalized === $status->value || $normalized === Str::lower(Str::ascii((string) __("catalog::labels.product_status.{$status->value}")))) {
                return $status;
            }
        }

        return null;
    }

    /**
     * Ba ô hải quan của sản phẩm: mã HS bỏ dấu chấm, nước nhận mã hoặc tên (`VN`, `Việt Nam`).
     *
     * @param  Closure(string): string  $cell
     * @param  list<string>  $errors
     *
     * @param-out  list<string>  $errors
     */
    private function customs(Closure $cell, array &$errors): ProductCustoms
    {
        $values = [
            'hs_code' => ProductCustoms::normalizeHsCode($cell('hs_code')),
            'origin_country' => $this->country($cell('origin_country')),
            'description' => $cell('customs_description'),
        ];
        $failed = Validator::make($values, ProductCustoms::rules())->errors();
        foreach (self::CUSTOMS as $column => $key) {
            if ($failed->has($key)) {
                $errors[] = (string) __("catalog::messages.import_{$column}_invalid", ['value' => $cell($column)]);
                $values[$key] = '';
            }
        }

        return new ProductCustoms($values['hs_code'] ?: null, $values['origin_country'] ?: null, $values['description'] ?: null);
    }

    /** Mã nước theo mã hoặc tên trong các ngôn ngữ đang bật; không nhận ra thì trả lại chữ đã nhập để báo lỗi. */
    private function country(string $value): string
    {
        $code = Str::upper($value);
        if ($code === '' || Countries::exists($code)) {
            return $code;
        }
        $names = $this->remember('countries', function (): array {
            $names = [];
            foreach (StoreLocale::supported() as $locale) {
                foreach (Countries::options($locale) as $country) {
                    $names[Str::lower(Str::ascii($country['label']))] = $country['value'];
                }
            }

            return $names;
        });

        return $names[Str::lower(Str::ascii($value))] ?? $value;
    }

    private function findValue(OptionType $type, string $label): ?OptionValue
    {
        // Nhớ giá trị đã tìm thấy (file lớn lặp lại cùng màu/size); chưa có thì tìm lại — có thể vừa được tạo khi áp dụng.
        $key = "value:{$type->id}:".mb_strtolower($label);
        if (isset($this->memo['lookups'][$key])) {
            return $this->memo['lookups'][$key];
        }
        $value = OptionValue::query()->where('option_type_id', $type->id)->whereRaw('LOWER(code) = ?', [Str::lower($label)])->first()
            ?? OptionValue::query()->where('option_type_id', $type->id)->whereHas('translations', fn (Builder $query) => $query->whereRaw('LOWER(name) = ?', [mb_strtolower($label)]))->first();
        if ($value !== null) {
            $this->memo['lookups'][$key] = $value;
        }

        return $value;
    }

    /**
     * Nạp sẵn theo lô cho cả file (thay vì vài truy vấn mỗi sản phẩm): sản phẩm theo mã, chủ của SKU, SKU đang dùng barcode.
     *
     * @param  list<string>  $codes
     * @param  list<Closure(string): string>  $cells
     * @param  list<array{provider: string, field: FieldDefinition, header: string}>  $fields
     */
    private function preload(array $codes, array $cells, array $fields): void
    {
        $this->memo = ['products' => [], 'sku_owners' => [], 'barcodes' => [], 'set_items' => [], 'field_values' => [], 'lookups' => $this->memo['lookups'] ?? []];
        foreach (array_chunk($codes, 1000) as $chunk) {
            foreach (Product::query()->withoutGlobalScopes()->with(['options', 'variants.optionValues'])->whereIn('product_code', $chunk)->get() as $product) {
                $this->memo['products'][$product->product_code] = $product;
            }
        }
        $skus = array_values(array_unique(array_filter(array_map(fn (Closure $cell): string => Str::upper($cell('sku')), $cells))));
        foreach (array_chunk($skus, 1000) as $chunk) {
            $this->memo['sku_owners'] += Variant::query()->whereIn('sku', $chunk)->pluck('product_id', 'sku')->map(fn (mixed $id): int => (int) $id)->all();
        }
        $barcodes = array_values(array_unique(array_filter(array_map(fn (Closure $cell): string => $cell('barcode'), $cells))));
        foreach (array_chunk($barcodes, 1000) as $chunk) {
            foreach (Variant::query()->whereIn('barcode', $chunk)->get(['id', 'barcode']) as $variant) {
                $this->memo['barcodes'][(string) $variant->barcode][] = (int) $variant->id;
            }
        }
        $items = array_values(array_unique(array_merge([], ...array_map(fn (Closure $cell): array => ProductFileSets::skus($cell('set')), $cells))));
        foreach (array_chunk($items, 1000) as $chunk) {
            foreach (Variant::query()->whereIn('sku', $chunk)->get(['id', 'sku', 'product_id']) as $variant) {
                $this->memo['set_items'][Str::upper($variant->sku)] = ['id' => (int) $variant->id, 'product_id' => (int) $variant->product_id];
            }
        }
        $variantIds = $fields === [] ? [] : array_merge([], ...array_map(fn (Product $product): array => $product->variants->modelKeys(), array_values($this->memo['products'])));
        foreach (array_chunk($variantIds, 1000) as $chunk) {
            $this->memo['field_values'] += $this->fieldValues($fields, 0, $chunk);
        }
    }

    /**
     * Mã sản phẩm của một dòng (theo cột "Mã sản phẩm" của tiêu đề) — chia lô theo sản phẩm.
     *
     * @param  list<string>  $header
     * @param  list<string>  $row
     */
    private function rowCode(array $header, array $row): string
    {
        $index = $this->column(array_map(fn (string $cell): string => trim(Str::lower(Str::ascii($cell))), $header), self::COLUMNS['code'][1]);

        return $index === null ? '' : Str::upper(trim((string) ($row[$index] ?? '')));
    }

    /** Tra cứu lặp lại trong một lượt nhập (thương hiệu, danh mục, loại tuỳ chọn). */
    private function remember(string $key, Closure $resolve): mixed
    {
        if (! array_key_exists($key, $this->memo['lookups'] ?? [])) {
            $this->memo['lookups'][$key] = $resolve();
        }

        return $this->memo['lookups'][$key];
    }

    private function value(int $typeId, string $label): OptionValue
    {
        $type = OptionType::query()->findOrFail($typeId);
        if (($existing = $this->findValue($type, $label)) !== null) {
            return $existing;
        }
        $base = Str::limit(Str::slug($label) ?: Str::lower($label), 60, '');
        $code = $base;
        for ($suffix = 2; OptionValue::query()->where('option_type_id', $type->id)->where('code', $code)->exists(); $suffix++) {
            $code = "{$base}-{$suffix}";
        }

        return $this->optionTypes->saveValue($type, [
            'code' => $code, 'group' => null, 'hex' => null, 'family' => null,
            'position' => (int) OptionValue::query()->where('option_type_id', $type->id)->max('position') + 1,
            'translations' => [StoreLocale::default() => ['name' => $label]],
        ]);
    }

    private function brand(string $name): Brand
    {
        $existing = Brand::query()->with('translations')->whereHas('translations', fn (Builder $query) => $query->whereRaw('LOWER(name) = ?', [mb_strtolower($name)]))->first();
        if ($existing !== null) {
            return $existing;
        }
        $slug = Str::slug($name) ?: 'brand';
        $base = Str::limit(Str::upper(Str::slug($name, '-')) ?: 'BRAND', 28, '');
        $code = $base;
        for ($suffix = 2; Brand::query()->where('code', $code)->orWhere('slug', $slug)->exists(); $suffix++) {
            $code = "{$base}-{$suffix}";
            $slug = Str::slug($name)."-{$suffix}";
        }

        return $this->taxonomy->saveBrand(['code' => $code, 'slug' => $slug, 'name' => $name, 'description' => null, 'status' => 'active', 'position' => (int) Brand::query()->max('position') + 1]);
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
}
