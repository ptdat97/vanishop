<?php

declare(strict_types=1);

namespace Plugin\Cms\Infrastructure;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Modules\Storefront\Contracts\PublicPageExpiry;
use Plugin\Cms\Persistence\Content;

/**
 * Nội dung hẹn giờ đăng không phát event lúc đến giờ: danh sách, menu, khối đọc `published()` giới hạn hạn cache trang tới
 * mốc đăng kế tiếp. Scoped: mỗi loại tra một lần mỗi request.
 */
final class PublishSchedule
{
    /** @var array<class-string<Content>, Carbon|null> */
    private array $next = [];

    /**
     * Phần đang công khai của danh sách đọc bằng `publishedOrScheduled()`; phần còn hẹn giờ giới hạn hạn cache trang. Dùng khi
     * chỉ một nhóm nội dung biết trước quyết định trang (link menu, trang ở đầu/chân trang): không cần truy vấn mốc riêng.
     *
     * @template T of Content
     *
     * @param  Collection<int, T>  $contents
     * @return Collection<int, T>
     */
    public function live(Collection $contents): Collection
    {
        [$live, $scheduled] = $contents->partition(fn (Content $content): bool => $content->isPublic());
        $next = $scheduled->min('published_at');
        if ($next !== null) {
            PublicPageExpiry::limit(request(), $next);
        }

        return $live;
    }

    /**
     * @param  class-string<Content>  $model
     */
    public function limitPageCache(string $model): void
    {
        if (! array_key_exists($model, $this->next) || $this->next[$model]?->isPast()) {
            $this->next[$model] = $model::query()->where('status', Content::PUBLISHED)->where('published_at', '>', now())
                ->orderBy('published_at')->first(['published_at'])?->published_at;
        }
        if ($this->next[$model] !== null) {
            PublicPageExpiry::limit(request(), $this->next[$model]);
        }
    }
}
