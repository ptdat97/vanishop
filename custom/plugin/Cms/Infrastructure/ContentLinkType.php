<?php

declare(strict_types=1);

namespace Plugin\Cms\Infrastructure;

use Illuminate\Database\Eloquent\Builder;
use Modules\Storefront\Contracts\LinkContent;
use Modules\Storefront\Contracts\LinkType;
use Plugin\Cms\Persistence\Content;

/**
 * Link tới trang/bài viết của `vani.cms` theo id cho menu storefront. Chỉ nội dung đang công khai mới phân giải được
 * (nháp, hẹn giờ chưa tới → mục menu bị ẩn).
 */
abstract class ContentLinkType implements LinkContent, LinkType
{
    /** @return Builder<covariant Content> */
    abstract protected function query(): Builder;

    abstract protected function url(string $slug, string $locale): string;

    public function searchable(): bool
    {
        return true;
    }

    public function options(): array
    {
        return [];
    }

    public function search(string $query, string $locale, int $limit = 20): array
    {
        return $this->query()
            ->when(trim($query) !== '', fn (Builder $builder) => $builder->where('title', 'like', '%'.addcslashes(trim($query), '%_\\').'%'))
            ->orderByDesc('updated_at')->limit($limit)->get()
            ->map(fn (Content $content): array => ['value' => (string) $content->id, 'label' => $content->isPublic() ? $content->title : __('vani-cms::texts.content_link_type.title_not_public_yet', ['title' => $content->title])])
            ->all();
    }

    public function accepts(string $value): bool
    {
        return ctype_digit($value) && (int) $value > 0;
    }

    public function resolve(array $values, string $locale): array
    {
        $ids = array_map('intval', array_filter($values, $this->accepts(...)));

        if ($ids === []) {
            return [];
        }
        // Menu trỏ tới nội dung hẹn giờ: mục hiện đúng lúc đăng.
        app(PublishSchedule::class)->limitPageCache($this->query()->getModel()::class);

        return $this->query()->published()->withTexts($locale)->whereIn('id', $ids)->get()
            ->mapWithKeys(fn (Content $content): array => [(string) $content->id => ['url' => $this->url($content->slugIn($locale), $locale), 'label' => (string) $content->text('title', $locale)]])
            ->all();
    }

    public function contents(array $values, string $locale): array
    {
        $ids = array_map('intval', array_filter($values, $this->accepts(...)));
        if ($ids === []) {
            return [];
        }
        $markdown = app(Markdown::class);

        return $this->query()->published()->withTexts($locale)->whereIn('id', $ids)->get()
            ->mapWithKeys(fn (Content $content): array => [(string) $content->id => $markdown->html((string) $content->text('body', $locale))])
            ->filter(fn (string $html): bool => trim($html) !== '')->all();
    }
}
