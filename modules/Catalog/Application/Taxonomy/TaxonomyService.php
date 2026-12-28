<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Taxonomy;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Application\Collections\CollectionRules;
use Modules\Catalog\Application\Search\ListingCacheVersion;
use Modules\Catalog\Application\Search\ProductListingProjector;
use Modules\Catalog\Application\StaleRecord;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Catalog\Domain\AttributeInputType;
use Modules\Catalog\Persistence\Models\Attribute;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\LinkType;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Shared\Contracts\RichText;
use Modules\Shared\Support\StoreLocale;

/**
 * Thuộc tính, màu, size của cửa hàng (context kiểu CRUD — xem docs/02-architecture/bounded-contexts.md §4).
 */
final class TaxonomyService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{code: string, kind: string, input_type: string, is_filterable: bool, position: int, translations: array<string, array{name: string}>, values?: list<array{code: string, translations: array<string, array{label: string}>}>}  $data
     */
    public function saveAttribute(array $data, ?Attribute $attribute = null, ?int $expectedLockVersion = null): Attribute
    {
        $inputType = AttributeInputType::from($data['input_type']);
        $values = $data['values'] ?? [];

        if ($inputType->hasOptions() && $values === []) {
            throw ValidationException::withMessages(['values' => __('catalog::messages.attribute_values_required')]);
        }

        return DB::transaction(function () use ($data, $attribute, $expectedLockVersion, $inputType, $values): Attribute {
            if ($attribute !== null) {
                $updated = Attribute::query()->whereKey($attribute->id)->where('lock_version', $expectedLockVersion)->increment('lock_version');
                if ($updated === 0) {
                    throw new StaleRecord;
                }
            }

            $attribute ??= new Attribute;
            $attribute->fill([
                'code' => $data['code'],
                'kind' => $data['kind'],
                'input_type' => $inputType,
                'is_filterable' => $data['is_filterable'],
                'position' => $data['position'],
            ])->save();
            $attribute->syncTranslations($data['translations']);

            $this->syncValues($attribute, $inputType->hasOptions() ? $values : []);

            $this->audit->record($attribute->wasRecentlyCreated ? 'catalog.attribute.created' : 'catalog.attribute.updated', 'attribute', $attribute->id, ['code' => $attribute->code]);

            return $attribute->refresh();
        });
    }

    public function deleteAttribute(Attribute $attribute): void
    {
        DB::transaction(function () use ($attribute): void {
            $touched = app(CollectionRules::class)->releaseAttributeValues($attribute->id, $attribute->values()->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());
            $attribute->delete();
            app(ProductListingProjector::class)->projectLater($touched);
            DB::table('product_facet_values')->where('facet', "attribute:{$attribute->id}")->delete();
            app(ListingCacheVersion::class)->bump();
            $this->audit->record('catalog.attribute.deleted', 'attribute', $attribute->id, ['code' => $attribute->code]);
        });
    }

    /**
     * @param  array{code: string, slug: string, translations?: array<string, array{name: string, description?: string|null, meta_title?: string|null, meta_description?: string|null}>, name?: string, description?: string|null, status: string, position: int, logo_media_id?: int|null, meta_title?: string|null, meta_description?: string|null}  $data
     * @param  int|null  $expectedLockVersion  phiên bản form đã mở (sửa); khác phiên bản hiện tại → StaleRecord
     */
    public function saveBrand(array $data, ?Brand $brand = null, ?int $expectedLockVersion = null): Brand
    {
        return DB::transaction(function () use ($data, $brand, $expectedLockVersion): Brand {
            $brand ??= new Brand;
            $isNew = ! $brand->exists;
            if (! $isNew) {
                $updated = Brand::query()->whereKey($brand->id)->where('lock_version', (int) $expectedLockVersion)->increment('lock_version');
                if ($updated === 0) {
                    throw new StaleRecord;
                }
                $brand->lock_version = (int) $expectedLockVersion + 1;
                $brand->syncOriginalAttribute('lock_version');
            }
            $translations = $data['translations'] ?? [StoreLocale::default() => [
                'name' => (string) ($data['name'] ?? ''),
                'description' => $data['description'] ?? null,
                'meta_title' => $data['meta_title'] ?? null,
                'meta_description' => $data['meta_description'] ?? null,
            ]];
            foreach ($translations as &$fields) {
                if (isset($fields['description'])) {
                    $fields['description'] = RichText::sanitize($fields['description']);
                }
            }
            unset($fields);

            $brand->fill(array_intersect_key($data, array_flip(['code', 'slug', 'logo_media_id', 'status', 'position'])))->save();
            $brand->syncTranslations($translations);
            $mediaIds = collect(array_column($translations, 'description'))
                ->flatMap(fn (?string $description): array => RichText::mediaIds($description ?? ''))->unique()->values()->all();
            app(MediaDirectory::class)->syncUsages('brand', $brand->id, 'rich-text', $mediaIds);
            // Logo từ Thư viện ảnh: khai báo đang dùng để thư viện không cho xoá.
            if (array_key_exists('logo_media_id', $data)) {
                app(MediaDirectory::class)->syncUsages('brand', $brand->id, 'logo', $brand->logo_media_id === null ? [] : [$brand->logo_media_id]);
            }
            $this->audit->record($isNew ? 'catalog.brand.created' : 'catalog.brand.updated', 'brand', $brand->id, ['code' => $brand->code]);

            return $brand->refresh()->load('translations');
        });
    }

    /**
     * Không xoá brand còn sản phẩm (ẩn bằng status = hidden).
     */
    public function deleteBrand(Brand $brand): void
    {
        if ($brand->products()->exists()) {
            throw ValidationException::withMessages(['brand' => __('catalog::messages.brand_in_use')]);
        }

        DB::transaction(function () use ($brand): void {
            // Thương hiệu không còn sản phẩm: gỡ khỏi điều kiện bộ sưu tập tự động không đổi thành viên, chỉ dọn id chết.
            app(CollectionRules::class)->releaseBrand($brand->id);
            $brand->delete();
            app(MediaDirectory::class)->releaseUsages('brand', $brand->id);
            $this->audit->record('catalog.brand.deleted', 'brand', $brand->id, ['code' => $brand->code]);
        });
    }

    /**
     * @param  array{code: string, is_active: bool, position: int, translations: array<string, array{name: string}>}  $data
     */
    public function saveLinkType(array $data, ?LinkType $type = null): LinkType
    {
        return DB::transaction(function () use ($data, $type): LinkType {
            $type ??= new LinkType;
            $type->fill(['code' => $data['code'], 'is_active' => $data['is_active'], 'position' => $data['position']])->save();
            $type->syncTranslations($data['translations']);

            $this->audit->record($type->wasRecentlyCreated ? 'catalog.link_type.created' : 'catalog.link_type.updated', 'link_type', $type->id, ['code' => $type->code]);

            return $type;
        });
    }

    /**
     * Không xoá loại còn liên kết sản phẩm (tắt bằng is_active = false).
     */
    public function deleteLinkType(LinkType $type): void
    {
        if ($type->groups()->exists()) {
            throw ValidationException::withMessages(['link_type' => __('catalog::messages.link_type_in_use')]);
        }

        $type->delete();
        $this->audit->record('catalog.link_type.deleted', 'link_type', $type->id, ['code' => $type->code]);
    }

    /**
     * Đồng bộ giá trị theo code: giữ id của giá trị còn tồn tại (để dữ liệu sản phẩm tham chiếu không bị mất).
     *
     * @param  array<int, array{code: string, translations: array<string, array{label: string}>}>  $values
     */
    private function syncValues(Attribute $attribute, array $values): void
    {
        $codes = array_column($values, 'code');
        // Giá trị bị bỏ: gỡ khỏi điều kiện bộ sưu tập tự động trước (chặn nếu là giá trị duy nhất của điều kiện).
        $removed = $attribute->values()->whereNotIn('code', $codes)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        $touched = $removed === [] ? [] : app(CollectionRules::class)->releaseAttributeValues($attribute->id, $removed);
        $attribute->values()->whereNotIn('code', $codes)->delete();
        app(ProductListingProjector::class)->projectLater($touched);
        // Read model trang danh sách (db-refactor §4.3): bỏ facet của giá trị đã xoá (product_attribute_values xoá theo cascade).
        DB::table('product_facet_values')->where('facet', "attribute:{$attribute->id}")
            ->whereNotIn('token', $attribute->values()->pluck('id')->map(fn (mixed $id): string => (string) $id)->all())->delete();
        app(ListingCacheVersion::class)->bump();

        foreach (array_values($values) as $position => $value) {
            $model = $attribute->values()->updateOrCreate(['code' => $value['code']], ['position' => $position]);
            $model->syncTranslations($value['translations']);
        }
    }
}
