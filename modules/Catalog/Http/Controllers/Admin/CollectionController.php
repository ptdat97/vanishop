<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Application\AdminQueries;
use Modules\Catalog\Application\Categories\CategoryTreeQuery;
use Modules\Catalog\Application\Collections\CollectionRules;
use Modules\Catalog\Application\Collections\CollectionService;
use Modules\Catalog\Http\Requests\Admin\CollectionRequest;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Extension\Contracts\AdminScreen;

/**
 * Bộ sưu tập thủ công và tự động.
 */
final class CollectionController
{
    use ConvertsDomainErrors;

    public function __construct(private readonly AdminQueries $queries, private readonly CategoryTreeQuery $tree) {}

    public function index(): Response
    {
        Gate::authorize('catalog.view');
        $collections = $this->queries->collections();
        $images = $this->queries->mediaByIds($collections->pluck('image_media_id')->filter()->map(fn (mixed $id): int => (int) $id)->values()->all());

        return Inertia::render('Catalog::Collections/Index', [
            'baseUrl' => route('admin.catalog.collections.index'),
            'labels' => __('catalog::labels'),
            'collections' => $collections->map(fn (ProductCollection $collection): array => [
                'id' => $collection->id,
                'slug' => $collection->slug,
                'name' => $collection->translate('name'),
                'status' => $collection->status,
                'image_url' => $collection->image_media_id === null ? null : $images->get($collection->image_media_id)?->url(200),
                'products_count' => (int) $collection->getAttribute('products_count'),
                'automatic' => $collection->rules !== null,
            ])->all(),
            'canManage' => Gate::allows('catalog.manage'),
        ]);
    }

    public function create(AdminScreen $screen): Response
    {
        Gate::authorize('catalog.manage');

        return $this->form(null, $screen);
    }

    public function store(CollectionRequest $request, CollectionService $collections, AdminScreen $screen): RedirectResponse
    {
        $request->validate($screen->validationRules('collection'));
        $collection = $this->orFormError(fn () => $screen->saving('collection', (array) $request->input('extensions', []),
            fn () => $collections->save($request->toData(), $request->productCodes()), fn (ProductCollection $collection): int => $collection->id));

        return redirect()->route('admin.catalog.collections.edit', ['collection' => $collection->id])->with('success', __('catalog::messages.saved'));
    }

    public function edit(ProductCollection $collection, AdminScreen $screen): Response
    {
        Gate::authorize('catalog.manage');

        $collection->load('translations')->loadCount('products');
        if ($collection->rules === null) {
            $collection->load('products');
        }

        return $this->form($collection, $screen);
    }

    public function preview(Request $request, CollectionRules $rules): JsonResponse
    {
        Gate::authorize('catalog.manage');
        $data = $request->validate(CollectionRequest::membershipRules(required: true));

        return response()->json($rules->preview($rules->fromInput($data['rules'])));
    }

    public function update(ProductCollection $collection, CollectionRequest $request, CollectionService $collections, AdminScreen $screen): RedirectResponse
    {
        $request->validate($screen->validationRules('collection'));
        $this->orFormError(fn () => $screen->saving('collection', (array) $request->input('extensions', []),
            fn () => $collections->save($request->toData(), $request->productCodes(), $collection, (int) $request->validated('lock_version')), fn (): int => $collection->id));

        return back()->with('success', __('catalog::messages.saved'));
    }

    public function destroy(ProductCollection $collection, CollectionService $collections): RedirectResponse
    {
        Gate::authorize('catalog.manage');
        $collections->delete($collection);

        return redirect()->route('admin.catalog.collections.index')->with('success', __('catalog::messages.deleted'));
    }

    private function form(?ProductCollection $collection, AdminScreen $screen): Response
    {
        $rules = app(CollectionRules::class);

        return Inertia::render('Catalog::Collections/Form', [
            'baseUrl' => route('admin.catalog.collections.index'),
            'labels' => __('catalog::labels'),
            'previewUrl' => route('admin.catalog.collections.preview'),
            'productsUrl' => $collection === null ? null : route('admin.catalog.products.index', ['collection' => $collection->id]),
            'ruleOptions' => [
                'categories' => $this->tree->options(),
                'brands' => $this->queries->brands()->map(fn (Brand $brand): array => ['id' => $brand->id, 'label' => $brand->name])->all(),
                ...$this->queries->collectionRuleOptions(),
            ],
            'collection' => $collection === null ? null : [
                'id' => $collection->id,
                'slug' => $collection->slug,
                'status' => $collection->status,
                'position' => $collection->position,
                'image_media_id' => $collection->image_media_id,
                'image_mobile_media_id' => $collection->image_mobile_media_id,
                'lock_version' => $collection->lock_version,
                'translations' => $collection->translationsByLocale(),
                'rules' => $collection->rules === null ? null : [...$collection->rules, ...$rules->manualCodes($collection->rules)],
                'product_codes' => $collection->rules === null ? $collection->products->pluck('product_code')->implode("\n") : '',
                'products_count' => (int) $collection->getAttribute('products_count'),
            ],
            'extensionSections' => $screen->formSections('collection', $collection?->id),
        ]);
    }
}
