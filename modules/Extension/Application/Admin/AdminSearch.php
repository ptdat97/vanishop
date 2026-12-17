<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Admin;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Modules\Extension\Contracts\AdminSearchProvider;
use Modules\Extension\Contracts\Data\SearchResult;
use Modules\Extension\Contracts\Extensions;
use Modules\Identity\Contracts\AdminNavigation;

/**
 * Bảng lệnh Ctrl+K của Admin: trang Admin (mục menu + tab trang con) khớp từ khoá và kết quả của các `AdminSearchProvider`
 * nhân viên có quyền xem. Từ khoá dưới `MIN_LENGTH` ký tự chỉ tìm trang.
 */
final class AdminSearch
{
    public const int MIN_LENGTH = 2;

    public const int PAGE_LIMIT = 8;

    public const int RESULT_LIMIT = 5;

    public function __construct(
        private readonly Extensions $extensions,
        private readonly AdminNavigation $navigation,
    ) {}

    /**
     * Trang khớp mọi từ đã gõ (không dấu, thứ tự tuỳ ý) theo tên trang hoặc tên mục menu chứa trang.
     *
     * @return list<array{label: string, url: string, context: string|null}>
     */
    public function pages(string $term): array
    {
        $pages = [];
        foreach ($this->navigation->visibleItems() as $item) {
            $pages[$item['url']] ??= ['label' => $item['label'], 'url' => $item['url'], 'context' => null];
        }
        foreach ($this->navigation->visibleTabs() as $tab) {
            $pages[$tab['url']] ??= ['label' => $tab['label'], 'url' => $tab['url'], 'context' => $tab['menu']];
        }
        $words = array_filter(explode(' ', self::normalize($term)));

        $matches = array_filter($pages, function (array $page) use ($words): bool {
            $haystack = self::normalize($page['label'].' '.$page['context']);

            return array_all($words, fn (string $word): bool => str_contains($haystack, $word));
        });

        return array_slice(array_values($matches), 0, self::PAGE_LIMIT);
    }

    /**
     * @return list<array{key: string, label: string, results: list<array{title: string, url: string, subtitle: string|null}>}>
     */
    public function records(string $term): array
    {
        $term = trim($term);
        if (mb_strlen($term) < self::MIN_LENGTH) {
            return [];
        }

        $providers = array_filter(
            $this->extensions->implementations(AdminSearchProvider::TAG, AdminSearchProvider::class, fn (AdminSearchProvider $provider): string => $provider->key()),
            fn (AdminSearchProvider $provider): bool => $provider->permission() === null || Gate::allows($provider->permission()),
        );
        uasort($providers, fn (AdminSearchProvider $a, AdminSearchProvider $b): int => [$a->order(), $a->key()] <=> [$b->order(), $b->key()]);

        $groups = [];
        foreach ($providers as $provider) {
            $results = $this->extensions->call($provider, fn (): array => array_map(
                fn (SearchResult $result): array => $result->toArray(),
                array_slice($provider->search($term, self::RESULT_LIMIT), 0, self::RESULT_LIMIT),
            ), [], 'admin_search');
            if ($results !== []) {
                $groups[] = ['key' => $provider->key(), 'label' => $provider->label(), 'results' => $results];
            }
        }

        return $groups;
    }

    private static function normalize(string $text): string
    {
        return trim((string) preg_replace('/\s+/', ' ', Str::lower(Str::ascii(str_replace(['đ', 'Đ'], 'd', $text)))));
    }
}
