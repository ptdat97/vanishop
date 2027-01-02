<?php

declare(strict_types=1);

namespace Modules\Extension\Testing;

use stdClass;

/**
 * Nguồn của một dữ liệu trong Storefront API (ADR-065 §5): chỗ client lấy được nó chỉ bằng HTTP. Dùng cho tham số định danh
 * (`x-vani-source` trong OpenAPI) và cho dữ liệu mà slot của plugin hiện (`storefront_slots` trong `Tests/architecture.php`).
 *
 * Cú pháp: `GET /carts/{cart}#/data/id` — thao tác, rồi đường dẫn trong thân phản hồi thành công. Viết `*` thay cho chỉ số mảng hoặc khoá
 * của map. Dữ liệu không đến từ API ghi `external: <lý do>`.
 */
final class StorefrontApiSource
{
    public const string KEYWORD = 'x-vani-source';

    public const string EXTERNAL = 'external: ';

    /** Tham số và trường phải khai nguồn: định danh hoặc mã mà client không tự nghĩ ra. Mọi tham số path cũng phải khai. */
    private const string IDENTIFIER = '/(^|[a-z]_)(ids?|slug|token|codes?|method|gateway|provider|number|state)(\[\])?$/';

    private const array METHODS = ['get', 'post', 'put', 'patch', 'delete'];

    public function __construct(private readonly stdClass $document) {}

    /** Tên tham số hoặc trường là định danh, nên phải khai nguồn. */
    public static function isIdentifier(string $name): bool
    {
        return preg_match(self::IDENTIFIER, $name) === 1;
    }

    /** Lý do nguồn sai; null khi nguồn có thật. */
    public function problem(mixed $source): ?string
    {
        if (! is_string($source) || $source === '') {
            return 'nguồn phải là chuỗi';
        }
        if (str_starts_with($source, self::EXTERNAL)) {
            return trim(substr($source, strlen(self::EXTERNAL))) === '' ? 'thiếu lý do sau `external:`' : null;
        }
        if (preg_match('~^(GET|POST|PUT|PATCH|DELETE) (/[^#]*)#/(.+)$~', $source, $match) !== 1) {
            return "`{$source}` sai cú pháp";
        }
        $operation = $this->document->paths->{$match[2]}->{strtolower($match[1])} ?? null;
        if (! $operation instanceof stdClass) {
            return "không có thao tác {$match[1]} {$match[2]}";
        }
        $nodes = [];
        foreach (get_object_vars($operation->responses) as $status => $response) {
            $schema = $this->resolve($response)->content->{'application/json'}->schema ?? null;
            if (str_starts_with((string) $status, '2') && $schema instanceof stdClass) {
                $nodes[] = $schema;
            }
        }
        foreach (explode('/', $match[3]) as $segment) {
            $nodes = array_merge([], ...array_map(fn (stdClass $node): array => $this->children($node, $segment), $nodes));
            if ($nodes === []) {
                return "`{$source}` không có trong schema (dừng ở `{$segment}`)";
            }
        }

        return null;
    }

    /**
     * Mọi đầu vào định danh của tài liệu: `METHOD /path tên` → các nguồn đã khai.
     *
     * @return array<string, list<mixed>>
     */
    public function identifiers(): array
    {
        $found = [];
        foreach (get_object_vars($this->document->paths) as $path => $item) {
            foreach (self::METHODS as $method) {
                $operation = $item->{$method} ?? null;
                if (! $operation instanceof stdClass) {
                    continue;
                }
                $label = strtoupper($method)." {$path}";
                foreach ([...($item->parameters ?? []), ...($operation->parameters ?? [])] as $parameter) {
                    $parameter = $this->resolve($parameter);
                    if ($parameter->in === 'path' || ($parameter->in === 'query' && self::isIdentifier($parameter->name))) {
                        $found["{$label} {$parameter->name}"] = (array) ($parameter->{self::KEYWORD} ?? []);
                    }
                }
                foreach (get_object_vars($this->resolve($operation->requestBody ?? new stdClass)->content ?? new stdClass) as $content) {
                    $found += $this->bodyIdentifiers($content->schema, $label);
                }
            }
        }

        return $found;
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function bodyIdentifiers(stdClass $schema, string $prefix): array
    {
        $found = [];
        foreach ($this->variants($schema) as $variant) {
            foreach (get_object_vars($variant->properties ?? new stdClass) as $name => $property) {
                if (self::isIdentifier((string) $name)) {
                    $found["{$prefix} {$name}"] = (array) ($property->{self::KEYWORD} ?? $this->resolve($property)->{self::KEYWORD} ?? []);
                }
                $found += $this->bodyIdentifiers($property, "{$prefix} {$name}.");
            }
            if (($variant->items ?? null) instanceof stdClass) {
                $found += $this->bodyIdentifiers($variant->items, $prefix);
            }
        }

        return $found;
    }

    /**
     * @return list<stdClass>
     */
    private function children(stdClass $node, string $segment): array
    {
        $found = [];
        foreach ($this->variants($node) as $variant) {
            $child = $segment === '*' ? ($variant->items ?? $variant->additionalProperties ?? null) : ($variant->properties->{$segment} ?? null);
            if ($child instanceof stdClass) {
                $found[] = $child;
            }
        }

        return $found;
    }

    /**
     * Schema sau khi theo `$ref` và tách các nhánh `allOf`, `anyOf`, `oneOf`.
     *
     * @return list<stdClass>
     */
    private function variants(stdClass $node): array
    {
        $node = $this->resolve($node);
        $found = [$node];
        foreach (['allOf', 'anyOf', 'oneOf'] as $keyword) {
            foreach ($node->{$keyword} ?? [] as $branch) {
                array_push($found, ...$this->variants($branch));
            }
        }

        return $found;
    }

    private function resolve(stdClass $node): stdClass
    {
        while (is_string($node->{'$ref'} ?? null)) {
            $target = $this->document;
            foreach (explode('/', substr($node->{'$ref'}, 2)) as $segment) {
                $target = $target->{$segment};
            }
            $node = $target;
        }

        return $node;
    }
}
