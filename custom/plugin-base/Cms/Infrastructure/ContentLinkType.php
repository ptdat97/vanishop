<?php

declare(strict_types=1);

namespace Plugin\Cms\Infrastructure;

use Illuminate\Database\Eloquent\Builder;
use Modules\Shared\Contracts\PageCacheTags;
use Modules\Storefront\Contracts\LinkType;
use Plugin\Cms\Persistence\Content;

/**
 * Link tới trang/bài viết của `vani.cms` theo id cho menu storefront. Chỉ nội dung đang công khai mới phân giải được
 * (nháp, hẹn giờ chưa tới → mục menu bị ẩn).
 */
abstract class ContentLinkType implements LinkType
{
    /** @var array<string, array{url: string, label: string}|null> */
    private array $resolved = [];

    /** @return Builder<covariant Content> */
    abstract protected function query(): Builder;

    /** Tiền tố tag cache trang của nội dung (`CmsServiceProvider::TAG_*`). */
    abstract protected function pageTag(): string;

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
        // Cả nội dung chưa công khai: link hiện lại khi đăng.
        app(PageCacheTags::class)->add(...array_map(fn (int $id): string => $this->pageTag().$id, array_values($ids)));
        $missing = array_values(array_filter($ids, fn (int $id): bool => ! array_key_exists("{$locale}|{$id}", $this->resolved)));
        if ($missing !== []) {
            // Menu trỏ tới nội dung hẹn giờ: mục hiện đúng lúc đăng.
            $found = app(PublishSchedule::class)->live($this->query()->publishedOrScheduled()->withTexts($locale)->whereIn('id', $missing)->get())
                ->mapWithKeys(fn (Content $content): array => [(int) $content->id => ['url' => $this->url($content->slugIn($locale), $locale), 'label' => (string) $content->text('title', $locale)]])
                ->all();
            foreach ($missing as $id) {
                $this->resolved["{$locale}|{$id}"] = $found[$id] ?? null;
            }
        }

        $result = [];
        foreach ($ids as $id) {
            if ($this->resolved["{$locale}|{$id}"] !== null) {
                $result[(string) $id] = $this->resolved["{$locale}|{$id}"];
            }
        }

        return $result;
    }
}
