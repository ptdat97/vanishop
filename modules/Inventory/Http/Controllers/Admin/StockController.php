<?php

declare(strict_types=1);

namespace Modules\Inventory\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Extension\Contracts\AdminScreen;
use Modules\Extension\Contracts\Extensions;
use Modules\Inventory\Application\AdminQueries;
use Modules\Inventory\Application\LocationService;
use Modules\Inventory\Application\LowStockThreshold;
use Modules\Inventory\Application\MovementHistory;
use Modules\Inventory\Application\StockAdjustmentService;
use Modules\Inventory\Application\StockBulkEditor;
use Modules\Inventory\Application\StockBulkRun;
use Modules\Inventory\Application\StockCsv;
use Modules\Inventory\Application\StockGrid;
use Modules\Inventory\Application\StockQueries;
use Modules\Inventory\Contracts\StockPageLink;
use Modules\Inventory\Domain\MovementType;
use Modules\Inventory\Domain\ReductionCause;
use Modules\Inventory\Http\Requests\StockChangeRequest;
use Modules\Inventory\Persistence\Models\Location;
use Modules\Shared\Http\ListPage;
use Modules\Shared\Support\Countries;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class StockController
{
    public function __construct(private readonly AdminQueries $queries) {}

    public function home(): RedirectResponse
    {
        Gate::authorize('inventory.view');

        return redirect()->route('admin.inventory.stock.index');
    }

    /**
     * Lưới tồn: sản phẩm × kho (tìm theo tên/mã/SKU, lọc theo giá trị tuỳ chọn `opt[<loại>]`, hết hàng / sắp hết), sửa số trong ô, chọn nhiều để sửa
     * hàng loạt. `?product=` (link từ form sản phẩm) = đúng các variant của mã sản phẩm đó.
     */
    public function index(Request $request, StockGrid $grid, Extensions $extensions, LowStockThreshold $lowStock, AdminScreen $screen): Response
    {
        Gate::authorize('inventory.view');

        // Phân trang theo sản phẩm: mọi variant của một sản phẩm luôn cùng trang.
        $perPage = ListPage::perPage($request);
        $criteria = $this->criteria($request->query());
        $page = max(1, (int) $request->query('page', 1));
        $result = $grid->page([...$criteria, 'ids' => $screen->filterIds('stock', $criteria['ext'])], $page, $perPage);
        $canManageLocations = Gate::allows('inventory.locations.manage');
        // Nút của plugin (vd. vận hành kho — ADR-042): chỉ implementation của plugin đang bật.
        $links = $extensions->implementations(StockPageLink::TAG, StockPageLink::class, fn (StockPageLink $link): string => $link::class);
        $managed = array_filter($links, fn (StockPageLink $link): bool => $link->managesLocations());
        $online = array_filter($result['locations'], fn (Location $location): bool => $location->status === 'active' && $location->ships_online_orders);

        return Inertia::render('Inventory::Stock/Index', [
            // Việc hàng loạt chạy nền vừa gửi (L20): trang hỏi tiến độ tới khi xong rồi tải lại lưới.
            'bulkRun' => is_string($request->query('run')) && preg_match('/^[0-9a-z-]{36}$/', (string) $request->query('run')) === 1
                ? ['url' => route('admin.inventory.stock.runs.show', ['run' => (string) $request->query('run')])] : null,
            'labels' => __('inventory::labels'),
            'urls' => [
                'base' => route('admin.inventory.stock.index'),
                'batch' => route('admin.inventory.stock.batch'),
                'bulk' => route('admin.inventory.stock.bulk'),
                'change' => route('admin.inventory.stock.change'),
                'export' => route('admin.inventory.stock.export'),
                'import' => route('admin.inventory.stock.import'),
                'movements' => route('admin.inventory.movements.index'),
                // Danh mục tỉnh/thành cho form Kho chính (AddressDirectory của plugin, qua Storefront API); không có → nhập mã tay.
                'regions' => url('/api/storefront/v1/address/'.Countries::store().'/regions'),
                'locations' => array_values(array_filter(array_map(fn (StockPageLink $link): ?string => $link->url(), $managed)))[0] ?? null,
                'main_location' => $managed === [] && $canManageLocations && count($result['locations']) === 1 ? route('admin.inventory.stock.location', $result['locations'][0]->id) : null,
                'default_location' => $canManageLocations && $result['locations'] === [] ? route('admin.inventory.stock.default-location') : null,
            ],
            'query' => $criteria,
            'optionFilters' => $result['option_filters'],
            'pagination' => ListPage::counted($page, $perPage, $result['total_products']),
            'variantTotal' => $result['total_variants'],
            'threshold' => $lowStock->value(),
            'warnings' => ['no_location' => $result['locations'] === [], 'no_online_location' => $result['locations'] !== [] && $online === []],
            'mainLocation' => count($result['locations']) === 1 ? $result['locations'][0]->only(['id', 'name', 'address', 'region_code', 'lock_version']) : null,
            'locations' => array_map(fn (Location $location): array => [
                'id' => $location->id, 'code' => $location->code, 'name' => $location->name,
                'external' => ! $location->managesOnHand(), 'online' => $location->status === 'active' && $location->ships_online_orders,
            ], $result['locations']),
            'products' => $result['products'],
            'canAdjust' => Gate::allows('inventory.adjust'),
            'reductionCauses' => ReductionCause::selectable(),
            // Cột/lọc/thao tác hàng loạt/công cụ của plugin theo SKU (EP v3 X1) — vd. cột "Hàng đang về", nhập tồn của hãng.
            'extensions' => $screen->listProps('stock', array_merge([], ...array_map(fn (array $product): array => array_map(fn (array $variant): int => (int) $variant['id'], $product['variants']), $result['products'])), $criteria['ext']),
        ]);
    }

    /**
     * Sửa hàng loạt tại một kho: các SKU đã chọn (`variant_ids`) hoặc mọi SKU khớp bộ lọc (`all` + điều kiện lọc).
     */
    public function bulk(Request $request, StockGrid $grid, StockBulkEditor $editor, StockQueries $queries, AdminScreen $screen): RedirectResponse
    {
        Gate::authorize('inventory.adjust');
        $data = $request->validate([
            'location_id' => ['required', 'integer'],
            'action' => ['required', Rule::in(StockBulkEditor::ACTIONS)],
            'quantity' => ['required', 'integer', 'min:-100000', 'max:1000000'],
            ...StockChangeRequest::reasonRules($request->input('action'), $request->input('quantity'), $request->input('cause'), ['adjust']),
            'all' => ['boolean'],
            'variant_ids' => ['exclude_if:all,true', 'required', 'array', 'min:1', 'max:'.StockBulkEditor::MAX_VARIANTS],
            'variant_ids.*' => ['integer'],
            'criteria' => ['nullable', 'array'],
        ]);
        if ($data['action'] !== 'adjust' && $data['quantity'] < 0) {
            throw ValidationException::withMessages(['quantity' => __('inventory::messages.bulk_negative')]);
        }
        $location = collect($queries->locations())->firstWhere('id', (int) $data['location_id']);
        abort_if($location === null, 404);

        $criteria = $this->criteria((array) ($data['criteria'] ?? []));
        $ids = ($data['all'] ?? false) ? $grid->variantIds([...$criteria, 'ids' => $screen->filterIds('stock', $criteria['ext'])]) : array_map('intval', $data['variant_ids']);
        if (count($ids) > StockBulkEditor::MAX_VARIANTS) {
            throw ValidationException::withMessages(['changes' => __('inventory::messages.bulk_too_many', ['count' => count($ids), 'max' => StockBulkEditor::MAX_VARIANTS])]);
        }
        $cause = StockChangeRequest::cause($data['cause'] ?? null);
        $reason = trim((string) ($data['reason'] ?? '')) ?: ($cause === null ? __('inventory::messages.bulk_reason') : '');
        if (count($ids) > StockBulkRun::SYNC_LIMIT) {
            // Lô lớn chạy nền (L20): về lưới tồn, trang hiện tiến độ của lượt chạy.
            $run = $editor->queue($location, $ids, $data['action'], (int) $data['quantity'], $reason, $cause);

            return redirect()->route('admin.inventory.stock.index', ['run' => $run])->with('success', __('inventory::messages.bulk_queued', ['count' => count($ids)]));
        }
        $result = $editor->apply($location, $ids, $data['action'], (int) $data['quantity'], $reason, cause: $cause);

        $response = back()->with('success', __('inventory::messages.bulk_done', ['updated' => $result['updated'], 'unchanged' => $result['unchanged'], 'location' => $location->code]));

        return $result['skipped'] === 0 ? $response : $response->withErrors(['changes' => __('inventory::messages.bulk_skipped', ['count' => $result['skipped']])]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{q: string, product: string, filter: string, options: array<string, string>, ext: array<array-key, string>}
     */
    private function criteria(array $input): array
    {
        $filter = (string) ($input['filter'] ?? 'all');

        return [
            'q' => trim((string) ($input['q'] ?? '')), 'product' => trim((string) ($input['product'] ?? '')),
            'filter' => in_array($filter, StockGrid::FILTERS, true) ? $filter : 'all',
            'options' => array_filter(array_map(fn (mixed $code): string => trim(is_scalar($code) ? (string) $code : ''), array_slice((array) ($input['opt'] ?? $input['options'] ?? []), 0, 3, true)), fn (string $code): bool => $code !== '' && mb_strlen($code) <= 32),
            // Bộ lọc của plugin (EP v3 X1): `plugin:key` => giá trị.
            'ext' => array_filter((array) ($input['ext'] ?? []), fn (mixed $value): bool => is_string($value) && $value !== ''),
        ];
    }

    /**
     * Lưu nhiều ô tồn một lần (như kiểm kê). Ô mà tồn đã đổi sau khi mở trang (`expected` khác) không bị ghi đè.
     */
    public function batch(Request $request, StockAdjustmentService $stock, StockQueries $queries): RedirectResponse
    {
        Gate::authorize('inventory.adjust');
        $data = $request->validate([
            'changes' => ['required', 'array', 'min:1', 'max:500'],
            'changes.*.location_id' => ['required', 'integer'],
            'changes.*.variant_id' => ['required', 'integer'],
            'changes.*.on_hand' => ['required', 'integer', 'min:0', 'max:1000000'],
            'changes.*.expected' => ['required', 'integer'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $locations = collect($queries->locations())->keyBy('id');
        $reason = trim((string) ($data['reason'] ?? '')) ?: __('inventory::messages.batch_reason');
        $updated = 0;
        $conflicts = 0;
        foreach ($data['changes'] as $change) {
            $location = $locations->get((int) $change['location_id']);
            abort_if($location === null, 404);
            $outcome = $stock->count($location, (int) $change['variant_id'], (int) $change['on_hand'], $reason, (int) $change['expected']);
            if ($outcome === StockAdjustmentService::CONFLICT) {
                $conflicts++;
            } elseif ($outcome === StockAdjustmentService::UPDATED) {
                $updated++;
            }
        }

        $response = back()->with('success', __('inventory::messages.batch_saved', ['updated' => $updated]));

        return $conflicts === 0 ? $response : $response->withErrors(['changes' => __('inventory::messages.batch_conflicts', ['count' => $conflicts])]);
    }

    /**
     * Cửa hàng chưa có kho → tạo "Kho chính" (nút ở trang tồn kho).
     */
    /**
     * Kho chính của cửa hàng một kho (ADR-042): chỉ tên, địa chỉ, tỉnh. Loại kho, khả năng, ưu tiên, authority ngoài và
     * thêm kho thuộc plugin vani.warehouse.
     */
    public function updateLocation(int $location, Request $request, LocationService $locations): RedirectResponse
    {
        Gate::authorize('inventory.locations.manage');
        $record = $this->queries->location($location);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'region_code' => ['nullable', 'string', 'max:16'],
            'lock_version' => ['required', 'integer', 'min:0'],
        ]);
        $locations->save(Arr::except($data, 'lock_version'), $record, (int) $data['lock_version']);

        return back()->with('success', __('inventory::messages.saved'));
    }

    public function defaultLocation(LocationService $locations): RedirectResponse
    {
        Gate::authorize('inventory.locations.manage');
        $created = $locations->ensureDefault();

        return back()->with('success', $created === null ? __('inventory::messages.default_exists') : __('inventory::messages.default_created', ['name' => $created->name]));
    }

    public function export(Request $request, StockCsv $csv, StockQueries $queries): StreamedResponse
    {
        Gate::authorize('inventory.view');
        $location = $request->filled('location') ? collect($queries->locations())->firstWhere('code', (string) $request->query('location')) : null;

        return response()->streamDownload(function () use ($csv, $location): void {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF"); // Excel đọc đúng tiếng Việt
            foreach ($csv->export($location) as $row) {
                fputcsv($out, $row, ',', '"', '');
            }
            fclose($out);
        }, 'ton-kho-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Tải file .xlsx hoặc CSV → trang xem trước chênh lệch (chưa ghi gì).
     */
    public function import(Request $request, StockCsv $csv, StockQueries $queries): Response
    {
        Gate::authorize('inventory.adjust');
        $data = $request->validate([
            'file' => ['required', 'file', 'max:2048', 'extensions:xlsx,csv,txt'],
            'location_id' => ['nullable', 'integer'],
        ]);
        $location = isset($data['location_id']) ? collect($queries->locations())->firstWhere('id', (int) $data['location_id']) : null;
        $file = $request->file('file');
        $preview = $csv->preview($file->getRealPath(), $file->getClientOriginalName(), $location);

        return Inertia::render('Inventory::Stock/Import', [
            'preview' => $preview,
            'statusLabels' => __('inventory::labels.import_status'),
            'urls' => ['back' => route('admin.inventory.stock.index'), 'apply' => $preview['token'] === null ? null : route('admin.inventory.stock.import.apply', $preview['token'])],
        ]);
    }

    /** Tiến độ + kết quả của việc hàng loạt chạy nền (Admin hỏi định kỳ tới khi xong) — L20. */
    public function run(string $run, StockBulkRun $runs): JsonResponse
    {
        Gate::authorize('inventory.view');
        $status = $runs->status($run);
        abort_if($status === null, 404);

        return response()->json(['data' => $status]);
    }

    public function applyImport(string $token, StockCsv $csv): RedirectResponse
    {
        Gate::authorize('inventory.adjust');
        $result = $csv->apply($token);
        if ($result['run'] !== null) {
            return redirect()->route('admin.inventory.stock.index', ['run' => $result['run']])->with('success', __('inventory::messages.import_queued'));
        }
        $response = redirect()->route('admin.inventory.stock.index')->with('success', __('inventory::messages.import_applied', ['updated' => $result['updated']]));

        return $result['conflicts'] === 0 ? $response : $response->withErrors(['changes' => __('inventory::messages.import_conflicts', ['count' => $result['conflicts']])]);
    }

    public function change(StockChangeRequest $request, VariantDirectory $variants, StockAdjustmentService $stock, StockQueries $queries): RedirectResponse
    {
        $variantId = (int) $request->validated('variant_id');
        $variant = $variants->find([$variantId])[$variantId] ?? null;
        $location = collect($queries->locations())->firstWhere('id', (int) $request->validated('location_id'));
        abort_if($variant === null || $location === null, 404);

        $quantity = (int) $request->validated('quantity');
        $reason = (string) $request->validated('reason');

        match ((string) $request->validated('action')) {
            'adjust' => $stock->adjust($location, $variantId, $quantity, $reason, StockChangeRequest::cause($request->validated('cause'))),
            'count' => $stock->count($location, $variantId, $quantity, $reason),
            'safety' => $stock->setSafetyStock($location, $variantId, max(0, $quantity)),
            // Không tới được: StockChangeRequest chỉ nhận ba thao tác trên.
            default => throw new InvalidArgumentException('Thao tác tồn kho không hỗ trợ.'),
        };

        return back()->with('success', __('inventory::messages.adjusted'));
    }

    public function movements(Request $request, VariantDirectory $variants, MovementHistory $history, StockQueries $queries): Response
    {
        Gate::authorize('inventory.view');

        $data = $request->validate([
            'location' => ['nullable', 'integer', 'min:1'],
            'type' => ['nullable', Rule::enum(MovementType::class)],
        ]);
        $variantId = (int) $request->query('variant');
        $variant = $variants->find([$variantId])[$variantId] ?? null;
        abort_if($variant === null, 404);

        $locationId = isset($data['location']) ? (int) $data['location'] : null;
        $type = isset($data['type']) ? MovementType::from($data['type']) : null;
        $page = $history->page($variantId, $locationId, $type, ListPage::perPage($request));

        return Inertia::render('Inventory::Stock/Movements', [
            'baseUrl' => route('admin.inventory.movements.index'),
            'backUrl' => route('admin.inventory.stock.index', ['product' => $variant->productCode]),
            'variant' => ['id' => $variantId, 'sku' => $variant->sku, 'product_code' => $variant->productCode],
            'filters' => ['location' => $locationId, 'type' => $type?->value],
            'locations' => array_map(fn (Location $location): array => ['id' => $location->id, 'label' => "{$location->code} · {$location->name}"], $queries->locations()),
            'types' => __('inventory::labels.movement_type'),
            'pagination' => ListPage::props($page),
            'movements' => $page->items(),
        ]);
    }
}
