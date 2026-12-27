<?php

declare(strict_types=1);

namespace Plugin\Cms\Persistence;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Shared\Support\StoreLocale;

/**
 * @property string|null $excerpt
 * @property int|null $cover_mobile_media_id
 * @property int|null $cover_media_id ảnh bìa từ Thư viện ảnh
 * @property int|null $category_id chuyên mục (1.4.0)
 * @property list<int>|null $product_ids mẫu sản phẩm gắn cuối bài (1.4.0, tối đa MAX_PRODUCTS)
 */
final class Post extends Content
{
    public const int MAX_PRODUCTS = 12;

    protected $table = 'plg_cms_posts';

    public static function contentType(): string
    {
        return 'post';
    }

    /**
     * Bài kèm chuyên mục, đủ chữ của ngôn ngữ cần hiển thị.
     *
     * @param  Builder<static>  $query
     */
    public function scopeWithTexts(Builder $query, string $locale): void
    {
        $query->with($locale === StoreLocale::default() ? ['category'] : ['translations', 'category.translations']);
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'cover_media_id' => 'integer', 'cover_mobile_media_id' => 'integer', 'category_id' => 'integer', 'product_ids' => 'array'];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
