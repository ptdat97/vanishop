<?php

declare(strict_types=1);

namespace Plugin\Cms\Infrastructure;

use Modules\Catalog\Contracts\Data\MediaData;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Catalog\Contracts\MediaUrls;
use Plugin\Cms\Persistence\Post;

/**
 * Ảnh bìa của bài viết: từ Thư viện ảnh dùng chung (`cover_media_id`). URL ảnh chỉ lấy qua MediaUrls/MediaDirectory
 * của Core.
 */
final class CmsMedia
{
    public const string POST = 'plg.cms.post';

    public const string PAGE = 'plg.cms.page';

    public const string POLICY = 'plg.cms.policy';

    public function __construct(private readonly MediaDirectory $media, private readonly MediaUrls $urls) {}

    public function cover(Post $post): ?MediaData
    {
        $id = $post->cover_media_id;

        return $id === null ? null : ($this->media->find([$id])[$id] ?? null);
    }

    /**
     * @param  list<Post>  $posts
     * @return array<int, MediaData>
     */
    public function covers(array $posts): array
    {
        $ids = array_values(array_unique(array_filter(array_map(
            fn (Post $post): ?int => $post->cover_media_id,
            $posts,
        ))));

        return $ids === [] ? [] : $this->media->find($ids);
    }

    public function coverUrl(Post $post, int|string $size = 1600): ?string
    {
        if ($post->cover_media_id === null) {
            return null;
        }

        return is_int($size) ? $this->cover($post)?->urlFor($size) : $this->urls->url($post->cover_media_id, $size);
    }
}
