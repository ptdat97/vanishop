<?php

declare(strict_types=1);

namespace Plugin\Cms\Application;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Contracts\RichText;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Shared\Support\StoreClock;
use Modules\Shared\Support\StoreLocale;
use Plugin\Cms\Infrastructure\Markdown;
use Plugin\Cms\Persistence\Page;

/**
 * Trang khách phải đồng ý khi mở tài khoản và các phiên bản đã công bố. Bảng `plg_cms_policy_versions` chỉ insert: nội dung khách đã
 * đồng ý phải mở lại được nguyên văn.
 */
final class PolicyVersions
{
    public function __construct(private readonly Markdown $markdown) {}

    /**
     * Link các trang đang công khai, theo ngôn ngữ đang xem.
     *
     * @return list<array{label: string, url: string}>
     */
    public function links(string $locale): array
    {
        return array_map(fn (Page $page): array => self::link($page, $locale), $this->pages($locale));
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
        $number = $this->query()->max('number');

        return $number === null ? null : (int) $number;
    }

    /**
     * Nội dung trên cửa hàng khác phiên bản đang áp dụng.
     *
     * @param  array<string, list<array{label: string, url: string, html: string}>>  $documents
     */
    public function changed(array $documents): bool
    {
        return $this->query()->orderByDesc('number')->value('content_hash') !== self::hash($documents);
    }

    /** Công bố nội dung đang hiển thị thành phiên bản mới; null = chưa có trang nào, hoặc không khác phiên bản đang áp dụng. */
    public function publish(?string $note): ?int
    {
        $documents = $this->documents();
        if (array_filter($documents) === []) {
            return null;
        }

        return DB::transaction(function () use ($documents, $note): ?int {
            $latest = $this->query()->orderByDesc('number')->lockForUpdate()->first(['number', 'content_hash']);
            $hash = self::hash($documents);
            if ($latest !== null && $latest->content_hash === $hash) {
                return null;
            }
            $number = (int) ($latest->number ?? 0) + 1;
            $this->query()->insert([
                'number' => $number, 'documents' => json_encode($documents, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'content_hash' => $hash, 'note' => $note, 'published_at' => now(),
            ]);

            return $number;
        });
    }

    /**
     * @return array{number: int, note: string|null, published_at: string, documents: array<string, list<array{label: string, url: string, html: string}>>}|null
     */
    public function find(int $number): ?array
    {
        $row = $this->query()->where('number', $number)->first();

        return $row === null ? null : [
            'number' => (int) $row->number, 'note' => $row->note, 'published_at' => (string) StoreClock::format($row->published_at),
            'documents' => (array) json_decode((string) $row->documents, true, 512, JSON_THROW_ON_ERROR),
        ];
    }

    public function exists(int $number): bool
    {
        return $this->query()->where('number', $number)->exists();
    }

    /**
     * @return array{data: list<array{number: int, note: string|null, published_at: string}>, total: int} mới nhất trước
     */
    public function history(int $page, int $perPage): array
    {
        $rows = $this->query()->orderByDesc('number')->forPage($page, $perPage)->get(['number', 'note', 'published_at']);

        return [
            'data' => $rows->map(fn (object $row): array => ['number' => (int) $row->number, 'note' => $row->note, 'published_at' => (string) StoreClock::format($row->published_at)])->values()->all(),
            'total' => $this->query()->count(),
        ];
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

    private function query(): Builder
    {
        return DB::table('plg_cms_policy_versions');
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
