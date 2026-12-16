<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Categories;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Application\Collections\CollectionRules;
use Modules\Catalog\Application\Media\MediaLibrary;
use Modules\Catalog\Application\Search\ProductListingProjector;
use Modules\Catalog\Application\StaleRecord;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Catalog\Domain\Category\CategoryCycle;
use Modules\Catalog\Domain\Category\CategoryHasChildren;
use Modules\Catalog\Domain\Category\CategoryPath;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\Media;
use Modules\Catalog\Persistence\Models\Mediable;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Shared\Contracts\RichText;

/**
 * Use case danh mục. Mỗi thao tác là một transaction; path/depth của cả cây con được giữ đúng.
 */
final class CategoryService
{
    public function __construct(private readonly AuditLogger $audit, private readonly MediaLibrary $media, private readonly ProductListingProjector $listing, private readonly CollectionRules $rules) {}

    public function create(CategoryInput $input): Category
    {
        return DB::transaction(function () use ($input): Category {
            $parent = $this->parentOrNull($input->parentId);

            $category = Category::query()->create([
                'parent_id' => $parent?->id,
                'slug' => $input->slug,
                'status' => $input->status,
                'position' => $input->position,
                'path' => '/0/',
                'depth' => 1,
            ]);

            $path = $parent === null ? CategoryPath::root($category->id) : $parent->categoryPath()->child($category->id);
            $category->forceFill(['path' => $path->toString(), 'depth' => $path->depth()])->save();
            $this->syncDescriptions($category, $input->translations);
            $this->syncImage($category, $input);

            $this->audit->record('catalog.category.created', 'category', $category->id, ['slug' => $category->slug]);

            return $category;
        });
    }

    /**
     * Sửa nội dung; nếu đổi danh mục cha thì di chuyển cả cây con.
     */
    public function update(Category $category, CategoryInput $input, int $expectedLockVersion): Category
    {
        return DB::transaction(function () use ($category, $input, $expectedLockVersion): Category {
            $this->bumpLockVersion($category, $expectedLockVersion);

            if ($input->parentId !== $category->parent_id) {
                $this->moveSubtree($category, $input->parentId);
                // Facet danh mục lưu cả danh mục cha: sản phẩm trong cây con dựng lại theo cây mới.
                // Không `refresh()`: sẽ xoá `parent_id`/`path` mới vừa đặt ở `$category` trước khi lưu.
                $subtree = Category::query()->where('path', 'like', $category->path.'%')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
                $this->listing->projectLater($this->listing->productsInCategories($subtree));
            }

            $category->forceFill([
                'slug' => $input->slug,
                'status' => $input->status,
                'position' => $input->position,
            ])->save();
            $this->syncDescriptions($category, $input->translations);
            $this->syncImage($category, $input);

            $this->audit->record('catalog.category.updated', 'category', $category->id, ['slug' => $category->slug, 'parent_id' => $category->parent_id]);

            return $category->refresh();
        });
    }

    /** @param  array<string, array{name: string, description?: string|null, meta_title?: string|null, meta_description?: string|null}>  $translations */
    private function syncDescriptions(Category $category, array $translations): void
    {
        foreach ($translations as &$fields) {
            if (isset($fields['description'])) {
                $fields['description'] = RichText::sanitize($fields['description']);
            }
        }
        unset($fields);
        $category->syncTranslations($translations);
        $ids = $category->translations()->pluck('description')->flatMap(fn (?string $description): array => RichText::mediaIds($description ?? ''))->unique()->values()->all();
        app(MediaDirectory::class)->syncUsages($category->getMorphClass(), $category->id, 'rich-text', $ids);
    }

    /**
     * Ảnh danh mục chọn từ Thư viện ảnh; chọn lại đúng ảnh đang dùng thì giữ nguyên (cả mô tả alt).
     */
    private function syncImage(Category $category, CategoryInput $input): void
    {
        if ($input->replacesMobileImage || ($input->replacesImage && $input->imageMediaId === null)) {
            if ($input->mobileImageMediaId === null) {
                $this->media->detach($category, 'image-mobile');
            } else {
                $mobile = Media::query()->find($input->mobileImageMediaId)
                    ?? throw ValidationException::withMessages(['image_mobile_media_id' => __('catalog::messages.media_not_found')]);
                $this->media->attachSingle($category, 'image-mobile', $mobile);
            }
        }
        if (! $input->replacesImage) {
            return;
        }
        if ($input->imageMediaId === null) {
            $this->media->detach($category, 'image');

            return;
        }
        $current = Mediable::query()->where('mediable_type', $category->getMorphClass())->where('mediable_id', $category->id)->where('role', 'image')->value('media_id');
        if ((int) $current === $input->imageMediaId) {
            return;
        }
        $media = Media::query()->find($input->imageMediaId)
            ?? throw ValidationException::withMessages(['image_media_id' => __('catalog::messages.media_not_found')]);
        $this->media->attachSingle($category, 'image', $media);
    }

    public function delete(Category $category): void
    {
        DB::transaction(function () use ($category): void {
            // Khoá dòng danh mục trước khi kiểm tra con: tạo/chuyển danh mục con vào đây khoá dòng cha (`parentOrNull`) nên chờ
            // lần xoá xong (rồi báo không thấy cha), hoặc lần xoá chờ con được tạo xong rồi mới đếm.
            Category::query()->whereKey($category->id)->lockForUpdate()->firstOrFail();
            if (Category::query()->where('parent_id', $category->id)->exists()) {
                throw new CategoryHasChildren;
            }

            $products = $this->listing->productsInCategories([$category->id]);
            $touched = $this->rules->releaseReference('category_ids', $category->id, 'category');
            $this->reassignPrimaryCategory($category->id);
            $category->media()->delete();
            $category->delete();
            $this->listing->projectLater(array_values(array_unique([...$products, ...$touched])));

            $this->audit->record('catalog.category.deleted', 'category', $category->id, ['slug' => $category->slug]);
        });
    }

    /**
     * Sản phẩm có danh mục chính sắp xoá: chọn danh mục còn lại (id nhỏ nhất, như khi gỡ danh mục hàng loạt) thay vì để
     * khoá ngoại đặt null — breadcrumb và URL chuẩn không nhảy theo danh mục đoán.
     */
    private function reassignPrimaryCategory(int $categoryId): void
    {
        foreach (Product::query()->where('primary_category_id', $categoryId)->lockForUpdate()->pluck('id') as $productId) {
            $next = DB::table('category_product')->where('product_id', $productId)->where('category_id', '!=', $categoryId)->min('category_id');
            Product::query()->whereKey($productId)->update(['primary_category_id' => $next === null ? null : (int) $next]);
        }
    }

    private function moveSubtree(Category $category, ?int $newParentId): void
    {
        $from = $category->categoryPath();
        $parent = $this->parentOrNull($newParentId);

        if ($parent !== null && $parent->categoryPath()->isWithin($from)) {
            throw new CategoryCycle;
        }

        $to = $parent === null ? CategoryPath::root($category->id) : $parent->categoryPath()->child($category->id);

        $subtree = Category::query()
            ->where('path', 'like', $from->toString().'%')
            ->lockForUpdate()
            ->get();

        foreach ($subtree as $node) {
            $newPath = $node->categoryPath()->rebase($from, $to);
            $node->forceFill(['path' => $newPath->toString(), 'depth' => $newPath->depth()])->save();
        }

        $category->forceFill(['parent_id' => $parent?->id, 'path' => $to->toString(), 'depth' => $to->depth()]);
    }

    private function parentOrNull(?int $parentId): ?Category
    {
        if ($parentId === null) {
            return null;
        }

        $parent = Category::query()->lockForUpdate()->find($parentId);

        if ($parent === null) {
            throw ValidationException::withMessages(['parent_id' => __('catalog::messages.parent_not_found')]);
        }

        return $parent;
    }

    private function bumpLockVersion(Category $category, int $expected): void
    {
        $updated = Category::query()
            ->whereKey($category->id)
            ->where('lock_version', $expected)
            ->increment('lock_version');

        if ($updated === 0) {
            throw new StaleRecord;
        }

        $category->lock_version = $expected + 1;
        $category->syncOriginalAttribute('lock_version');
    }
}
