<?php

declare(strict_types=1);

namespace Modules\Catalog\Persistence\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Persistence\Concerns\RecordsSlugRedirects;
use Modules\Catalog\Persistence\Database\Factories\BrandFactory;
use Modules\Shared\Persistence\Concerns\HasTranslations;
use Modules\Shared\Support\StoreLocale;

/**
 * Thương hiệu — thuộc tính của sản phẩm trong catalog (ADR-028), không phải phạm vi dữ liệu.
 *
 * @property int $id
 * @property string $code
 * @property string $slug
 * @property string|null $name
 * @property string|null $description
 * @property int|null $logo_media_id
 * @property string|null $meta_title
 * @property string|null $meta_description
 * @property string $status
 * @property int $position
 * @property int $lock_version
 */
final class Brand extends Model
{
    /** @use HasFactory<BrandFactory> */
    use HasFactory;

    use HasTranslations;
    use RecordsSlugRedirects;

    /** @var array<string, mixed> */
    private array $pendingTranslationFields = [];

    /** Loại bản ghi trong `slug_redirects` (đổi slug → link cũ chuyển hướng 301). */
    public const string SLUG_SUBJECT = CatalogReader::SLUG_BRAND;

    public const string ACTIVE = 'active';

    public const string HIDDEN = 'hidden';

    protected $fillable = ['code', 'slug', 'name', 'description', 'logo_media_id', 'meta_title', 'meta_description', 'status', 'position', 'lock_version'];

    protected $with = ['translations'];

    protected static function booted(): void
    {
        self::saved(function (self $brand): void {
            if ($brand->pendingTranslationFields === []) {
                return;
            }

            $fields = $brand->pendingTranslationFields;
            $brand->pendingTranslationFields = [];
            $brand->syncTranslations([StoreLocale::default() => $fields]);
            $brand->load('translations');
        });
    }

    protected function casts(): array
    {
        return ['position' => 'integer', 'lock_version' => 'integer'];
    }

    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    protected function translationModel(): string
    {
        return BrandTranslation::class;
    }

    public function translatableFields(): array
    {
        return ['name', 'description', 'meta_title', 'meta_description'];
    }

    public function getNameAttribute(): ?string
    {
        return $this->translate('name');
    }

    public function setNameAttribute(mixed $value): void
    {
        $this->pendingTranslationFields['name'] = $value;
    }

    public function getDescriptionAttribute(): ?string
    {
        return $this->translate('description');
    }

    public function setDescriptionAttribute(mixed $value): void
    {
        $this->pendingTranslationFields['description'] = $value;
    }

    public function getMetaTitleAttribute(): ?string
    {
        return $this->translate('meta_title');
    }

    public function setMetaTitleAttribute(mixed $value): void
    {
        $this->pendingTranslationFields['meta_title'] = $value;
    }

    public function getMetaDescriptionAttribute(): ?string
    {
        return $this->translate('meta_description');
    }

    public function setMetaDescriptionAttribute(mixed $value): void
    {
        $this->pendingTranslationFields['meta_description'] = $value;
    }

    protected static function newFactory(): BrandFactory
    {
        return BrandFactory::new();
    }
}
