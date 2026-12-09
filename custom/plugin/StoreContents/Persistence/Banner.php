<?php

declare(strict_types=1);

namespace Plugin\StoreContents\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * Banner đầu trang danh mục / thương hiệu / bộ sưu tập: nội dung theo ngôn ngữ (tiêu đề, Markdown ngắn, chữ trên nút),
 * link nút, ảnh desktop/mobile từ Thư viện ảnh. Mỗi đối tượng catalog một banner.
 *
 * @property int $id
 * @property string $subject_type  `category` | `brand` | `collection`
 * @property int $subject_id
 * @property array<string, array{title?: ?string, markdown?: ?string, button_text?: ?string}>|null $content
 * @property string|null $button_url
 * @property int|null $desktop_media_id
 * @property int|null $mobile_media_id
 * @property bool $active
 */
final class Banner extends Model
{
    public const string CATEGORY = 'category';

    public const string BRAND = 'brand';

    public const string COLLECTION = 'collection';

    public const array SUBJECT_TYPES = [self::CATEGORY, self::BRAND, self::COLLECTION];

    protected $table = 'plg_store_contents_banners';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['subject_id' => 'integer', 'content' => 'array', 'desktop_media_id' => 'integer', 'mobile_media_id' => 'integer', 'active' => 'boolean'];
    }

    /**
     * Văn bản theo ngôn ngữ, thiếu thì dùng ngôn ngữ mặc định.
     */
    public function text(string $field, string $locale, string $default): ?string
    {
        return ($this->content[$locale][$field] ?? null) ?: (($this->content[$default][$field] ?? null) ?: null);
    }
}
