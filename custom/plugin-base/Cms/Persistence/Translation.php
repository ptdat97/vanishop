<?php

declare(strict_types=1);

namespace Plugin\Cms\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * Bản dịch của một trang, bài viết hoặc chuyên mục ở ngôn ngữ khác ngôn ngữ mặc định. Chuyên mục dùng `title` cho tên,
 * `body` cho mô tả. `slug` trống = dùng đường dẫn gốc.
 *
 * @property int $id
 * @property string $area
 * @property string $content_type
 * @property int $content_id
 * @property string $locale
 * @property string|null $slug
 * @property string $title
 * @property string|null $excerpt
 * @property string|null $body
 * @property string|null $meta_title
 * @property string|null $meta_description
 */
final class Translation extends Model
{
    protected $table = 'plg_cms_translations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['content_id' => 'integer'];
    }
}
