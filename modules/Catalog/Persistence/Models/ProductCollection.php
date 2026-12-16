<?php

declare(strict_types=1);

namespace Modules\Catalog\Persistence\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Modules\Catalog\Persistence\Concerns\HasLocalizedSlug;
use Modules\Shared\Persistence\Concerns\HasTranslations;
use Modules\Shared\Support\StoreLocale;

/**
 * Bộ sưu tập thủ công hoặc tự động theo danh mục và thương hiệu.
 *
 * @property int $id
 * @property string $slug
 * @property string $status
 * @property int $position
 * @property int|null $image_mobile_media_id
 * @property int|null $image_media_id
 * @property int $lock_version
 * @property array{match: string, conditions: list<array{type: string, ids?: list<int>, attribute_id?: int, option_type_id?: int, tokens?: list<string>, days?: int}>, in_stock_only: bool, include: list<int>, exclude: list<int>}|null $rules điều kiện bộ sưu tập tự động (CollectionRules)
 */
final class ProductCollection extends Model
{
    use HasLocalizedSlug;
    use HasTranslations;

    protected $table = 'collections';

    protected $fillable = ['slug', 'status', 'position', 'image_media_id', 'image_mobile_media_id', 'rules'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'lock_version' => 'integer', 'rules' => 'array'];
    }

    protected function translationModel(): string
    {
        return ProductCollectionTranslation::class;
    }

    protected function translationForeignKey(): ?string
    {
        return 'collection_id';
    }

    public function translatableFields(): array
    {
        return ['name', 'description', 'slug', 'meta_title', 'meta_description'];
    }

    /** @param Builder<static> $query */
    public function scopeWherePublishedSlug(Builder $query, string $slug, string $locale): void
    {
        $query->where('status', 'active')->whereLocalizedSlug($slug, $locale);
        if ($locale !== StoreLocale::default()) {
            $query->orderByRaw('CASE WHEN collections.slug = ? THEN 1 ELSE 0 END', [$slug]);
        }
        $query->orderBy('id');
    }

    /**
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'collection_product', 'collection_id', 'product_id')->withPivot('position')->orderByPivot('position')->orderBy('products.id');
    }
}
