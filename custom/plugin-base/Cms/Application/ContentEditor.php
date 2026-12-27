<?php

declare(strict_types=1);

namespace Plugin\Cms\Application;

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Shared\Contracts\RichText;
use Plugin\Cms\Infrastructure\CmsMedia;
use Plugin\Cms\Infrastructure\ContentTranslations;
use Plugin\Cms\Infrastructure\Markdown;
use Plugin\Cms\Persistence\Category;
use Plugin\Cms\Persistence\Page;
use Plugin\Cms\Persistence\Post;

/**
 * Ghi trang, bài viết, chuyên mục: nội dung, bản dịch và khai báo ảnh đang dùng trong một transaction (ảnh đang dùng thì
 * Thư viện ảnh không cho xoá).
 */
final class ContentEditor
{
    private const string CATEGORY = 'vani.cms.category';

    public function __construct(private readonly MediaDirectory $media, private readonly ContentTranslations $translations) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, array<string, string|null>|null>|null  $translations
     */
    public function save(Page|Post $item, array $data, ?array $translations): void
    {
        DB::transaction(function () use ($item, $data, $translations): void {
            $item->fill($data)->save();
            $bodies = [$item->body, ...$this->translations->save($item, $translations)];
            $this->media->syncUsages($this->owner($item), $item->id, 'body', array_values(array_unique(array_merge(...array_map(Markdown::mediaIds(...), $bodies)))));
            if ($item instanceof Post) {
                $this->media->syncUsages(CmsMedia::POST, $item->id, 'cover', array_values(array_filter([$item->cover_media_id, $item->cover_mobile_media_id])));
            }
        });
    }

    public function delete(Page|Post $item): void
    {
        DB::transaction(function () use ($item): void {
            $item->delete();
            $this->media->releaseUsages($this->owner($item), $item->id);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, array<string, string|null>|null>|null  $translations
     */
    public function saveCategory(Category $category, array $data, ?array $translations): void
    {
        DB::transaction(function () use ($category, $data, $translations): void {
            $category->fill($data)->save();
            $bodies = [$category->description ?? '', ...$this->translations->save($category, $translations)];
            $this->media->syncUsages(self::CATEGORY, $category->id, 'rich-text', array_values(array_unique(array_merge(...array_map(RichText::mediaIds(...), $bodies)))));
        });
    }

    /** Bài viết của chuyên mục thành "không chuyên mục". */
    public function deleteCategory(Category $category): void
    {
        DB::transaction(function () use ($category): void {
            Post::query()->where('category_id', $category->id)->update(['category_id' => null]);
            $this->media->releaseUsages(self::CATEGORY, $category->id);
            $category->delete();
        });
    }

    private function owner(Page|Post $item): string
    {
        return $item instanceof Page ? CmsMedia::PAGE : CmsMedia::POST;
    }
}
