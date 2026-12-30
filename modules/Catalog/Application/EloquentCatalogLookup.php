<?php

declare(strict_types=1);

namespace Modules\Catalog\Application;

use Illuminate\Database\Eloquent\Builder;
use Modules\Catalog\Application\Categories\CategoryTreeQuery;
use Modules\Catalog\Application\Products\StorefrontProductQuery;
use Modules\Catalog\Application\Search\SearchTextMatch;
use Modules\Catalog\Contracts\CatalogLookup;
use Modules\Catalog\Domain\PublishWindow;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Shared\Contracts\PageCacheTags;
use Modules\Shared\Domain\Text\VietnameseText;

final class EloquentCatalogLookup implements CatalogLookup
{
    /** @var array<string, array{id: int, slug?: string, name: string, visible?: bool}|null> */
    private array $visibleMemo = [];

    /** @var array<int, ProductCollection|null> bộ sưu tập đang hiện đã đọc trong request; null = không có hoặc đang ẩn */
    private array $collections = [];

    public function __construct(
        private readonly CategoryTreeQuery $categories,
        private readonly PageCacheTags $pageTags,
        private readonly StorefrontProductQuery $products,
    ) {}

    public function visible(string $kind, array $ids, string $locale): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }

        $missing = array_values(array_filter($ids, fn (int $id): bool => ! array_key_exists("{$locale}|{$kind}|{$id}", $this->visibleMemo)));
        if ($missing !== []) {
            $found = match ($kind) {
                'category' => $this->visibleCategories($missing, $locale),
                'collection' => array_values(array_map(
                    fn (ProductCollection $collection): array => ['id' => $collection->id, 'slug' => $collection->slugFor($locale), 'name' => (string) $collection->translate('name', $locale)],
                    $this->activeCollections($missing),
                )),
                'brand' => array_values(array_map(fn (Brand $brand): array => [
                    'id' => $brand->id,
                    'slug' => $brand->slug,
                    'name' => (string) $brand->translate('name', $locale),
                ], array_filter($this->products->brandsByIds($missing), fn (Brand $brand): bool => $brand->status === Brand::ACTIVE))),
                'product' => $this->visibleProducts($missing, $locale),
            };
            $byId = array_column($found, null, 'id');
            foreach ($missing as $id) {
                $this->visibleMemo["{$locale}|{$kind}|{$id}"] = $byId[$id] ?? null;
            }
        }

        $visible = [];
        foreach ($ids as $id) {
            $item = $this->visibleMemo["{$locale}|{$kind}|{$id}"];
            if ($item !== null) {
                $visible[$id] = $item;
            }
        }

        return $visible;
    }

    public function collectionCovers(array $ids): array
    {
        // Đổi ảnh bìa hoặc ẩn bộ sưu tập thì trang đang hiện ảnh này phải dựng lại.
        $this->pageTags->add(PageCacheTags::CATALOG_TAXONOMY);
        if ($ids === []) {
            return [];
        }

        return array_map(
            fn (ProductCollection $collection): array => [
                'desktop' => (int) $collection->image_media_id,
                ...($collection->image_mobile_media_id === null ? [] : ['mobile' => $collection->image_mobile_media_id]),
            ],
            array_filter($this->activeCollections($ids), fn (ProductCollection $collection): bool => $collection->image_media_id !== null),
        );
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, ProductCollection>
     */
    private function activeCollections(array $ids): array
    {
        $missing = array_values(array_filter($ids, fn (int $id): bool => ! array_key_exists($id, $this->collections)));
        if ($missing !== []) {
            $found = ProductCollection::query()->with('translations')->whereIn('id', $missing)->where('status', 'active')->get()->keyBy('id');
            foreach ($missing as $id) {
                $this->collections[$id] = $found->get($id);
            }
        }

        return array_filter(array_intersect_key($this->collections, array_fill_keys($ids, true)));
    }

    public function adminCategories(array $ids, string $locale): array
    {
        if ($ids === []) {
            return [];
        }

        return Category::query()->whereIn('id', $ids)->with('translations')->get()
            ->mapWithKeys(fn (Category $category): array => [$category->id => [
                'id' => $category->id,
                'name' => (string) $category->translate('name', $locale),
                'visible' => $category->status->value === 'active',
            ]])->all();
    }

    public function search(string $kind, string $query, string $locale, int $limit = 20): array
    {
        $tokens = VietnameseText::tokens($query);

        return match ($kind) {
            'category' => $this->searchByTranslation(Category::query(), $tokens, $locale, $limit, fn (Category $category): bool => $category->status->value === 'active'),
            'collection' => $this->searchByTranslation(ProductCollection::query(), $tokens, $locale, $limit, fn (ProductCollection $collection): bool => $collection->status === 'active'),
            'brand' => Brand::query()->with('translations')
                ->when($tokens !== [], fn (Builder $builder) => $builder->where(fn (Builder $where) => $where
                    ->whereHas('translations', fn (Builder $translation) => $translation->where('name', 'like', '%'.addcslashes(trim($query), '%_\\').'%'))
                    ->orWhere('code', 'like', '%'.addcslashes(trim($query), '%_\\').'%')))
                ->orderBy('code')->limit($limit)->get()
                ->map(fn (Brand $brand): array => ['id' => $brand->id, 'name' => $brand->translate('name', $locale), 'visible' => $brand->status === Brand::ACTIVE])->all(),
            'product' => Product::query()->with('translations')
                ->when($tokens !== [], fn (Builder $builder) => SearchTextMatch::apply($builder, $tokens, 'search_text'))
                ->orderByDesc('updated_at')->limit($limit)->get()
                ->map(fn (Product $product): array => [
                    'id' => $product->id,
                    'name' => trim(($product->translate('name', $locale) ?? '').' · '.$product->product_code, ' ·'),
                    'visible' => PublishWindow::isVisible($product->status, $product->publishWindow(), new \DateTimeImmutable),
                ])->all(),
        };
    }

    /**
     * Danh mục hiển thị = chính nó và mọi danh mục cha đang hiện (cùng quy tắc với cây danh mục storefront).
     *
     * @param  list<int>  $ids
     * @return list<array{id: int, slug: string, name: string}>
     */
    private function visibleCategories(array $ids, string $locale): array
    {
        $wanted = array_flip($ids);
        $found = [];
        $walk = function (array $nodes) use (&$walk, &$found, $wanted): void {
            foreach ($nodes as $node) {
                if (isset($wanted[(int) $node['id']])) {
                    $found[] = ['id' => (int) $node['id'], 'slug' => (string) $node['slug'], 'name' => (string) $node['name']];
                }
                $walk($node['children'] ?? []);
            }
        };
        $walk($this->categories->tree(activeOnly: true, locale: $locale));

        return $found;
    }

    /**
     * @param  list<int>  $ids
     * @return list<array{id: int, slug: string, name: string}>
     */
    private function visibleProducts(array $ids, string $locale): array
    {
        return $this->products->visibleReferences($ids, $locale);
    }

    /**
     * Tìm trên bản dịch `name` (danh mục, bộ sưu tập) — so khớp không dấu theo từng từ.
     *
     * @param  Builder<Category>|Builder<ProductCollection>  $builder
     * @param  list<string>  $tokens
     * @param  callable(mixed): bool  $visible
     * @return list<array{id: int, name: string, visible: bool}>
     */
    private function searchByTranslation(Builder $builder, array $tokens, string $locale, int $limit, callable $visible): array
    {
        $rows = $builder->with('translations')->orderBy('id')->get()
            ->map(fn (Category|ProductCollection $model): array => ['id' => (int) $model->id, 'name' => (string) ($model->translate('name', $locale) ?? $model->slug), 'visible' => $visible($model)])
            ->filter(function (array $row) use ($tokens): bool {
                $haystack = implode(' ', VietnameseText::tokens($row['name']));
                foreach ($tokens as $token) {
                    if (! str_contains($haystack, $token)) {
                        return false;
                    }
                }

                return true;
            });

        return array_slice($rows->values()->all(), 0, $limit);
    }
}
