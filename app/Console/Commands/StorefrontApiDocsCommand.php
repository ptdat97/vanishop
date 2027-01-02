<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Modules\Extension\Application\Storefront\StorefrontApiDocument;
use stdClass;

/**
 * Bảng endpoint của Storefront API sinh từ OpenAPI của Core (ADR-065 §5) → docs/06-api/storefront-endpoints.generated.md. Mô tả viết ở
 * `description` của thao tác trong OpenAPI, không viết ở Markdown. API của plugin do plugin mô tả nên không có ở đây.
 */
final class StorefrontApiDocsCommand extends Command
{
    protected $signature = 'vani:docs:api {--check : Chỉ so với file hiện có, không ghi} {--path=docs/06-api/storefront-endpoints.generated.md}';

    protected $description = 'Sinh bảng endpoint Storefront API (Markdown) từ OpenAPI của Core';

    private stdClass $document;

    public function handle(): int
    {
        $path = base_path((string) $this->option('path'));
        $this->document = StorefrontApiDocument::compose(base_path(), []);
        $markdown = $this->render();

        if ($this->option('check')) {
            if (! is_file($path) || file_get_contents($path) !== $markdown) {
                $this->error('Bảng endpoint không khớp OpenAPI. Chạy `php artisan vani:docs:api` rồi commit.');

                return self::FAILURE;
            }
            $this->info('Bảng endpoint khớp OpenAPI.');

            return self::SUCCESS;
        }

        file_put_contents($path, $markdown);
        $this->info("Đã ghi {$path}.");

        return self::SUCCESS;
    }

    private function render(): string
    {
        $groups = [];
        foreach ($this->document->tags as $tag) {
            $groups[$tag->name] = [];
        }
        foreach (get_object_vars($this->document->paths) as $path => $item) {
            foreach (get_object_vars($item) as $method => $operation) {
                if ($method !== 'parameters') {
                    $groups[$operation->tags[0]][] = [strtoupper($method).' '.$path, $operation, $item->parameters ?? []];
                }
            }
        }

        $lines = [
            '# Endpoint của Storefront API (sinh tự động)',
            '',
            '> Sinh bởi `php artisan vani:docs:api` từ [OpenAPI của Core](../api/openapi/storefront-v1.json) — **không sửa tay**. Quy ước chung, màn hình ghép từ nhiều endpoint: [api](api.md). API của plugin: `openapi.json` trong thư mục plugin.',
        ];
        foreach ($groups as $tag => $operations) {
            $lines[] = "\n## {$tag}";
            foreach ($operations as [$label, $operation, $shared]) {
                $lines[] = "\n### `{$label}`\n";
                $lines[] = rtrim((string) $operation->summary, '.').'.';
                if (trim((string) ($operation->description ?? '')) !== '') {
                    $lines[] = "\n".trim((string) $operation->description);
                }
                $lines[] = '';
                $inputs = $this->inputs([...$shared, ...($operation->parameters ?? [])], $operation->requestBody ?? null);
                if ($inputs !== '') {
                    $lines[] = "- Gửi: {$inputs}";
                }
                array_push($lines, ...$this->outputs($operation->responses));
            }
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * @param  list<stdClass>  $parameters
     */
    private function inputs(array $parameters, ?stdClass $body): string
    {
        $found = [];
        foreach (array_map($this->resolve(...), $parameters) as $parameter) {
            // Header chung (ngôn ngữ, kênh, thị trường) ghi một lần ở api.md; tham số path đã có trong đường dẫn.
            if ($parameter->in === 'query' || ($parameter->in === 'header' && ($parameter->required ?? false))) {
                $found["`{$parameter->name}`".(($parameter->required ?? false) ? '*' : '')] = true;
            }
        }
        foreach (get_object_vars($body === null ? new stdClass : $this->resolve($body)->content) as $content) {
            foreach ($this->fields($content->schema, 1, true) as $field) {
                $found[$field] = true;
            }
        }

        return implode(', ', array_keys($found));
    }

    /**
     * @return list<string>
     */
    private function outputs(stdClass $responses): array
    {
        $lines = [];
        foreach (get_object_vars($responses) as $status => $response) {
            if (! str_starts_with((string) $status, '2')) {
                continue;
            }
            $schema = $this->resolve($response)->content->{'application/json'}->schema ?? null;
            $parts = [];
            foreach (get_object_vars($schema === null ? new stdClass : ($this->resolve($schema)->properties ?? new stdClass)) as $name => $child) {
                $fields = $this->fields($child, 1, false);
                $parts[] = "`{$name}".($this->isList($child) ? '[]' : '').'`'.($fields === [] ? '' : ': '.implode(', ', $fields));
            }
            $lines[] = "- {$status}".($parts === [] ? '' : ' → '.implode('; ', $parts));
        }

        return $lines;
    }

    /**
     * Tên trường của một object hoặc của phần tử mảng, kèm một tầng con.
     *
     * @return list<string>
     */
    private function fields(stdClass $schema, int $depth, bool $markRequired): array
    {
        $found = [];
        foreach ($this->variants($schema) as $variant) {
            if (($variant->items ?? null) instanceof stdClass) {
                $found += array_flip($this->fields($variant->items, $depth, $markRequired));
            }
            foreach (get_object_vars($variant->properties ?? new stdClass) as $name => $child) {
                $nested = $depth > 0 ? $this->fields($child, $depth - 1, false) : [];
                $list = $this->isList($child) ? '[]' : '';
                $required = $markRequired && in_array($name, $variant->required ?? [], true) ? '*' : '';
                $inner = $nested === [] ? '' : '{'.implode(', ', array_map(fn (string $field): string => trim($field, '`'), $nested)).'}';
                $found["`{$name}{$list}{$inner}`{$required}"] = true;
            }
        }

        return array_map(strval(...), array_keys($found));
    }

    private function isList(stdClass $schema): bool
    {
        return array_any($this->variants($schema), fn (stdClass $variant): bool => ($variant->items ?? null) instanceof stdClass);
    }

    /**
     * @return list<stdClass>
     */
    private function variants(stdClass $schema): array
    {
        $schema = $this->resolve($schema);
        $found = [$schema];
        foreach (['allOf', 'anyOf', 'oneOf'] as $keyword) {
            foreach ($schema->{$keyword} ?? [] as $branch) {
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
