<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Admin;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Modules\Identity\Contracts\AdminNavigation;
use Modules\Shared\Contracts\RichText;

/**
 * Hướng dẫn vận hành xem trong Admin, đọc từ Markdown `resources/guides/<ngôn ngữ>/*.md`. Mỗi mục `##` là một trang.
 * Hai dòng chú thích điều khiển hiển thị, không hiện ra trang: `<!-- quyen: a, b -->` ở đầu file (có một quyền là xem
 * được, không khai thì mọi nhân viên) và `<!-- admin: admin.orders.home -->` trong mục (màn hình liên quan).
 *
 * @phpstan-type Section array{key: string, document: string, number: int|null, title: string, markdown: string, screens: list<string>}
 */
final class AdminGuide
{
    /** @var array<string, Section>|null */
    private ?array $sections = null;

    public function __construct(private readonly AdminNavigation $navigation) {}

    /**
     * Mục lục kèm chữ thuần để tìm, chỉ gồm tài liệu nhân viên được xem.
     *
     * @return list<array{title: string, sections: list<array{key: string, number: int|null, title: string, url: string, text: string}>}>
     */
    public function contents(): array
    {
        $documents = [];
        foreach ($this->sections() as $section) {
            $documents[$section['document']][] = [
                'key' => $section['key'],
                'number' => $section['number'],
                'title' => $section['title'],
                'url' => route('admin.guide.show', $section['key']),
                'text' => Str::squish(html_entity_decode(strip_tags(str_replace('<', ' <', RichText::renderMarkdown($section['markdown']))), ENT_QUOTES | ENT_HTML5)),
            ];
        }

        return array_map(fn (string $title, array $sections): array => ['title' => $title, 'sections' => $sections], array_keys($documents), $documents);
    }

    public function firstKey(): ?string
    {
        return array_key_first($this->sections());
    }

    /**
     * @return array{key: string, number: int|null, title: string, html: string, screens: list<array{label: string, url: string}>}|null
     */
    public function find(string $key): ?array
    {
        $section = $this->sections()[$key] ?? null;

        return $section === null ? null : [
            'key' => $section['key'],
            'number' => $section['number'],
            'title' => $section['title'],
            'html' => RichText::renderMarkdown($this->linkReferences($section)),
            'screens' => $this->screens($section['screens']),
        ];
    }

    /** Hướng dẫn đang hiện bằng ngôn ngữ khác ngôn ngữ của nhân viên. */
    public function translated(): bool
    {
        return $this->locale() === app()->getLocale();
    }

    /**
     * "(mục 7)" trong bài thành link tới mục 7 của cùng tài liệu.
     *
     * @param  Section  $section
     */
    private function linkReferences(array $section): string
    {
        return (string) preg_replace_callback('/(?<=[\s(])mục (\d+)(?=[\s),.;:])/u', function (array $match) use ($section): string {
            $target = array_find($this->sections(), fn (array $other): bool => $other['document'] === $section['document'] && $other['number'] === (int) $match[1]);

            return $target === null || $target['key'] === $section['key'] ? $match[0] : "[{$match[0]}](".route('admin.guide.show', $target['key']).')';
        }, $section['markdown']);
    }

    /**
     * Chỉ màn hình có trên menu của nhân viên này (quyền, plugin đang bật), tên lấy theo menu.
     *
     * @param  list<string>  $routes
     * @return list<array{label: string, url: string}>
     */
    private function screens(array $routes): array
    {
        $visible = [...array_column($this->navigation->visibleTabs(), 'label', 'url'), ...array_column($this->navigation->visibleItems(), 'label', 'url')];
        $screens = [];
        foreach ($routes as $route) {
            $url = Route::has($route) ? route($route) : null;
            if ($url !== null && isset($visible[$url])) {
                $screens[] = ['label' => $visible[$url], 'url' => $url];
            }
        }

        return $screens;
    }

    /** @return array<string, Section> */
    private function sections(): array
    {
        if ($this->sections !== null) {
            return $this->sections;
        }
        $locale = $this->locale();
        $sections = [];
        foreach ($locale === null ? [] : File::glob($this->path($locale).'/*.md') as $file) {
            $parts = preg_split('/^## /m', File::get($file)) ?: [];
            $intro = (string) array_shift($parts);
            $permissions = $this->directive('quyen', $intro);
            if ($permissions !== [] && ! Gate::any($permissions)) {
                continue;
            }
            $document = trim(Str::before(Str::after($intro, '# '), "\n"));
            foreach ($parts as $part) {
                [$heading, $markdown] = [...explode("\n", $part, 2), ''];
                preg_match('/^(?:(\d+)\. )?(.+)$/u', trim($heading), $match);
                $key = Str::slug($match[2]);
                $sections[$key] = [
                    'key' => $key,
                    'document' => $document,
                    'number' => $match[1] === '' ? null : (int) $match[1],
                    'title' => $match[2],
                    'markdown' => $markdown,
                    'screens' => $this->directive('admin', $markdown),
                ];
            }
        }

        return $this->sections = $sections;
    }

    /** @return list<string> */
    private function directive(string $name, string $markdown): array
    {
        return preg_match("/^<!-- {$name}: (.+) -->$/m", $markdown, $match) === 1 ? array_map(trim(...), explode(',', $match[1])) : [];
    }

    /** Ngôn ngữ của nhân viên, rồi ngôn ngữ dự phòng, rồi bản có sẵn đầu tiên. */
    private function locale(): ?string
    {
        $available = array_map(basename(...), File::directories($this->path()));

        return array_find([app()->getLocale(), (string) config('app.fallback_locale')], fn (string $locale): bool => in_array($locale, $available, true))
            ?? $available[0] ?? null;
    }

    private function path(string $locale = ''): string
    {
        return rtrim(dirname(__DIR__, 2).'/resources/guides/'.$locale, '/');
    }
}
