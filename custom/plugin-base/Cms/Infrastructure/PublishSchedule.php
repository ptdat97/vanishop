<?php

declare(strict_types=1);

namespace Plugin\Cms\Infrastructure;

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
