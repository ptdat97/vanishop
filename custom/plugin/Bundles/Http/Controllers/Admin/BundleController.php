<?php

declare(strict_types=1);

namespace Plugin\Bundles\Http\Controllers\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\CatalogLookup;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Promotion\Contracts\ManagedPromotions;
use Modules\Shared\Contracts\RichText;
use Modules\Shared\Http\ListPage;
use Modules\Shared\Http\ListSort;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Shared\Support\StoreClock;
use Modules\Shared\Support\StoreLocale;
use Plugin\Bundles\Application\Bundles;
use Plugin\Bundles\BundlesServiceProvider;
use Plugin\Bundles\Domain\BundleConfig;
use Plugin\Bundles\Persistence\Bundle;
use Plugin\Bundles\Persistence\BundleItem;

/**
 * Admin → Sản phẩm → Combo: danh sách, tạo/sửa/xoá combo. Lưu combo cũng cập nhật khuyến mãi tương ứng ở Khuyến mãi.
 */
final class BundleController
{
    /** Bộ lọc trạng thái (L100): đang chạy, bật nhưng ngoài thời gian, tắt — như cột Trạng thái. */
    private const array STATES = ['running', 'outside_period', 'off'];

    public function __construct(
        private readonly Bundles $bundles,
        private readonly CatalogLookup $catalog,
        private readonly MediaDirectory $media,
        private readonly VariantDirectory $variants,
    ) {}

    public function index(Request $request, ManagedPromotions $promotions): Response
    {
        Gate::authorize('bundles.view');
        $now = now()->getTimestamp();
        $promotionIds = Gate::allows('promotion.view') ? $promotions->ids(BundlesServiceProvider::ID) : [];
        $locale = StoreLocale::default();
        $search = trim((string) $request->query('q', ''));
        $like = '%'.addcslashes($search, '%_\\').'%';
        $state = in_array($request->query('state'), self::STATES, true) ? (string) $request->query('state') : '';
        $sort = ListSort::fromRequest($request, ['name' => 'search_name', 'discount_percent' => 'discount_basis_points']);
        $query = Bundle::query()->withCount('items')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner->where('slug', 'like', $like)->orWhere('search_name', 'like', $like)))
            ->when($state !== '', fn (Builder $query) => $this->whereState($query, $state, now()));
        $page = ($sort === null ? $query->orderBy('position')->orderByDesc('id') : $sort->apply($query))->paginate(ListPage::perPage($request))->withQueryString();

        return Inertia::render('Bundles::Index', [
            'filters' => ['q' => $search, 'state' => $state],
            'sort' => $sort?->toArray(),
            'pagination' => ListPage::props($page),
            'bundles' => $page->getCollection()->map(fn (Bundle $bundle): array => [
                'id' => $bundle->id,
                'name' => $bundle->text('name', $locale),
                'slug' => $bundle->slug,
                'items_count' => $bundle->items_count,
                'discount_percent' => intdiv($bundle->discount_basis_points, 100),
                'active' => $bundle->active,
                'running' => $bundle->isRunningAt($now),
                'period' => array_values(array_filter([StoreClock::format($bundle->starts_at), StoreClock::format($bundle->ends_at)])),
                'edit_url' => route('admin.plugins.vani-bundles.edit', $bundle->id),
                'promotion_url' => isset($promotionIds[(string) $bundle->id]) ? route('admin.promotion.promotions.edit', $promotionIds[(string) $bundle->id]) : null,
            ])->all(),
            'bundleUrls' => [
                'create' => route('admin.plugins.vani-bundles.create'),
                'storefront' => LocalizedUrls::route('storefront.p.vani-bundles.index'),
            ],
            'can' => ['manage' => Gate::allows('bundles.manage')],
        ]);
    }

    /**
     * Cùng điều kiện với `Bundle::isRunningAt()`.
     *
     * @param  Builder<Bundle>  $query
     */
    private function whereState(Builder $query, string $state, Carbon $now): void
    {
        $running = fn (Builder $inner) => $inner->where('active', true)
            ->where(fn (Builder $starts) => $starts->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn (Builder $ends) => $ends->whereNull('ends_at')->orWhere('ends_at', '>', $now));
        match ($state) {
            'off' => $query->where('active', false),
            'outside_period' => $query->where('active', true)->whereNot($running),
            default => $query->where($running),
        };
    }

    public function create(): Response
    {
        Gate::authorize('bundles.manage');

        return $this->form(null);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('bundles.manage');
        $bundle = $this->bundles->save($this->validated($request));

        return redirect()->route('admin.plugins.vani-bundles.edit', $bundle->id)->with('success', __('vani-bundles::texts.saved'));
    }

    public function edit(Bundle $bundle): Response
    {
        Gate::authorize('bundles.view');

        return $this->form($bundle->load('items'));
    }

    public function update(Request $request, Bundle $bundle): RedirectResponse
    {
        Gate::authorize('bundles.manage');
        $this->bundles->save($this->validated($request, $bundle), $bundle);

        return back()->with('success', __('vani-bundles::texts.saved'));
    }

    public function destroy(Bundle $bundle): RedirectResponse
    {
        Gate::authorize('bundles.manage');
        $this->bundles->delete($bundle);

        return redirect()->route('admin.plugins.vani-bundles.index')->with('success', __('vani-bundles::texts.deleted'));
    }

    public function products(Request $request): JsonResponse
    {
        Gate::authorize('bundles.manage');
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:120']]);

        return response()->json(['data' => array_map(fn (array $product): array => [
            'value' => (string) $product['id'],
            'label' => $product['name'].($product['visible'] ? '' : __('vani-bundles::texts.hidden')),
        ], $this->catalog->search('product', $validated['q'] ?? '', StoreLocale::default()))]);
    }

    private function form(?Bundle $bundle): Response
    {
        $locale = StoreLocale::default();
        $productIds = $bundle?->items->pluck('product_id')->all() ?? [];
        $visible = $this->catalog->visible('product', $productIds, $locale);

        return Inertia::render('Bundles::Form', [
            'bundle' => $bundle === null ? null : [
                'id' => $bundle->id,
                'slug' => $bundle->slug,
                'name' => $bundle->text('name', $locale),
                'description' => $bundle->text('description', $locale),
                'image_media_id' => $bundle->image_media_id,
                'discount_percent' => intdiv($bundle->discount_basis_points, 100),
                'active' => $bundle->active,
                'starts_at' => StoreClock::toInput($bundle->starts_at),
                'ends_at' => StoreClock::toInput($bundle->ends_at),
                'position' => $bundle->position,
                'items' => $bundle->items->map(fn (BundleItem $item): array => [
                    'product_id' => $item->product_id,
                    'label' => $visible[$item->product_id]['name'] ?? $this->hiddenLabel($item->product_id),
                    'quantity' => $item->quantity,
                ])->all(),
            ],
            'limits' => ['min_items' => BundleConfig::MIN_ITEMS, 'max_items' => BundleConfig::MAX_ITEMS, 'max_quantity' => BundleConfig::MAX_QUANTITY,
                'min_percent' => BundleConfig::MIN_BASIS_POINTS / 100, 'max_percent' => BundleConfig::MAX_BASIS_POINTS / 100],
            'bundleUrls' => [
                'index' => route('admin.plugins.vani-bundles.index'),
                'save' => $bundle === null ? route('admin.plugins.vani-bundles.store') : route('admin.plugins.vani-bundles.update', $bundle->id),
                'delete' => $bundle === null ? null : route('admin.plugins.vani-bundles.destroy', $bundle->id),
                'products' => route('admin.plugins.vani-bundles.products'),
            ],
            'can' => ['manage' => Gate::allows('bundles.manage')],
        ]);
    }

    private function hiddenLabel(int $productId): string
    {
        return '#'.$productId.__('vani-bundles::texts.hidden');
    }

    /**
     * @return array{slug: string, name: string, description: ?string, image_media_id: ?int, discount_percent: int, active: bool, starts_at: ?Carbon, ends_at: ?Carbon, position: int, items: list<array{product_id: int, quantity: int}>}
     */
    private function validated(Request $request, ?Bundle $bundle = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('plg_bundles', 'slug')->ignore($bundle?->id)],
            'description' => RichText::rules(500),
            'image_media_id' => ['nullable', 'integer', 'min:1'],
            'discount_percent' => ['required', 'integer', 'min:'.(BundleConfig::MIN_BASIS_POINTS / 100), 'max:'.(BundleConfig::MAX_BASIS_POINTS / 100)],
            'active' => ['required', 'boolean'],
            'starts_at' => ['nullable', 'date_format:'.StoreClock::INPUT_FORMAT],
            'ends_at' => ['nullable', 'date_format:'.StoreClock::INPUT_FORMAT],
            'position' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'items' => ['required', 'array', 'list', 'min:'.BundleConfig::MIN_ITEMS, 'max:'.BundleConfig::MAX_ITEMS],
            'items.*' => ['required', 'array:product_id,quantity'],
            'items.*.product_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.BundleConfig::MAX_QUANTITY],
        ], ['items.min' => __('vani-bundles::texts.min_items', ['count' => BundleConfig::MIN_ITEMS]), 'items.*.product_id.distinct' => __('vani-bundles::texts.distinct_items')]);

        $imageId = isset($data['image_media_id']) ? (int) $data['image_media_id'] : null;
        if ($imageId !== null) {
            $image = $this->media->find([$imageId])[$imageId] ?? null;
            if ($image === null || ! str_starts_with($image->mimeType, 'image/')) {
                throw ValidationException::withMessages(['image_media_id' => __('storefront::texts.page_blocks.choose_image')]);
            }
        }

        $known = $this->variants->ofProducts(array_map(fn (array $item): int => (int) $item['product_id'], $data['items']));
        foreach (array_values($data['items']) as $index => $item) {
            if (! isset($known[(int) $item['product_id']])) {
                throw ValidationException::withMessages(["items.{$index}.product_id" => __('vani-bundles::texts.unknown_product')]);
            }
        }

        return [
            'slug' => $data['slug'],
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'image_media_id' => $imageId,
            'discount_percent' => (int) $data['discount_percent'],
            'active' => (bool) $data['active'],
            'starts_at' => empty($data['starts_at']) ? null : StoreClock::fromInput((string) $data['starts_at']),
            'ends_at' => empty($data['ends_at']) ? null : StoreClock::fromInput((string) $data['ends_at']),
            'position' => (int) ($data['position'] ?? 0),
            'items' => array_map(fn (array $item): array => ['product_id' => (int) $item['product_id'], 'quantity' => (int) $item['quantity']], array_values($data['items'])),
        ];
    }
}
