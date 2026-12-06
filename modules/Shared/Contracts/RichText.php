<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use Illuminate\Support\Str;

/** HTML biên tập trong Admin. Tệp nội dung không phụ thuộc định dạng nội bộ của editor. */
#[PluginApi]
final class RichText
{
    private const array TAGS = ['p', 'br', 'strong', 'b', 'em', 'i', 's', 'del', 'u', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'blockquote', 'pre', 'code', 'hr', 'a', 'img', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td'];

    /** @return list<string> */
    public static function rules(int $max, bool $required = false): array
    {
        return [$required ? 'required' : 'nullable', 'string', 'max:'.$max];
    }

    public static function isHtml(string $value): bool
    {
        return preg_match('/<\/?[a-z][a-z0-9-]*(?=[\s\/>])[^>]*>/i', $value) === 1;
    }

    public static function sanitize(string $value): string
    {
        if (! self::isHtml($value)) {
            return $value;
        }

        $document = new DOMDocument;
        $document->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body>'.$value.'</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $body = $document->getElementsByTagName('body')->item(0);

        return $body === null ? '' : self::children($body);
    }

    public static function render(string $value): string
    {
        return self::isHtml($value) ? self::sanitize($value) : nl2br(e($value));
    }

    /** Nội dung từ các trường trước đây lưu Markdown. */
    public static function renderMarkdown(string $value): string
    {
        return self::isMarkdownHtml($value) ? self::sanitize($value) : Str::markdown($value, [
            'html_input' => 'strip', 'allow_unsafe_links' => false, 'max_nesting_level' => 20,
        ]);
    }

    public static function storeMarkdown(string $value): string
    {
        return self::isMarkdownHtml($value) ? self::sanitize($value) : $value;
    }

    private static function isMarkdownHtml(string $value): bool
    {
        return preg_match('/^<([a-z][a-z0-9]*)(?=[\s\/>])/i', ltrim($value), $tag) === 1
            && in_array(strtolower($tag[1]), self::TAGS, true);
    }

    /** @return array{description: ?string, description_html?: string} */
    public static function description(?string $value): array
    {
        if ($value === null || ! self::isHtml($value)) {
            return ['description' => $value];
        }

        return ['description' => self::plain($value), 'description_html' => self::sanitize($value)];
    }

    /** Chuỗi cho API và những bề mặt chỉ hiển thị được văn bản. */
    public static function plain(string $value): string
    {
        if (! self::isHtml($value)) {
            return $value;
        }

        $withBreaks = preg_replace('/<br>|<\/(?:p|h[1-6]|li|tr|blockquote)>/', "$0\n", self::sanitize($value)) ?? '';

        return trim(html_entity_decode(strip_tags($withBreaks), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** @return list<int> */
    public static function mediaIds(string $value): array
    {
        preg_match_all('/<img [^>]*\sdata-media-id="([1-9]\d*)"/', self::sanitize($value), $matches);

        return array_values(array_unique(array_map('intval', $matches[1])));
    }

    private static function children(DOMNode $parent): string
    {
        $html = '';
        foreach ($parent->childNodes as $node) {
            $html .= self::node($node);
        }

        return $html;
    }

    private static function node(DOMNode $node): string
    {
        if ($node instanceof DOMText) {
            return e($node->data);
        }
        if (! $node instanceof DOMElement || in_array($node->tagName, ['script', 'style', 'iframe', 'object', 'embed', 'template', 'svg', 'math', 'noscript'], true)) {
            return '';
        }

        $tag = $node->tagName;
        $children = self::children($node);
        if (! in_array($tag, self::TAGS, true)) {
            return $children;
        }

        $attributes = match ($tag) {
            'a' => ['href' => self::url($node->getAttribute('href'), true), 'title' => $node->getAttribute('title')],
            'img' => [
                'src' => self::url($node->getAttribute('src')),
                'alt' => $node->getAttribute('alt'),
                'title' => $node->getAttribute('title'),
                'data-media-id' => self::number($node->getAttribute('data-media-id')),
                'width' => self::number($node->getAttribute('width')),
                'height' => self::number($node->getAttribute('height')),
                'loading' => 'lazy',
            ],
            'ol' => ['start' => self::number($node->getAttribute('start'))],
            'td', 'th' => ['colspan' => self::number($node->getAttribute('colspan')), 'rowspan' => self::number($node->getAttribute('rowspan'))],
            default => [],
        };
        if ($tag === 'a' && $attributes['href'] === '') {
            return $children;
        }
        if ($tag === 'img' && $attributes['src'] === '') {
            return '';
        }
        $html = '<'.$tag;
        foreach ($attributes as $name => $value) {
            if ($value !== '' || $name === 'alt') {
                $html .= ' '.$name.'="'.e($value).'"';
            }
        }

        return in_array($tag, ['br', 'hr', 'img'], true) ? $html.'>' : $html.'>'.$children.'</'.$tag.'>';
    }

    private static function number(string $value): string
    {
        return preg_match('/^[1-9]\d{0,17}$/D', $value) === 1 ? $value : '';
    }

    private static function url(string $value, bool $link = false): string
    {
        $value = trim($value);
        if ($value === '' || str_starts_with($value, '//') || str_contains($value, '\\') || preg_match('/[\x00-\x20\x7f]/', $value) === 1) {
            return '';
        }
        $scheme = parse_url($value, PHP_URL_SCHEME);
        if ($scheme === null) {
            return str_contains(explode('/', $value, 2)[0], ':') ? '' : $value;
        }

        return is_string($scheme) && in_array(strtolower($scheme), $link ? ['http', 'https', 'mailto', 'tel'] : ['http', 'https'], true) ? $value : '';
    }
}
