<?php

declare(strict_types=1);

namespace Plugin\Cms\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Shared\Contracts\RichText;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Shared\Support\StoreClock;
use Modules\Shared\Support\StoreLocale;
use Plugin\Cms\Infrastructure\CmsMedia;
use Plugin\Cms\Infrastructure\Markdown;
use Plugin\Cms\Persistence\Page;
use Plugin\Cms\Persistence\PolicyVersion;

/**
 * Trang khách phải đồng ý khi mở tài khoản và các phiên bản đã công bố.
 */
final class PolicyVersions
{
    public function __construct(private readonly Markdown $markdown, private readonly MediaDirectory $media) {}

    /**
     * Tài liệu khách phải đồng ý lúc này: nguyên văn phiên bản đã công bố, để nội dung khách đọc đúng là phiên bản được ghi. Chưa
     * công bố thì là các trang đang hiện. Không còn trang nào được đánh dấu thì thôi hỏi, không cần công bố lại.
     *
     * @return array{version: int|null, documents: list<array{label: string, url: string}>}|null
     */
    public function required(string $locale): ?array
    {
        $pages = $this->pages($locale);
        if ($pages === []) {
            return null;
        }
        $version = $this->current();

        return [
            'version' => $version?->number,
            'documents' => $version === null
                ? array_map(fn (Page $page): array => self::link($page, $locale), $pages)
                : array_map(fn (array $document): array => ['label' => $document['label'], 'url' => self::versionUrl($version->number, $document, $locale)], self::inLocale($version, $locale)),
        ];
    }

    /**
     * Một trang trong một phiên bản đã công bố, cho khách đọc lại. `urls`: cùng trang đó ở từng ngôn ngữ.
     *
     * @return array{slug: string, title: string, html: string, url: string, version: int, published_at: string|null, latest_url: string|null, urls: array<string, string>}|null
     */
    public function document(int $number, string $slug, string $locale): ?array
    {
        $version = PolicyVersion::query()->where('number', $number)->first();
        $documents = $version === null ? [] : self::inLocale($version, $locale);
        $position = array_find_key($documents, fn (array $document): bool => self::slug($document) === $slug);
        if ($version === null || $position === null) {
            return null;
        }
        $latest = $this->current();
        $replacement = $latest === null || $latest->number === $number ? null
            : array_find(self::inLocale($latest, $locale), fn (array $document): bool => self::slug($document) === $slug);
        $urls = [];
        foreach (array_intersect_key($version->documents, array_flip(StoreLocale::supported())) as $supported => $items) {
            $urls[$supported] = self::versionUrl($number, $items[$position], $supported);
        }

        return [
            'slug' => $slug, 'title' => $documents[$position]['label'], 'html' => $documents[$position]['html'],
            'url' => self::versionUrl($number, $documents[$position], $locale), 'version' => $number, 'published_at' => StoreClock::iso($version->published_at),
            'latest_url' => $replacement === null ? null : self::versionUrl($latest->number, $replacement, $locale), 'urls' => $urls,
        ];
    }

    /**
     * Nội dung đang hiển thị của các trang đó, theo từng ngôn ngữ cửa hàng bật.
     *
     * @return array<string, list<array{label: string, url: string, html: string}>>
     */
    public function documents(): array
    {
        $documents = [];
        foreach (StoreLocale::supported() as $locale) {
            // Nội dung được in lại ở Admin nên lọc HTML ngay lúc chụp.
            $documents[$locale] = array_map(fn (Page $page): array => [
                ...self::link($page, $locale), 'html' => trim(RichText::render($this->markdown->html((string) $page->text('body', $locale)))),
            ], $this->pages($locale));
        }
        ksort($documents);

        return $documents;
    }

    public function currentNumber(): ?int
    {
        return $this->current()?->number;
    }

    /**
     * Nội dung trên cửa hàng khác phiên bản đang áp dụng.
     *
     * @param  array<string, list<array{label: string, url: string, html: string}>>  $documents
     */
    public function changed(array $documents): bool
    {
        return $this->current()?->content_hash !== self::hash($documents);
    }

    /** Công bố nội dung đang hiển thị thành phiên bản mới; null = chưa có trang nào, hoặc không khác phiên bản đang áp dụng. */
    public function publish(?string $note): ?int
    {
        $documents = $this->documents();
        if (array_filter($documents) === []) {
            return null;
        }

        return DB::transaction(function () use ($documents, $note): ?int {
            $latest = PolicyVersion::query()->latest('number')->lockForUpdate()->first();
            $hash = self::hash($documents);
            if ($latest?->content_hash === $hash) {
                return null;
            }
            $version = PolicyVersion::query()->create([
                'number' => ($latest->number ?? 0) + 1, 'documents' => $documents, 'content_hash' => $hash, 'note' => $note, 'published_at' => now(),
            ]);
            // Bản cũ phải mở lại được đủ ảnh: Thư viện ảnh không cho xoá ảnh đang nằm trong một phiên bản.
            $this->media->syncUsages(CmsMedia::POLICY, $version->id, 'body', RichText::mediaIds(implode('', array_column(array_merge(...array_values($documents)), 'html'))));

            return $version->number;
        });
    }

    /**
     * @return array{number: int, note: string|null, published_at: string, documents: array<string, list<array{label: string, url: string, html: string}>>}|null
     */
    public function find(int $number): ?array
    {
        $version = PolicyVersion::query()->where('number', $number)->first();

        return $version === null ? null : [...self::summary($version), 'documents' => $version->documents];
    }

    public function exists(int $number): bool
    {
        return PolicyVersion::query()->where('number', $number)->exists();
    }

    /**
     * @return array{data: list<array{number: int, note: string|null, published_at: string}>, total: int} mới nhất trước
     */
    public function history(int $page, int $perPage): array
    {
        $versions = PolicyVersion::query()->latest('number')->forPage($page, $perPage)->get(['number', 'note', 'published_at']);

        return ['data' => array_values($versions->map(self::summary(...))->all()), 'total' => PolicyVersion::query()->count()];
    }

    private function current(): ?PolicyVersion
    {
        return PolicyVersion::query()->latest('number')->first();
    }

    /**
     * @return array{number: int, note: string|null, published_at: string}
     */
    private static function summary(PolicyVersion $version): array
    {
        return ['number' => $version->number, 'note' => $version->note, 'published_at' => (string) StoreClock::format($version->published_at)];
    }

    /**
     * Ngôn ngữ bật sau khi công bố chưa có trong phiên bản: dùng bản của ngôn ngữ mặc định.
     *
     * @return list<array{label: string, url: string, html: string}>
     */
    private static function inLocale(PolicyVersion $version, string $locale): array
    {
        return $version->documents[$locale] ?? $version->documents[StoreLocale::default()] ?? [];
    }

    /** @param  array{url: string, ...}  $document */
    private static function slug(array $document): string
    {
        return Str::afterLast($document['url'], '/');
    }

    /** @param  array{url: string, ...}  $document */
    private static function versionUrl(int $number, array $document, string $locale): string
    {
        return LocalizedUrls::route('storefront.p.vani-cms.policy', ['slug' => self::slug($document), 'number' => $number], $locale);
    }

    /**
     * @return list<Page>
     */
    private function pages(string $locale): array
    {
        return array_values(Page::query()->published()->where('requires_consent', true)->withTexts($locale)->orderBy('sort_order')->orderBy('id')->get()->all());
    }

    /**
     * @return array{label: string, url: string}
     */
    private static function link(Page $page, string $locale): array
    {
        return ['label' => (string) $page->text('title', $locale), 'url' => LocalizedUrls::route('storefront.p.vani-cms.page', $page->slugIn($locale), $locale)];
    }

    /**
     * Đổi đường dẫn trang không phải là đổi chính sách.
     *
     * @param  array<string, list<array{label: string, url: string, html: string}>>  $documents
     */
    private static function hash(array $documents): string
    {
        $content = array_map(fn (array $items): array => array_map(fn (array $item): array => [$item['label'], $item['html']], $items), $documents);

        return hash('sha256', json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
