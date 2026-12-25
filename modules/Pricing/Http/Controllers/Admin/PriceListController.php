<?php

declare(strict_types=1);

namespace Modules\Pricing\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Extension\Contracts\AdminScreen;
use Modules\Extension\Contracts\PluginDirectory;
use Modules\Pricing\Application\AdminQueries;
use Modules\Pricing\Application\BulkBasePrice;
use Modules\Pricing\Application\ListPriceSync;
use Modules\Pricing\Application\PriceListFile;
use Modules\Pricing\Application\PriceListService;
use Modules\Pricing\Application\PriceListWorkspace;
use Modules\Pricing\Application\PriceOverview;
use Modules\Pricing\Contracts\CustomerGroupDirectory;
use Modules\Pricing\Contracts\Data\PriceQuotaRule;
use Modules\Pricing\Contracts\PriceQuotas;
use Modules\Pricing\Domain\PriceListType;
use Modules\Pricing\Http\Requests\BulkPricesRequest;
use Modules\Pricing\Http\Requests\PriceListRequest;
use Modules\Pricing\Http\Requests\PricesRequest;
use Modules\Pricing\Persistence\Models\PriceList;
use Modules\Shared\Http\BulkResult;
use Modules\Shared\Http\ListPage;
use Modules\Shared\Support\DelimitedSpreadsheetRows;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\SimpleXlsx;
use Modules\Shared\Support\SpreadsheetRows;
use Modules\Shared\Support\StoreClock;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class PriceListController
{
    public function __construct(private readonly AdminQueries $queries) {}

    public function home(): RedirectResponse
    {
        Gate::authorize('pricing.view');

        return redirect()->route('admin.pricing.price-lists.index');
    }

    public function index(PriceOverview $overview): Response
    {
        Gate::authorize('pricing.view');

        $lists = $this->queries->priceListsWithUsage();
        $groupNames = array_column(app(CustomerGroupDirectory::class)->groups(), 'name', 'id');

        return Inertia::render('Pricing::PriceLists/Index', [
            'baseUrl' => route('admin.pricing.price-lists.index'),
            // A5: tổng quan giá đang chạy — đợt đang chạy/sắp bắt đầu, SKU thiếu giá niêm yết, cảnh báo (giá vốn…).
            'overview' => $this->overview($overview),
            'labels' => __('pricing::labels'),
            'priceLists' => $lists
                ->map(fn (PriceList $list): array => [
                    'id' => $list->id,
                    'code' => $list->code,
                    'name' => $list->name,
                    'type' => $list->type->value,
                    'currency' => $list->currency_code,
                    'customer_group' => $groupNames[$list->customer_group_id] ?? null,
                    'priority' => $list->priority,
                    'status' => $list->status,
                    'state' => PriceListWorkspace::state($list),
                    'starts_at' => StoreClock::format($list->starts_at),
                    'ends_at' => StoreClock::format($list->ends_at),
                    'prices_count' => $list->prices_count,
                    'managed' => $list->isManaged() ? ['owner' => $list->managed_by, 'url' => $list->managedUrl()] : null,
                ])->all(),
            'canManage' => Gate::allows('pricing.manage'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function overview(PriceOverview $overview): array
    {
        $summary = $overview->summary();
        $summary['missing_base']['samples'] = array_map(fn (array $sample): array => [...$sample, 'url' => route('admin.catalog.products.edit', $sample['product_id'])], $summary['missing_base']['samples']);

        return $summary;
    }

    public function create(): Response
    {
        Gate::authorize('pricing.manage');

        return $this->form(null);
    }

    public function store(PriceListRequest $request, PriceListService $service): RedirectResponse
    {
        $list = $service->save($request->toData());
        $this->saveQuota($list, $request, $service);

        // Tạo xong vào thẳng trang làm việc để thêm sản phẩm.
        return redirect()->route('admin.pricing.price-lists.prices', ['priceList' => $list->id])->with('success', __('pricing::messages.created'));
    }

    public function edit(PriceList $priceList): Response|RedirectResponse
    {
        Gate::authorize('pricing.manage');
        // Do plugin quản lý: sửa ở màn hình của plugin; plugin tắt → trang làm việc chỉ xem.
        if ($priceList->isManaged()) {
            return redirect()->to($priceList->managedUrl() ?? route('admin.pricing.price-lists.prices', $priceList));
        }

        return $this->form($priceList);
    }

    public function update(PriceList $priceList, PriceListRequest $request, PriceListService $service): RedirectResponse
    {
        $this->ensureNotManaged($priceList);
        $service->save($request->toData(), $priceList, (int) $request->validated('lock_version'));
        $this->saveQuota($priceList, $request, $service);

        return back()->with('success', __('pricing::messages.saved'));
    }

    public function destroy(PriceList $priceList, PriceListService $service): RedirectResponse
    {
        Gate::authorize('pricing.manage');
        $this->ensureNotManaged($priceList);
        $service->delete($priceList);

        return redirect()->route('admin.pricing.price-lists.index')->with('success', __('pricing::messages.deleted'));
    }

    /** Cho Admin tắt bảng giá của plugin đang tắt (L79). */
    public function deactivate(PriceList $priceList, PriceListService $service, PluginDirectory $plugins): RedirectResponse
    {
        Gate::authorize('pricing.manage');
        if (! $priceList->isManaged() || ($plugins->find((string) $priceList->managed_by)->enabled ?? false)) {
            abort(403);
        }
        $service->deactivate($priceList);

        return back()->with('success', __('pricing::messages.deactivated'));
    }

    /**
     * Trang làm việc của bảng giá (đợt 1): mọi SKU trong bảng (tìm, phân trang), sửa giá trong ô, chọn nhiều để áp giá
     * hàng loạt hoặc gỡ; thêm sản phẩm. `?product=` (đường dẫn cũ) được hiểu như ô tìm.
     */
    public function prices(PriceList $priceList, Request $request, PriceListWorkspace $workspace, AdminScreen $screen, PluginDirectory $plugins, MoneyFormatter $money): Response
    {
        Gate::authorize('pricing.view');
        $extensionFilters = array_filter((array) $request->query('ext', []), 'is_string');
        $text = trim((string) ($request->query('q') ?? $request->query('product', '')));
        $perPage = ListPage::perPage($request);
        $page = $workspace->rows($priceList, $text, max(1, (int) $request->query('page', 1)), $perPage, route('admin.pricing.price-lists.prices', $priceList), $screen->filterIds('price_list_item', $extensionFilters));

        return Inertia::render('Pricing::PriceLists/Prices', [
            'baseUrl' => route('admin.pricing.price-lists.index'),
            'labels' => __('pricing::labels'),
            'priceList' => [
                'id' => $priceList->id, 'code' => $priceList->code, 'name' => $priceList->name, 'type' => $priceList->type->value,
                'state' => PriceListWorkspace::state($priceList),
                'starts_at' => StoreClock::format($priceList->starts_at), 'ends_at' => StoreClock::format($priceList->ends_at),
            ],
            'q' => $text,
            'rows' => $page->items(),
            'pagination' => ListPage::props($page),
            'summary' => $workspace->summary($priceList),
            'capPercent' => intdiv($workspace->capBasisPoints(), 100),
            // Giá niêm yết ở tiền tệ cửa hàng sửa ở sản phẩm (form, ma trận, danh sách sản phẩm) — trang bảng giá chỉ xem.
            'readOnly' => $priceList->code === ListPriceSync::BASE_CODE || $priceList->isManaged(),
            // Ô nhập và số tiền trên trang theo tiền tệ của bảng giá (ADR-061), không theo tiền tệ cửa hàng.
            'money' => $money->rules($priceList->currency_code, app()->getLocale()),
            'foreign' => $priceList->isForeign(),
            'missing' => $workspace->missingCount($priceList),
            'coreModes' => $workspace->coreModes($priceList),
            'managed' => $priceList->isManaged() ? [
                'owner' => $priceList->managed_by,
                'url' => $priceList->managedUrl(),
                'plugin_enabled' => $plugins->find((string) $priceList->managed_by)->enabled ?? false,
            ] : null,
            'productsUrl' => route('admin.catalog.products.index'),
            // Cột/lọc/thao tác/công cụ của plugin theo SKU (EP v3 X1) — vd. cột giá vốn/biên lợi nhuận.
            'extensions' => $screen->listProps('price_list_item', array_column($page->items(), 'variant_id'), $extensionFilters),
            'skuPickerFilters' => $screen->filters('variant'),
            // Cách tính / làm tròn của plugin cho "Áp giá…" (EP v3 X4).
            'bulkOptions' => $workspace->pluginOptions($priceList),
            // Từ danh sách sản phẩm "Đưa vào bảng giá…": sản phẩm đã chọn, mở sẵn hộp thoại cách tính giá.
            'addProductIds' => $priceList->code === ListPriceSync::BASE_CODE ? [] : $this->productIdsFromQuery((string) $request->query('add', '')),
            'canManage' => Gate::allows('pricing.manage'),
        ]);
    }

    /**
     * Tìm sản phẩm để thêm vào bảng giá (JSON cho hộp thoại "Thêm sản phẩm").
     */
    /**
     * Danh sách sản phẩm → "Đưa vào bảng giá…" (thao tác hàng loạt của Pricing trên danh sách sản phẩm): mở trang làm việc của bảng giá đã chọn
     * với các sản phẩm đó, hộp thoại cách tính giá mở sẵn (xem trước trước khi áp).
     */
    public function addProducts(Request $request): RedirectResponse
    {
        Gate::authorize('pricing.manage');
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer', 'min:1'],
            'price_list_id' => ['required', 'integer', Rule::exists('price_lists', 'id')->whereNot('type', PriceListType::Base->value)->whereNull('managed_by')],
        ]);

        return redirect()->route('admin.pricing.price-lists.prices', ['priceList' => (int) $data['price_list_id'], 'add' => implode(',', array_unique(array_map('intval', $data['ids'])))]);
    }

    public function candidates(PriceList $priceList, Request $request, PriceListWorkspace $workspace, AdminScreen $screen): JsonResponse
    {
        Gate::authorize('pricing.manage');
        $this->ensureEditable($priceList);
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'ext' => ['nullable', 'array']]);
        $only = $screen->filterIds('variant', array_filter((array) ($data['ext'] ?? []), 'is_string'));

        return response()->json(['data' => $workspace->candidates($priceList, (string) ($data['q'] ?? ''), $only)]);
    }

    public function previewBulk(PriceList $priceList, BulkPricesRequest $request, PriceListWorkspace $workspace): JsonResponse
    {
        return response()->json(['data' => $this->bulkPreview($priceList, $request, $workspace)]);
    }

    public function previewBulkFromProducts(BulkPricesRequest $request, PriceListWorkspace $workspace, MoneyFormatter $money): JsonResponse
    {
        $list = $this->queries->priceList((int) $request->validated('price_list_id'));
        $preview = $this->bulkPreview($list, $request, $workspace);
        $summary = $preview['summary'];
        $warnings = (array) __('pricing::labels.bulk.warnings');
        $details = [];
        foreach ($summary['warnings'] as $code => $count) {
            $details[] = __('pricing::messages.bulk_preview_warning', ['label' => $warnings[$code] ?? $code, 'count' => $count]);
        }

        $format = fn (?int $amount): string => $amount === null ? '—' : $money->formatAmount($amount, (string) $list->currency_code);
        $changedRows = array_filter($preview['rows'], fn (array $row): bool => $row['new_amount'] !== null && $row['current_amount'] !== $row['new_amount']);
        foreach (array_slice($changedRows, 0, 8) as $row) {
            $details[] = "{$row['sku']}: {$format($row['current_amount'])} → {$format($row['new_amount'])}";
        }

        return response()->json([
            'message' => __('pricing::messages.product_list_bulk_preview', ['list' => $list->name, 'total' => $summary['total'], 'changed' => $summary['changed'], 'skipped' => $summary['skipped']]),
            'details' => $details,
            'warning' => $summary['warnings'] !== [],
            'can_apply' => $summary['changed'] > 0,
        ]);
    }

    /**
     * @return array{rows: list<array<string, mixed>>, summary: array{total: int, changed: int, skipped: int, warnings: array<string, int>}}
     */
    private function bulkPreview(PriceList $list, BulkPricesRequest $request, PriceListWorkspace $workspace): array
    {
        $this->ensureEditable($list);

        return $workspace->preview($list, $request->variantIds($list, $workspace), $request->rule(), $request->pluginMode(), $request->pluginRounding(), $request->value());
    }

    public function applyBulkFromProducts(BulkPricesRequest $request, PriceListWorkspace $workspace): RedirectResponse
    {
        return $this->applyBulk($this->queries->priceList((int) $request->validated('price_list_id')), $request, $workspace);
    }

    public function applyBulk(PriceList $priceList, BulkPricesRequest $request, PriceListWorkspace $workspace): RedirectResponse
    {
        $this->ensureEditable($priceList);
        $result = $workspace->apply($priceList, $request->variantIds($priceList, $workspace), $request->rule(), $request->pluginMode(), $request->pluginRounding(), $request->value());
        $message = __('pricing::messages.bulk_applied', ['count' => $result['changed']]);
        if ($result['skipped'] > 0) {
            $message .= ' '.__('pricing::messages.bulk_skipped', ['count' => $result['skipped']]);
        }

        return back()->with('success', $message);
    }

    public function removePrices(PriceList $priceList, Request $request, PriceListWorkspace $workspace): RedirectResponse
    {
        Gate::authorize('pricing.manage');
        $this->ensureEditable($priceList);
        $ids = (array) $request->validate(['variant_ids' => ['required', 'array', 'max:'.PriceListWorkspace::MAX_BULK], 'variant_ids.*' => ['integer', 'min:1']])['variant_ids'];

        return back()->with('success', __('pricing::messages.bulk_removed', ['count' => $workspace->remove($priceList, array_map('intval', $ids))]));
    }

    /**
     * Xuất bảng giá ra Excel — cũng là mẫu để nhập lại (sửa cột Giá / Giá gạch).
     */
    public function export(PriceList $priceList, PriceListFile $file): BinaryFileResponse
    {
        Gate::authorize('pricing.view');
        $path = tempnam(sys_get_temp_dir(), 'vani-price-list-').'.xlsx';
        SimpleXlsx::write($path, $file->export($priceList), 'Bang gia');

        return response()->download($path, "bang-gia-{$priceList->code}-".now(StoreClock::timezone())->format('Ymd-Hi').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /**
     * Nhập giá từ file (.xlsx/.csv) hoặc dòng dán từ Excel: cột SKU + Giá (+ Giá gạch) → trang xem trước, chưa ghi gì.
     */
    public function import(PriceList $priceList, Request $request, PriceListFile $file): Response
    {
        Gate::authorize('pricing.manage');
        $this->ensureEditable($priceList);
        $data = $request->validate([
            'file' => ['required_without:text', 'prohibits:text', 'nullable', 'file', 'max:5120', 'extensions:xlsx,csv,txt'],
            'text' => ['required_without:file', 'nullable', 'string', 'max:200000'],
        ]);
        $field = $request->hasFile('file') ? 'file' : 'text';
        try {
            $rows = $field === 'file' ? SpreadsheetRows::fromUpload($request->file('file')) : DelimitedSpreadsheetRows::parse($data['text']);
        } catch (\RuntimeException $exception) {
            throw ValidationException::withMessages([$field => $exception->getMessage()]);
        }
        $preview = $file->preview($priceList, $rows, $field === 'file' ? $request->file('file')->getClientOriginalName() : __('pricing::messages.import_pasted'));

        return Inertia::render('Pricing::PriceLists/Import', [
            'priceList' => ['name' => $priceList->name, 'currency' => $priceList->currency_code],
            'preview' => Arr::except($preview, 'token'),
            'statusLabels' => __('pricing::labels.import_status'),
            'urls' => [
                'back' => route('admin.pricing.price-lists.prices', $priceList),
                'apply' => $preview['token'] === null ? null : route('admin.pricing.price-lists.import.apply', [$priceList, $preview['token']]),
            ],
        ]);
    }

    /** Ghi các giá đã xem trước; giá vừa bị người khác đổi được báo lại, không ghi đè. */
    public function applyImport(PriceList $priceList, string $token, PriceListFile $file): RedirectResponse
    {
        Gate::authorize('pricing.manage');
        $this->ensureEditable($priceList);
        $redirect = redirect()->route('admin.pricing.price-lists.prices', $priceList);
        $done = $file->apply($priceList, $token);
        if ($done === null) {
            return $redirect->withErrors(['business' => __('pricing::messages.import_expired')]);
        }
        $result = new BulkResult;
        foreach (['conflicts' => 'import_skip_conflict', 'missing' => 'import_skip_missing'] as $group => $reason) {
            foreach ($done[$group] as $sku) {
                $result->skip($sku, __("pricing::messages.{$reason}"));
            }
        }

        return $result->flash($redirect, __('pricing::messages.imported', ['changed' => $done['changed']]));
    }

    public function updatePrices(PriceList $priceList, PricesRequest $request, PriceListService $service): RedirectResponse
    {
        $this->ensureEditable($priceList);
        $count = $service->setPrices($priceList, $request->rows());

        return back()->with('success', __('pricing::messages.prices_saved', ['count' => $count]));
    }

    /**
     * `?add=1,2,3` (từ "Đưa vào bảng giá…") → id sản phẩm, tối đa 200.
     *
     * @return list<int>
     */
    private function productIdsFromQuery(string $value): array
    {
        $ids = array_filter(array_map('intval', explode(',', $value)), fn (int $id): bool => $id > 0);

        return array_slice(array_values(array_unique($ids)), 0, 200);
    }

    /**
     * Giá niêm yết ở tiền tệ cửa hàng chỉ sửa ở sản phẩm (một chỗ sửa): form/ma trận biến thể, sửa trong ô và "Đổi giá" ở danh sách sản phẩm.
     */
    private function ensureEditable(PriceList $list): void
    {
        if ($list->code === ListPriceSync::BASE_CODE) {
            throw ValidationException::withMessages(['business' => __('pricing::messages.base_read_only')]);
        }
        $this->ensureNotManaged($list);
    }

    private function saveQuota(PriceList $list, PriceListRequest $request, PriceListService $service): void
    {
        if ($list->type !== PriceListType::Base) {
            ['limit' => $limit, 'per_customer' => $perCustomer] = $request->quota();
            $service->saveListQuota($list, $limit, $perCustomer);
        }
    }

    /** Bảng giá do plugin quản lý (ManagedPriceLists): Admin chỉ xem. */
    private function ensureNotManaged(PriceList $list): void
    {
        if ($list->isManaged()) {
            throw ValidationException::withMessages(['business' => __('pricing::messages.managed_read_only')]);
        }
    }

    private function form(?PriceList $list): Response
    {
        $quota = $list === null ? null : collect(app(PriceQuotas::class)->status($list->id))->firstWhere('scope', PriceQuotaRule::SCOPE_LIST);

        return Inertia::render('Pricing::PriceLists/Form', [
            'baseUrl' => route('admin.pricing.price-lists.index'),
            'labels' => __('pricing::labels'),
            'priceList' => $list === null ? null : [
                'id' => $list->id,
                'code' => $list->code,
                'name' => $list->name,
                'type' => $list->type->value,
                'currency' => $list->currency_code,
                'deletable' => $list->code !== ListPriceSync::BASE_CODE,
                'customer_group_id' => $list->customer_group_id,
                'priority' => $list->priority,
                'recurrence' => $list->recurrence,
                'starts_at' => StoreClock::toInput($list->starts_at),
                'ends_at' => StoreClock::toInput($list->ends_at),
                'status' => $list->status,
                'lock_version' => $list->lock_version,
                'quota_limit' => $quota?->limit,
                'quota_per_customer' => $quota?->perCustomerLimit,
                'quota_sold' => $quota?->sold,
            ],
            // Bảng niêm yết giữ loại; bảng khác chọn Sale hoặc Thành viên.
            'types' => $list?->type === PriceListType::Base ? [PriceListType::Base->value] : [PriceListType::Sale->value, PriceListType::Member->value],
            // Tiền tệ chọn lúc tạo; ô chỉ hiện khi có thị trường dùng tiền tệ khác (ADR-061).
            'currencies' => $list === null ? $this->queries->currencyOptions() : [],
            'defaultPriorities' => array_combine(array_column(PriceListType::cases(), 'value'), array_map(fn (PriceListType $type): int => $type->defaultPriority(), PriceListType::cases())),
            'customerGroups' => app(CustomerGroupDirectory::class)->groups(),
        ]);
    }

    /**
     * Đổi giá niêm yết nhiều sản phẩm (danh sách sản phẩm → "Đổi giá", 0.3.103; tới 2000 sản phẩm khớp bộ lọc — A5). `ids` là
     * product id.
     */
    public function bulkBasePrice(Request $request, BulkBasePrice $prices): RedirectResponse
    {
        Gate::authorize('pricing.manage');
        $data = $this->bulkBasePriceInput($request);
        $result = $prices->apply($data['ids'], $data['mode'], $data['value'], $data['strike']);

        return back()->with('success', __('pricing::messages.bulk_prices_changed', $result));
    }

    /**
     * Xem trước "Đổi giá" (A5): chưa ghi gì — câu tóm tắt cho hộp xác nhận (số SKU, khoảng giá cũ → mới, SKU bỏ qua, cảnh báo)
     * và vài dòng mẫu.
     */
    public function previewBulkBasePrice(Request $request, BulkBasePrice $prices, MoneyFormatter $money): JsonResponse
    {
        Gate::authorize('pricing.manage');
        $data = $this->bulkBasePriceInput($request);
        $preview = $prices->preview($data['ids'], $data['mode'], $data['value'], $data['strike']);
        $currency = (string) $prices->baseList()->currency_code;
        $format = fn (?int $amount): string => $amount === null ? '—' : $money->formatAmount($amount, $currency);
        $range = fn (array $range): string => $range['min'] === $range['max'] ? $format($range['min']) : $format($range['min']).' – '.$format($range['max']);
        $message = __('pricing::messages.bulk_preview', ['products' => $preview['products'], 'variants' => $preview['variants'], 'old' => $range($preview['old']), 'new' => $range($preview['new'])]);
        if ($preview['skipped'] > 0) {
            $message .= ' '.__('pricing::messages.bulk_preview_skipped', ['count' => $preview['skipped']]);
        }
        $details = [
            ...array_map(fn (string $label, int $count): string => __('pricing::messages.bulk_preview_warning', ['label' => $label, 'count' => $count]), array_keys($preview['warnings']), $preview['warnings']),
            ...array_map(fn (array $sample): string => "{$sample['sku']}: {$format($sample['old'])} → {$format($sample['new'])}", $preview['samples']),
        ];

        return response()->json(['message' => $message, 'details' => $details, 'warning' => $preview['warnings'] !== []]);
    }

    /**
     * @return array{ids: list<int>, mode: string, value: int, strike: bool}
     */
    private function bulkBasePriceInput(Request $request): array
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:2000'], 'ids.*' => ['integer', 'min:1'],
            'mode' => ['required', Rule::in(BulkBasePrice::MODES)],
            'value' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'strike' => ['nullable', 'boolean'],
        ]);

        return ['ids' => array_values(array_unique(array_map('intval', $data['ids']))), 'mode' => $data['mode'], 'value' => (int) $data['value'], 'strike' => (bool) ($data['strike'] ?? false)];
    }

    /**
     * Đặt nhanh giá niêm yết của mọi size cho một sản phẩm từ danh sách sản phẩm.
     */
    public function setProductBasePrice(int $productId, Request $request, BulkBasePrice $prices, VariantDirectory $variants): RedirectResponse
    {
        Gate::authorize('pricing.manage');
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
        ]);

        abort_unless(array_key_exists($productId, $variants->ofProducts([$productId])), 404);

        $result = $prices->apply([$productId], 'set', (int) $data['amount'], false);

        return back()->with('success', __('pricing::messages.bulk_prices_changed', $result));
    }
}
