<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Application\AdminQueries;
use Modules\Catalog\Application\Categories\CategoryTreeQuery;
use Modules\Catalog\Application\Products\ProductBulkEditor;
use Modules\Catalog\Application\Products\ProductCustoms;
use Modules\Catalog\Application\Products\ProductDuplicator;
use Modules\Catalog\Application\Products\ProductFile;
use Modules\Catalog\Application\Products\ProductIdentifiers;
use Modules\Catalog\Application\Products\ProductLinkService;
use Modules\Catalog\Application\Products\ProductService;
use Modules\Catalog\Application\Products\ProductSetForm;
use Modules\Catalog\Application\Products\VariantImages;
use Modules\Catalog\Application\Products\VariantMatrix;
use Modules\Catalog\Application\Products\VariantOptions;
use Modules\Catalog\Application\Products\VariantUsages;
use Modules\Catalog\Application\Products\VideoDrivers;
use Modules\Catalog\Contracts\Data\DefaultWeight;
use Modules\Catalog\Domain\ProductStatus;
use Modules\Catalog\Http\Requests\Admin\ProductRequest;
use Modules\Catalog\Persistence\Models\Attribute;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\LinkType;
use Modules\Catalog\Persistence\Models\Media;
use Modules\Catalog\Persistence\Models\OptionType;
use Modules\Catalog\Persistence\Models\OptionValue;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Catalog\Persistence\Models\ProductOption;
use Modules\Catalog\Persistence\Models\ProductOptionValue;
use Modules\Catalog\Persistence\Models\Variant;
use Modules\Catalog\Persistence\Models\Video;
use Modules\Extension\Contracts\AdminScreen;
use Modules\Shared\Contracts\Markets;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Http\BulkResult;
use Modules\Shared\Http\ListPage;
use Modules\Shared\Http\ListSort;
use Modules\Shared\Support\BulkRun;
use Modules\Shared\Support\Countries;
use Modules\Shared\Support\SimpleXlsx;
use Modules\Shared\Support\SpreadsheetRows;
use Modules\Shared\Support\StoreClock;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ProductController
{
    public function __construct(private readonly AdminQueries $queries) {}

    use ConvertsDomainErrors;

    /** Tối đa số sản phẩm một thao tác hàng loạt ("Chọn tất cả kết quả lọc", A5). */
    public const int BULK_MAX = 2000;

    public function index(Request $request, AdminScreen $screen, CategoryTreeQuery $tree): Response
    {
        Gate::authorize('catalog.view');

        $perPage = ListPage::perPage($request);
        ['search' => $search, 'status' => $status, 'taxonomy' => $taxonomy, 'plugin_ids' => $pluginIds] = $this->listFilters($request, $screen);
        $sort = ListSort::fromRequest($request, ['product_code' => 'product_code', 'status' => 'status']);

        $products = $this->queries->products($search, is_string($status) ? ProductStatus::tryFrom($status) : null, $taxonomy, $pluginIds, $sort, $perPage);
        $options = [
            'categories' => $tree->options(),
            'brands' => $this->queries->brands()->map(fn (Brand $brand): array => ['id' => $brand->id, 'label' => $brand->name])->all(),
            'collections' => $this->queries->collections()->map(fn (ProductCollection $collection): array => ['id' => $collection->id, 'label' => $collection->translate('name') ?? $collection->slug, 'automatic' => $collection->rules !== null])->all(),
        ];

        // Dữ liệu còn thiếu (A4): vài truy vấn cho cả trang. Lượt xem là cột của plugin `vani.product-views`.
        $missing = $this->queries->missingData($products->getCollection()->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());
        $canManage = Gate::allows('catalog.manage');

        return Inertia::render('Catalog::Products/Index', [
            'baseUrl' => route('admin.catalog.products.index'),
            'labels' => __('catalog::labels'),
            'filters' => ['q' => $search, 'status' => $status, 'category' => $taxonomy['category'], 'brand' => $taxonomy['brand'] === null ? null : (string) $taxonomy['brand'], 'collection' => $taxonomy['collection'], 'missing' => $taxonomy['missing']],
            'filterOptions' => [...$options, 'missing' => array_map(fn (string $label): string => __($label), $this->queries->missingLabels())],
            'sort' => $sort?->toArray(),
            // Lượt nhập file chạy nền vừa bắt đầu (applyImport chuyển về đây với ?import_run=…).
            'importRunUrl' => is_string($request->query('import_run')) && preg_match('/^[0-9a-z-]{36}$/', (string) $request->query('import_run')) === 1 && $canManage
                ? route('admin.catalog.products.import.runs.show', (string) $request->query('import_run')) : null,
            'pagination' => ListPage::props($products),
            'products' => $products->getCollection()->map(fn (Product $product): array => [
                'missing' => array_map(fn (string $key): string => __(AdminQueries::MISSING[$key]), $missing[$product->id] ?? []),
                'id' => $product->id,
                'product_code' => $product->product_code,
                'name' => $product->translate('name'),
                'status' => $product->status->value,
                'brand' => $product->brand?->name,
                'skus' => $product->variants_count,
                'image_url' => $product->commonImages->first()?->media->url(160),
            ])->all(),
            'canManage' => $canManage,
            'classificationUrl' => $canManage ? route('admin.catalog.products.bulk-classify') : null,
            // Điền xuất xứ hàng loạt; mã HS và mô tả hải quan chỉ khi cửa hàng bán bằng tiền tệ thứ hai (như ô ở form sản phẩm).
            'customs' => $canManage ? ['url' => route('admin.catalog.products.bulk-customs'), 'countries' => $this->originCountries(), 'abroad' => $this->sellsAbroad()] : null,
            'canManagePrices' => Gate::allows('pricing.manage'),
            'fileUrls' => ['export' => route('admin.catalog.products.export'), 'import' => route('admin.catalog.products.import')],
            'extensions' => [
                // Cột của module Core (giá, tồn — có ô sửa nhanh) rồi của plugin.
                ...$screen->columns('product', $products->getCollection()->pluck('id')->all()),
                'filters' => $screen->filters('product'),
                'filterValues' => (array) $request->query('ext', []),
                'actions' => $this->bulkActions($screen, $canManage),
            ],
        ]);
    }

    /**
     * Id mọi sản phẩm khớp bộ lọc hiện tại của danh sách (tối đa BULK_MAX) — "Chọn tất cả kết quả lọc" cho thao tác hàng loạt
     * của Catalog và module khác (đổi giá niêm yết…).
     */
    public function ids(Request $request, AdminScreen $screen): JsonResponse
    {
        Gate::authorize('catalog.view');
        ['search' => $search, 'status' => $status, 'taxonomy' => $taxonomy, 'plugin_ids' => $pluginIds] = $this->listFilters($request, $screen);
        $result = $this->queries->productIds($search, is_string($status) ? ProductStatus::tryFrom($status) : null, $taxonomy, $pluginIds, self::BULK_MAX);

        return response()->json(['ids' => $result['ids'], 'total' => $result['total'], 'capped' => $result['total'] > self::BULK_MAX]);
    }

    /**
     * Bộ lọc của danh sách sản phẩm (dùng chung cho trang và "Chọn tất cả kết quả lọc").
     *
     * @return array{search: string, status: mixed, taxonomy: array{category: int|null, brand: int|string|null, collection: int|null, missing: string|null}, plugin_ids: list<int>|null}
     */
    private function listFilters(Request $request, AdminScreen $screen): array
    {
        $validated = $request->validate([
            'category' => ['nullable', 'integer', 'min:1'],
            'brand' => ['nullable', 'regex:/^(none|\\d+)$/'],
            'collection' => ['nullable', 'integer', 'min:1'],
            'missing' => ['nullable', Rule::in(array_keys($this->queries->missingLabels()))],
        ]);
        $brand = $validated['brand'] ?? null;

        return [
            'search' => trim((string) $request->query('q', '')),
            'status' => $request->query('status'),
            'taxonomy' => [
                'category' => isset($validated['category']) ? (int) $validated['category'] : null,
                'brand' => $brand === null || $brand === 'none' ? $brand : (int) $brand,
                'collection' => isset($validated['collection']) ? (int) $validated['collection'] : null,
                'missing' => $validated['missing'] ?? null,
            ],
            'plugin_ids' => $screen->filterIds('product', (array) $request->query('ext', [])),
        ];
    }

    /**
     * Thao tác hàng loạt cho trạng thái, xoá (sản phẩm chưa có đơn hàng/lịch sử), xuất file, module Core và plugin.
     *
     * @return list<array<string, mixed>>
     */
    private function bulkActions(AdminScreen $screen, bool $canManage): array
    {
        $actions = $canManage ? [
            ['key' => 'activate', 'label' => __('catalog::texts.product_controller.put_sale'), 'url' => route('admin.catalog.products.bulk-status'), 'confirm' => true, 'data' => ['status' => 'active']],
            ['key' => 'archive', 'label' => __('catalog::texts.product_controller.stop_selling_hide_from_store'), 'url' => route('admin.catalog.products.bulk-status'), 'confirm' => true, 'data' => ['status' => 'archived']],
            ['key' => 'delete', 'label' => __('catalog::texts.product_controller.delete'), 'url' => route('admin.catalog.products.bulk-delete'), 'confirm' => true],
        ] : [];
        $actions[] = ['key' => 'export', 'label' => __('catalog::texts.product_controller.export_file'), 'url' => route('admin.catalog.products.export'), 'confirm' => false, 'method' => 'get'];
        array_push($actions, ...$screen->actions('product', 'bulk'));

        return $actions;
    }

    /**
     * Gán/gỡ danh mục, đổi thương hiệu, thêm/gỡ bộ sưu tập cho nhiều sản phẩm (stabilization A4).
     */
    public function bulkEdit(Request $request, ProductBulkEditor $editor): RedirectResponse
    {
        Gate::authorize('catalog.manage');
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:'.self::BULK_MAX], 'ids.*' => ['integer', 'min:1'],
            'action' => ['required', Rule::in(ProductBulkEditor::ACTIONS)],
            'target_id' => [Rule::requiredIf($request->input('action') !== 'brand'), 'nullable', 'integer', 'min:1'],
        ]);
        $result = $editor->apply(array_map('intval', $data['ids']), $data['action'], isset($data['target_id']) ? (int) $data['target_id'] : null);

        return $this->bulkChanged(__('catalog::messages.bulk_edited', ['count' => $result['changed']]), $result['unchanged'], $result['missing']);
    }

    public function bulkClassify(Request $request, ProductBulkEditor $editor): RedirectResponse
    {
        Gate::authorize('catalog.manage');

        $rules = [
            'ids' => ['required', 'array', 'list', 'max:'.self::BULK_MAX],
            'ids.*' => ['integer', 'min:1'],
            'changes' => ['required', 'array:brand_id,'.implode(',', ProductBulkEditor::CLASSIFICATION_LISTS)],
            'changes.brand_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
        foreach (ProductBulkEditor::CLASSIFICATION_LISTS as $action) {
            $rules["changes.$action"] = ['sometimes', 'required', 'array', 'list', 'max:50'];
            $rules["changes.$action.*"] = ['integer', 'min:1', 'distinct'];
        }

        $data = $request->validate($rules);
        $changes = $data['changes'];
        foreach (['category', 'collection'] as $type) {
            if (array_intersect($changes[$type.'_add'] ?? [], $changes[$type.'_remove'] ?? []) !== []) {
                throw ValidationException::withMessages(['changes.'.$type.'_remove' => __('catalog::admin.bulk_classification.conflict')]);
            }
        }
        if (isset($changes['brand_id'])) {
            $changes['brand_id'] = (int) $changes['brand_id'];
        }
        foreach (ProductBulkEditor::CLASSIFICATION_LISTS as $action) {
            if (isset($changes[$action])) {
                $changes[$action] = array_map('intval', $changes[$action]);
            }
        }

        $result = $editor->classify(array_map('intval', $data['ids']), $changes);

        return $this->bulkChanged(__('catalog::messages.bulk_edited', ['count' => $result['changed']]), $result['unchanged'], $result['missing']);
    }

    /**
     * Điền dữ liệu hải quan cho nhiều sản phẩm (ADR-061 §8); ô để trống giữ nguyên.
     */
    public function bulkCustoms(Request $request, ProductBulkEditor $editor): RedirectResponse
    {
        Gate::authorize('catalog.manage');
        if ($request->filled('hs_code')) {
            $request->merge(['hs_code' => ProductCustoms::normalizeHsCode((string) $request->string('hs_code'))]);
        }
        $data = $request->validate([
            'ids' => ['required', 'array', 'list', 'max:'.self::BULK_MAX],
            'ids.*' => ['integer', 'min:1'],
            ...ProductCustoms::rules(),
        ]);
        $customs = new ProductCustoms($data['hs_code'] ?? null, $data['origin_country'] ?? null, $data['description'] ?? null);
        if ($customs->isEmpty()) {
            throw ValidationException::withMessages(['hs_code' => __('catalog::messages.bulk_customs_empty')]);
        }
        $result = $editor->customs(array_map('intval', $data['ids']), $customs);

        return $this->bulkChanged(__('catalog::messages.bulk_edited', ['count' => $result['changed']]), $result['unchanged'], $result['missing']);
    }

    /**
     * Sản phẩm đã đúng như yêu cầu từ trước không phải bị bỏ qua (chọn "tất cả kết quả lọc" thường gồm nhiều sản phẩm
     * như vậy): chỉ đếm trong câu thông báo. Sản phẩm vừa bị xoá ở nơi khác thì vào hộp kết quả.
     *
     * @param  list<int>  $missing
     */
    private function bulkChanged(string $message, int $unchanged, array $missing): RedirectResponse
    {
        $result = new BulkResult;
        foreach ($missing as $id) {
            $result->skip("#{$id}", __('catalog::messages.bulk_skip_missing'));
        }

        return $result->flash(back(), $unchanged === 0 ? $message : $message.' '.__('catalog::messages.bulk_unchanged', ['count' => $unchanged]));
    }

    /**
     * Xoá nhiều sản phẩm (mọi trạng thái); sản phẩm đã có đơn hàng hoặc lịch sử khác được bỏ qua kèm lý do.
     */
    public function bulkDelete(Request $request, ProductBulkEditor $editor): RedirectResponse
    {
        Gate::authorize('catalog.manage');
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:'.self::BULK_MAX], 'ids.*' => ['integer', 'min:1']]);
        ['deleted' => $deleted, 'skipped' => $skipped] = $editor->delete(array_map('intval', $data['ids']));
        $result = new BulkResult;
        foreach ($skipped as ['product' => $product, 'usages' => $usages]) {
            $result->skip($product->product_code, __('catalog::messages.bulk_skip_has_history', ['reasons' => ProductService::usageLabels($usages)]), route('admin.catalog.products.edit', $product));
        }

        return $result->flash(back(), $skipped === []
            ? __('catalog::messages.bulk_deleted', ['count' => $deleted])
            : __('catalog::messages.bulk_deleted_skipped', ['count' => $deleted, 'skipped' => count($skipped)]));
    }

    /**
     * Mở bán / ngừng bán / chuyển nháp nhiều sản phẩm (0.3.103).
     */
    public function bulkStatus(Request $request, ProductService $products): RedirectResponse
    {
        Gate::authorize('catalog.manage');
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:'.self::BULK_MAX], 'ids.*' => ['integer', 'min:1'],
            'status' => ['required', Rule::enum(ProductStatus::class)],
        ]);
        $status = ProductStatus::from($data['status']);
        $changed = 0;
        $unchanged = 0;
        $missing = [];
        foreach (array_unique(array_map('intval', $data['ids'])) as $id) {
            if (! $this->queries->productExists($id)) {
                $missing[] = $id;
            } elseif ($products->changeStatus($id, $status)) {
                $changed++;
            } else {
                $unchanged++;
            }
        }

        return $this->bulkChanged(__('catalog::messages.bulk_status_changed', ['count' => $changed, 'status' => __("catalog::labels.product_status.{$status->value}")]), $unchanged, $missing);
    }

    /**
     * Nhân bản thành bản nháp (stabilization A4) rồi mở trang sửa bản mới.
     */
    public function duplicate(Request $request, Product $product, ProductDuplicator $duplicator): RedirectResponse
    {
        Gate::authorize('catalog.manage');
        $data = $request->validate([
            'product_code' => ['required', 'string', 'max:64', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/', Rule::unique('products', 'product_code')],
            'name' => ['required', 'string', 'max:255'],
        ]);
        $copy = $duplicator->duplicate($product, $data['product_code'], trim($data['name']));

        return redirect()->route('admin.catalog.products.edit', $copy)->with('success', __('catalog::messages.duplicated', ['code' => $copy->product_code]));
    }

    /**
     * Xuất sản phẩm ra Excel (mỗi SKU một dòng) — cũng là mẫu để nhập lại. `ids[]` = chỉ sản phẩm đã chọn.
     */
    public function export(Request $request, ProductFile $file): BinaryFileResponse
    {
        Gate::authorize('catalog.view');
        $ids = $request->validate(['ids' => ['sometimes', 'array', 'max:'.self::BULK_MAX], 'ids.*' => ['integer', 'min:1']])['ids'] ?? null;
        $path = tempnam(sys_get_temp_dir(), 'vani-products-').'.xlsx';
        SimpleXlsx::write($path, $file->export($ids === null ? null : array_map('intval', $ids)), 'San pham');

        return response()->download($path, 'san-pham-'.now(StoreClock::timezone())->format('Ymd-Hi').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /**
     * Tải file (.xlsx/.csv) → trang xem trước (chưa ghi gì).
     */
    public function import(Request $request, ProductFile $file): Response
    {
        Gate::authorize('catalog.manage');
        $request->validate(['file' => ['required', 'file', 'max:20480', 'extensions:xlsx,csv,txt']]);
        self::raiseMemoryLimit();
        try {
            $rows = SpreadsheetRows::fromUpload($request->file('file'), ProductFile::MAX_ROWS);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }
        $preview = $file->preview($rows, $request->file('file')->getClientOriginalName());

        return Inertia::render('Catalog::Products/Import', [
            'preview' => $preview,
            'actionLabels' => __('catalog::labels.import_action'),
            'urls' => ['back' => route('admin.catalog.products.index'), 'apply' => $preview['token'] === null ? null : route('admin.catalog.products.import.apply', $preview['token'])],
        ]);
    }

    /**
     * File sản phẩm lớn (tới ProductFile::MAX_ROWS dòng, đo 50.000 dòng: ~150 MB khi xem trước): nâng memory_limit của
     * request này lên 512 MB — chỉ nâng, không hạ cấu hình máy chủ.
     */
    private static function raiseMemoryLimit(): void
    {
        $current = (string) ini_get('memory_limit');
        $bytes = $current === '-1' ? PHP_INT_MAX : (int) $current * match (strtoupper(substr($current, -1))) {
            'G' => 1 << 30, 'M' => 1 << 20, 'K' => 1 << 10, default => 1
        };
        if ($bytes < 512 << 20) {
            ini_set('memory_limit', '512M');
        }
    }

    /** Tiến độ lượt nhập file sản phẩm chạy nền (trang danh sách hỏi mỗi 2 giây). */
    public function importRun(string $run): JsonResponse
    {
        Gate::authorize('catalog.manage');
        $status = BulkRun::status($run, ProductFile::RUN_COUNTERS);
        abort_if($status === null, 404);

        return response()->json(['data' => $status]);
    }

    public function applyImport(string $token, ProductFile $file): RedirectResponse
    {
        Gate::authorize('catalog.manage');
        self::raiseMemoryLimit();
        $result = $file->apply($token);
        if ($result === null) {
            return redirect()->route('admin.catalog.products.index')->withErrors(['file' => __('catalog::messages.import_expired')]);
        }
        if (isset($result['queued'])) {
            // File lớn chạy nền: trang danh sách hiện tiến độ (hỏi lượt chạy theo id).
            return redirect()->route('admin.catalog.products.index', ['import_run' => $result['queued']])
                ->with('success', __('catalog::messages.import_queued', ['products' => $result['products']]));
        }
        $response = redirect()->route('admin.catalog.products.index')->with('success', __('catalog::messages.imported', ['created' => $result['created'], 'updated' => $result['updated']]));
        $errors = [];
        foreach (array_slice($result['errors'], 0, 30) as $index => $message) {
            $errors["import.{$index}"] = $message;
        }

        return $errors === [] ? $response : $response->withErrors($errors);
    }

    public function create(CategoryTreeQuery $tree): Response
    {
        Gate::authorize('catalog.manage');

        return $this->form(null, $tree);
    }

    public function store(ProductRequest $request, ProductService $products, AdminScreen $screen, VariantMatrix $matrix, VariantImages $images): RedirectResponse
    {
        $request->validate($screen->validationRules('product'));
        $fieldErrors = [];
        // `function … use (&…)` cả hai tầng: arrow fn chụp biến theo giá trị nên lỗi cột không ra được ngoài.
        $product = $this->orFormError(function () use ($screen, $products, $request, $matrix, $images, &$fieldErrors): Product {
            return $screen->saving('product', (array) $request->input('extensions', []), function () use ($products, $request, $matrix, $images, &$fieldErrors): Product {
                $product = $products->create($request->toInput());
                $fieldErrors = $this->saveVariants($product, $request, $matrix);
                $this->attachInitialImages($product, $request, $images);

                return $product;
            }, fn (mixed $product): int => $product->id);
        });

        return $this->withFieldErrors(redirect()->route('admin.catalog.products.edit', ['product' => $product->id])->with('success', __('catalog::messages.saved')), $fieldErrors);
    }

    public function edit(Product $product, CategoryTreeQuery $tree): Response
    {
        Gate::authorize('catalog.manage');

        $product->load(['translations', 'categories:id', 'attributeValues', 'options.type', 'optionValues', 'variants.gallery.media', 'commonImages', 'variants.optionValues.type.translations', 'variants.optionValues.translations', 'videos']);
        // SKU thuộc chính sản phẩm đang sửa (đã nạp trục và vị trí giá trị): gắn lại, không nạp lại sản phẩm cho SKU.
        $product->variants->each(fn (Variant $variant): Variant => $variant->setRelation('product', $product));

        return $this->form($product, $tree);
    }

    public function update(Product $product, ProductRequest $request, ProductService $products, AdminScreen $screen, VariantMatrix $matrix): RedirectResponse
    {
        $request->validate($screen->validationRules('product'));
        $fieldErrors = [];
        $this->orFormError(function () use ($screen, $product, $products, $request, $matrix, &$fieldErrors): void {
            $screen->saving('product', (array) $request->input('extensions', []), function () use ($product, $products, $request, $matrix, &$fieldErrors): Product {
                $product = $products->update($product, $request->toInput(), (int) $request->validated('lock_version'));
                $fieldErrors = $this->saveVariants($product, $request, $matrix);

                return $product;
            }, fn (): int => $product->id);
        });

        return $this->withFieldErrors(back()->with('success', __('catalog::messages.saved')), $fieldErrors);
    }

    public function destroy(Product $product, ProductService $products): RedirectResponse
    {
        Gate::authorize('catalog.manage');

        $products->delete($product);

        return redirect()->route('admin.catalog.products.index')->with('success', __('catalog::messages.deleted'));
    }

    /**
     * Gắn ảnh theo giá trị tuỳ chọn cho các SKU mang giá trị đó trong cùng transaction tạo sản phẩm.
     */
    private function attachInitialImages(Product $product, ProductRequest $request, VariantImages $images): void
    {
        /** @var list<array{value_id: int|string, media_ids: list<int|string>}> $groups */
        $groups = (array) $request->validated('variants.images', []);
        if ($groups === []) {
            return;
        }

        $variants = $product->variants()->with('optionValues:id')->get();
        foreach ($groups as $index => $group) {
            $variantIds = $variants->filter(fn (Variant $variant): bool => $variant->optionValues->contains('id', (int) $group['value_id']))->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
            if ($variantIds === []) {
                throw ValidationException::withMessages(["variants.images.{$index}" => __('catalog::messages.images_need_variant')]);
            }
            $images->attachToVariants($product, $variantIds, array_map('intval', $group['media_ids']));
        }
    }

    /**
     * Ma trận biến thể gửi kèm form sản phẩm (một nút Lưu, variant-matrix §3.2): lưu trong cùng transaction với sản phẩm — lỗi
     * của ma trận (SKU trùng, giá trị không thuộc trục…) huỷ cả lần lưu. Không gửi `variants` → không đổi biến thể.
     *
     * @return array<int, string> lỗi của cột góp vào theo SKU (phần Catalog vẫn lưu)
     */
    private function saveVariants(Product $product, Request $request, VariantMatrix $matrix): array
    {
        $input = $request->input('variants');
        if (! is_array($input)) {
            return [];
        }

        return $matrix->save($product, $input, fn (string $permission): bool => Gate::allows($permission))['field_errors'];
    }

    /**
     * @param  array<int, string>  $fieldErrors
     */
    private function withFieldErrors(RedirectResponse $response, array $fieldErrors): RedirectResponse
    {
        return $fieldErrors === [] ? $response : $response->withErrors(array_combine(
            array_map(fn (int $variantId): string => "variant.{$variantId}", array_keys($fieldErrors)),
            array_values($fieldErrors),
        ));
    }

    /** Cửa hàng có tiền tệ thứ hai (kể cả thị trường chưa bật): khi đó mới cần mã HS và mô tả hải quan. */
    private function sellsAbroad(): bool
    {
        return count(app(Markets::class)->currencies()) > 1;
    }

    /**
     * Nước của cửa hàng đứng đầu: hầu hết hàng làm trong nước.
     *
     * @return list<array{value: string, label: string}>
     */
    private function originCountries(): array
    {
        $options = Countries::options();
        usort($options, fn (array $a, array $b): int => ($b['value'] === Countries::store()) <=> ($a['value'] === Countries::store()));

        return $options;
    }

    private function form(?Product $product, CategoryTreeQuery $tree): Response
    {
        $attributes = $this->queries->attributes();
        $linkTypes = $this->queries->linkTypes();
        $videoDrivers = app(VideoDrivers::class);

        $optionTypes = $this->queries->optionTypes();
        $optionValueTypes = $optionTypes->flatMap(fn (OptionType $type) => $type->values)->mapWithKeys(fn (OptionValue $value): array => [$value->id => $value->option_type_id])->all();

        return Inertia::render('Catalog::Products/Form', [
            'baseUrl' => route('admin.catalog.products.index'),
            'linkTypesUrl' => route('admin.catalog.link-types.index'),
            'labels' => __('catalog::labels'),
            'defaultWeightGram' => DefaultWeight::grams(app(Settings::class)),
            // Ma trận biến thể (variant-matrix §3, ADR-045): trục của sản phẩm (1–3 loại tuỳ chọn + giá trị theo thứ tự), danh mục
            // loại tuỳ chọn để chọn trục, cột do module/plugin góp + giá trị theo SKU.
            'variantMatrix' => [
                ...app(VariantMatrix::class)->columns($product, fn (string $permission): bool => Gate::allows($permission)),
                // SKU đã phát sinh (đơn, giỏ, giữ hàng, tồn, bảng giá, đổi trả): quyết định chuyển về sản phẩm đơn được hay không.
                'used' => $product === null ? [] : app(VariantUsages::class)->used($product->variants->pluck('id')->map(fn (mixed $id): int => (int) $id)->all()),
                // Sản phẩm mới: sẵn trục Màu + Size (chỉ cần chọn giá trị; bỏ trục nếu không cần).
                'axes' => $product === null
                    ? $optionTypes->whereIn('code', [OptionType::COLOR, OptionType::SIZE])->sortBy(fn (OptionType $type): int => $type->code === OptionType::COLOR ? 0 : 1)
                        ->map(fn (OptionType $type): array => ['option_type_id' => $type->id, 'value_ids' => []])->values()->all()
                    : $product->options->map(fn (ProductOption $axis): array => [
                        'option_type_id' => $axis->option_type_id,
                        'value_ids' => $product->optionValues->filter(fn (ProductOptionValue $row): bool => $optionValueTypes[$row->option_value_id] === $axis->option_type_id)->pluck('option_value_id')->values()->all(),
                        // Ảnh nhãn của sản phẩm theo giá trị (id giá trị => id ảnh).
                        'labels' => (object) $product->optionValues->filter(fn (ProductOptionValue $row): bool => $row->image_media_id !== null && $optionValueTypes[$row->option_value_id] === $axis->option_type_id)
                            ->mapWithKeys(fn (ProductOptionValue $row): array => [$row->option_value_id => $row->image_media_id])->all(),
                    ])->values()->all(),
                'labelImages' => (object) ($product === null ? [] : $this->queries->mediaByIds($product->optionValues->pluck('image_media_id')->filter()->map(fn (mixed $id): int => (int) $id)->unique()->values()->all())
                    ->map(fn (Media $media): string => $media->url(160))->all()),
                'optionTypes' => $optionTypes->map(fn (OptionType $type): array => [
                    'id' => $type->id, 'code' => $type->code, 'name' => $type->translate('name') ?? $type->code, 'display_type' => $type->display_type->value,
                    'values' => $type->values->map(fn (OptionValue $value): array => ['id' => $value->id, 'code' => $value->code, 'name' => $value->label(), 'hex' => $value->hex, 'group' => $value->group])->all(),
                ])->values()->all(),
                // Tạo nhanh ngay trong form (không rời trang): loại tuỳ chọn, giá trị (`{type}` thay bằng id loại), thuộc tính.
                'urls' => [
                    'option_types' => route('admin.catalog.option-types.index'),
                    'option_type_store' => route('admin.catalog.option-types.store'),
                    'option_value_store' => str_replace('__TYPE__', '{type}', route('admin.catalog.option-types.values.store', ['optionType' => '__TYPE__'])),
                ],
            ],
            // Dữ liệu còn thiếu (A4) — danh sách chỉ hiện icon, chi tiết ở đây.
            // Thêm mới: mã gợi ý (ô để trống thì server dùng mã này lúc lưu).
            'suggestedProductCode' => $product === null ? ProductIdentifiers::suggestProductCode(app(Settings::class)) : null,
            'missing' => $product === null ? [] : array_map(fn (string $key): string => __(AdminQueries::MISSING[$key]), $this->queries->missingData([$product->id])[$product->id] ?? []),
            'product' => $product === null ? null : [
                'id' => $product->id,
                'product_code' => $product->product_code,
                'slug' => $product->slug,
                'status' => $product->status->value,
                'published_from' => $product->published_from?->format('Y-m-d\TH:i'),
                'published_to' => $product->published_to?->format('Y-m-d\TH:i'),
                'track_inventory' => $product->track_inventory,
                'customs' => ['hs_code' => $product->hs_code, 'origin_country' => $product->origin_country, 'description' => $product->customs_description],
                'lock_version' => $product->lock_version,
                'category_ids' => $product->categories->pluck('id')->all(),
                'primary_category_id' => $product->primary_category_id,
                'brand_id' => $product->brand_id,
                'translations' => $product->translationsByLocale(),
                'attributes' => $this->attributeFormValues($product, $attributes),
                'common_media_ids' => $product->commonImages->pluck('media_id')->all(),
                // SKU: giá trị theo thứ tự trục (id), ảnh của chính SKU (ADR-045).
                'variants' => $product->variants
                    ->sortBy(fn (Variant $variant): string => VariantOptions::sortKey($variant))
                    ->map(fn (Variant $variant): array => [
                        'id' => $variant->id,
                        'sku' => $variant->sku,
                        'barcode' => $variant->barcode,
                        'status' => $variant->status->value,
                        'weight_gram' => $variant->weight_gram,
                        'values' => array_map(fn (OptionValue $value): int => $value->id, VariantOptions::ordered($variant)),
                        'label' => implode(' / ', array_map(fn (OptionValue $value): string => $value->label(), VariantOptions::ordered($variant))),
                        'images' => $variant->gallery->map(fn (mixed $image): array => ['id' => $image->id, 'url' => $image->media->isVideo() ? ($image->media->posterUrl(400) ?? $image->media->url()) : $image->media->url(400), 'kind' => $image->media->kind()])->all(),
                    ])->values()->all(),
                'links' => $this->linkFormValues($product, $linkTypes),
                // Thẻ "Set gồm các món" (ADR-059): dòng = SKU, cột = món.
                'set' => app(ProductSetForm::class)->present($product),
                // Driver đã tắt/gỡ: vẫn liệt kê để gỡ được, storefront không hiện.
                'videos' => $product->videos->map(fn (Video $video): array => [
                    'id' => $video->id,
                    'driver' => $video->driver,
                    'reference' => $video->reference,
                    'title' => $video->title,
                    'available' => ($view = $videoDrivers->view($video)) !== null,
                    'watch_url' => $view['watch_url'] ?? null,
                    'thumbnail_url' => $view['thumbnail_url'] ?? null,
                ])->all(),
            ],
            // Khối dữ liệu hải quan (ADR-061 §8): chỉ hiện khi cửa hàng có tiền tệ thứ hai.
            'originCountries' => $this->originCountries(),
            'sellsAbroad' => $this->sellsAbroad(),
            'canManagePrices' => Gate::allows('pricing.manage'),
            'linkTypes' => $linkTypes->map(fn (LinkType $type): array => ['id' => $type->id, 'label' => $type->translate('name') ?? $type->code, 'is_active' => $type->is_active])->all(),
            'videoDrivers' => array_values(array_map(fn (mixed $driver): array => ['code' => $driver->code(), 'label' => $driver->label(), 'hint' => $driver->inputHint()], $videoDrivers->all())),
            'extensionSections' => app(AdminScreen::class)->formSections('product', $product?->id),
            // Thẻ số liệu của module khác (vd. Ordering: đã bán 30 ngày) — tải sau khung trang.
            'insights' => $product === null ? [] : Inertia::defer(fn (): array => app(AdminScreen::class)->insights('product', $product->id)),
            // Lưới tồn kho lọc theo sản phẩm (module Inventory — link theo tên route, Catalog không phụ thuộc Inventory).
            'stockUrl' => $product !== null && Route::has('admin.inventory.stock.index') && Gate::allows('inventory.view') ? route('admin.inventory.stock.index', ['product' => $product->product_code]) : null,
            'priceExplainUrl' => $product !== null && Route::has('admin.pricing.explain') && Gate::allows('pricing.view') ? route('admin.pricing.explain', ['q' => $product->product_code]) : null,
            'categories' => $tree->options(),
            'brands' => $this->queries->brands()->map(fn (Brand $brand): array => ['id' => $brand->id, 'label' => $brand->name])->all(),
            // Khối Thuộc tính luôn hiện (kể cả khi chưa có thuộc tính): tạo nhanh tại form, link tới trang quản lý.
            'attributeUrls' => ['index' => route('admin.catalog.attributes.index'), 'store' => route('admin.catalog.attributes.store')],
            'attributeDefinitions' => $attributes->map(fn (Attribute $attribute): array => [
                'id' => $attribute->id,
                'code' => $attribute->code,
                'name' => $attribute->translate('name'),
                'kind' => $attribute->kind->value,
                'input_type' => $attribute->input_type->value,
                'values' => $attribute->values->map(fn (mixed $value): array => ['id' => $value->id, 'label' => $value->translate('label')])->all(),
            ])->all(),
            'statuses' => array_column(ProductStatus::cases(), 'value'),
        ]);
    }

    /**
     * @param  Collection<int, Attribute>  $attributes
     * @return array<int, mixed>
     */
    private function attributeFormValues(Product $product, iterable $attributes): array
    {
        $rows = $product->attributeValues->groupBy('attribute_id');
        $values = [];
        foreach ($attributes as $attribute) {
            $group = $rows->get($attribute->id);
            $values[$attribute->id] = match ($attribute->input_type->value) {
                'multiselect' => $group?->pluck('attribute_value_id')->all() ?? [],
                'select' => $group?->first()?->attribute_value_id,
                'boolean' => $group?->first()?->value_bool,
                default => $group?->first()?->value_text,
            };
        }

        return $values;
    }

    /**
     * Sản phẩm liên kết mà sản phẩm này nhìn thấy, theo loại.
     *
     * @param  Collection<int, LinkType>  $linkTypes
     * @return list<array{type_id: int, name: string, products: list<array{id: int, product_code: string, name: string|null}>}>
     */
    private function linkFormValues(Product $product, Collection $linkTypes): array
    {
        $linked = app(ProductLinkService::class)->linkedProductIds($product->id);
        $products = $this->queries->productsByIds(array_merge([], ...array_values($linked)));

        return $linkTypes->filter(fn (LinkType $type): bool => isset($linked[$type->id]))
            ->map(fn (LinkType $type): array => [
                'type_id' => $type->id,
                'name' => $type->translate('name') ?? $type->code,
                'products' => array_values(array_filter(array_map(fn (int $id): ?array => $products->has($id)
                    ? ['id' => $id, 'product_code' => $products[$id]->product_code, 'name' => $products[$id]->translate('name')] : null, $linked[$type->id]))),
            ])->values()->all();
    }
}
