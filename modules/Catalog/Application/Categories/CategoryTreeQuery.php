<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Categories;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Collection;
use Modules\Catalog\Contracts\ContentImages;
use Modules\Catalog\Domain\CategoryStatus;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\Mediable;

/**
 * Đọc cây danh mục của cửa hàng (1 truy vấn + eager load, dựng cây trong bộ nhớ). Scoped: cây đã đọc được nhớ trong
 * request (layout và trang cùng cần cây); lưu/xoá danh mục thì `forget()` (CatalogServiceProvider).
 *
 * @phpstan-type CategoryNode array{id: int, parent_id: int|null, slug: string, name: string|null, description: string|null, meta_title: string|null, meta_description: string|null, status: string, position: int, depth: int, image_url: string|null, children: list<mixed>}
 */
final class CategoryTreeQuery
{
    /** @var array<string, list<CategoryNode>> */
    private array $memo = [];

    public function __construct(private readonly ContentImages $contentImages) {}

    public function forget(): void
    {
        $this->memo = [];
    }

    /**
     * @return list<CategoryNode>
     */
    public function tree(bool $activeOnly = false, ?string $locale = null): array
    {
        return $this->memo[($activeOnly ? 'active' : 'all').'|'.$locale] ??= $this->load($activeOnly, $locale);
    }

    /**
     * Cây đang hiện nếu request đã đọc; null = chưa đọc (không tự đọc).
     *
     * @return list<CategoryNode>|null
     */
    public function loadedActive(string $locale): ?array
    {
        return $this->memo["active|{$locale}"] ?? null;
    }

    /**
     * Danh mục đang hiện theo thứ tự duyệt cây (cha trước con), chỉ id, slug và tên — cho gợi ý tìm kiếm. Như `tree`: danh mục
     * có cha bị ẩn cũng bị ẩn theo.
     *
     * @return list<array{id: int, slug: string, name: string}>
     */
    public function activeNames(string $locale): array
    {
        $byParent = Category::query()
            ->with(['translations' => fn (Builder $query) => $query->select(['id', 'category_id', 'locale', 'name', 'slug'])])
            ->where('status', CategoryStatus::Active)
            ->orderBy('depth')->orderBy('position')->orderBy('id')
            ->get(['id', 'parent_id', 'slug'])
            ->groupBy(fn (Category $category): int => (int) $category->parent_id);
        $names = [];
        $walk = function (int $parentId) use (&$walk, &$names, $byParent, $locale): void {
            foreach ($byParent->get($parentId, []) as $category) {
                $names[] = ['id' => (int) $category->id, 'slug' => $category->slugFor($locale), 'name' => (string) $category->translate('name', $locale)];
                $walk((int) $category->id);
            }
        };
        $walk(0);

        return $names;
    }

    /** @return list<array{id: int, label: string}> */
    public function options(): array
    {
        return $this->flattenOptions($this->tree());
    }

    /**
     * @param  list<CategoryNode>  $nodes
     * @return list<array{id: int, label: string}>
     */
    private function flattenOptions(array $nodes): array
    {
        $options = [];
        foreach ($nodes as $node) {
            $options[] = ['id' => $node['id'], 'label' => str_repeat('— ', $node['depth'] - 1).($node['name'] ?? $node['slug'])];
            $options = [...$options, ...$this->flattenOptions($node['children'])];
        }

        return $options;
    }

    /**
     * @return list<CategoryNode>
     */
    private function load(bool $activeOnly, ?string $locale): array
    {
        $categories = Category::query()
            ->with(['translations', 'media.media'])
            ->when($activeOnly, fn (Builder $query) => $query->where('status', CategoryStatus::Active))
            ->orderBy('depth')
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        return $this->build($categories, $locale);
    }

    /**
     * @param  Collection<int, Category>  $categories
     * @return list<CategoryNode>
     */
    private function build(Collection $categories, ?string $locale): array
    {
        $nodes = [];
        $roots = [];
        $pairs = [];
        foreach ($categories as $category) {
            $mobile = $category->media->firstWhere('role', 'image-mobile');
            if ($mobile !== null) {
                $pairs[$category->id] = [
                    'desktop' => (int) $category->media->firstWhere('role', 'image')?->media_id,
                    'mobile' => (int) $mobile->media_id,
                ];
            }
        }
        $images = $this->contentImages->resolve($pairs);
        foreach ($categories as $category) {
            $nodes[$category->id] = $this->node($category, $locale);
            if (isset($images[$category->id])) {
                $nodes[$category->id]['responsive_image'] = $images[$category->id];
            }
        }

        // Duyệt ngược (sâu nhất, vị trí lớn nhất trước) để con được gắn vào cha đã hoàn chỉnh, giữ đúng thứ tự.
        foreach ($categories->reverse() as $category) {
            $parentId = $category->parent_id;
            if ($parentId !== null && isset($nodes[$parentId])) {
                array_unshift($nodes[$parentId]['children'], $nodes[$category->id]);
            }
        }

        foreach ($categories as $category) {
            // Danh mục mà cha bị ẩn (activeOnly) cũng bị ẩn theo.
            if ($category->parent_id === null) {
                $roots[] = $nodes[$category->id];
            }
        }

        return $roots;
    }

    /**
     * @return CategoryNode
     */
    private function node(Category $category, ?string $locale): array
    {
        /** @var Mediable|null $image */
        $image = $category->media->firstWhere('role', 'image');

        return [
            'id' => $category->id,
            'parent_id' => $category->parent_id,
            'slug' => $locale === null ? $category->slug : $category->slugFor($locale),
            'slugs' => $category->slugs(),
            'locales' => $category->translatedLocales(),
            'name' => $category->translate('name', $locale),
            'description' => $category->translate('description', $locale),
            'meta_title' => $category->translate('meta_title', $locale),
            'meta_description' => $category->translate('meta_description', $locale),
            'status' => $category->status->value,
            'position' => $category->position,
            'depth' => $category->depth,
            'image_url' => $image?->media->url(),
            'children' => [],
        ];
    }
}
