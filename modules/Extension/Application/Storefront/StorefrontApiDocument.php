<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Storefront;

use Modules\Extension\Domain\Plugin\StorefrontDeclaration;
use RuntimeException;
use stdClass;

/**
 * Ghép OpenAPI của Core với mảnh `openapi.json` của từng plugin thành một tài liệu tự chứa (ADR-065): mọi `$ref` tới file thành
 * `#/components/schemas/…`, nên client chỉ cần một file và không phải biết dữ liệu đến từ Core hay plugin.
 *
 * Chỗ plugin gắn dữ liệu được đánh dấu trong schema của Core bằng `x-vani-slot`:
 *  - `extension.<tài nguyên>`: object `extensions`; nhận `components.schemas["extension.<tài nguyên>"]` của plugin.
 *  - `block`: phần tử khối trang chủ; nhận `components.schemas["block.<loại>"]`, loại chưa biết vẫn hợp lệ.
 *
 * Chỉ đọc file, không cần app đã boot hay plugin đang bật.
 */
final class StorefrontApiDocument
{
    public const string CORE_SPEC = 'docs/api/openapi/storefront-v1.json';

    private const string API_PREFIX = '/api/storefront/v1';

    /** Header mọi route Storefront API đều nhận, kể cả route của plugin (cùng middleware). */
    private const array COMMON_PARAMETERS = ['Locale', 'Source', 'Market'];

    private const array METHODS = ['get', 'post', 'put', 'patch', 'delete'];

    /** @var array<string, stdClass> tên component → schema đã nhúng */
    private array $schemas = [];

    /** @var array<string, string> đường dẫn file schema → tên component */
    private array $names = [];

    /** @var array<string, string> tên component → file, để báo trùng tên */
    private array $files = [];

    /** @var array<string, array<string, stdClass>> `extension.<tài nguyên>` → tính năng → schema */
    private array $extensions = [];

    /** @var array<string, stdClass> loại khối → schema */
    private array $blocks = [];

    /** @var array<string, string> loại khối → plugin khai */
    private array $blockOwners = [];

    /** @var array<string, true> slot đã gặp trong schema của Core */
    private array $slots = [];

    /** @var array<string, string> thư mục plugin → tên tính năng (chưa khai: slug của plugin) */
    private array $plugins = [];

    private function __construct(private readonly string $root) {}

    /**
     * @param  list<string>  $pluginDirs  thư mục plugin (đường dẫn tuyệt đối); plugin không có `openapi.json` được bỏ qua
     */
    public static function compose(string $root, array $pluginDirs): stdClass
    {
        $root = (string) realpath($root);

        return new self($root)->build(array_map(fn (string $dir): string => (string) realpath($dir), $pluginDirs));
    }

    /**
     * @param  list<string>  $pluginDirs
     */
    public static function json(string $root, array $pluginDirs): string
    {
        return json_encode(self::compose($root, $pluginDirs), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
    }

    /**
     * @param  list<string>  $pluginDirs
     */
    private function build(array $pluginDirs): stdClass
    {
        $specs = [];
        usort($pluginDirs, fn (string $a, string $b): int => basename($a) <=> basename($b));
        foreach ($pluginDirs as $dir) {
            if (is_file("{$dir}/openapi.json")) {
                $manifest = $this->read("{$dir}/vanishop.json");
                $id = (string) ($manifest->id ?? '');
                $storefront = StorefrontDeclaration::fromManifest(isset($manifest->storefront) ? (array) $manifest->storefront : null, $dir);
                $this->plugins[$dir] = $storefront->feature ?? str_replace('.', '-', $id);
                $owner = array_search($this->plugins[$dir], array_slice($this->plugins, 0, -1), true);
                if ($owner !== false) {
                    throw new RuntimeException("Tính năng `{$this->plugins[$dir]}` được khai ở cả ".basename($owner).' và '.basename($dir).'.');
                }
                $spec = $this->read("{$dir}/openapi.json");
                $server = $spec->servers[0]->url ?? null;
                if ($storefront !== null && $server !== null && $server !== self::API_PREFIX.'/'.$storefront->segment()) {
                    throw new RuntimeException("{$id}: servers[0].url phải là ".self::API_PREFIX."/{$storefront->segment()} (storefront.feature).");
                }
                $specs[$dir] = ['id' => $id, 'feature' => $storefront->feature ?? $id, 'spec' => $spec];
            }
        }
        foreach ($specs as $dir => ['id' => $id, 'feature' => $feature, 'spec' => $spec]) {
            $this->collectContributions($dir, $id, $feature, $spec);
        }

        $file = "{$this->root}/".self::CORE_SPEC;
        $document = $this->read($file);
        $local = (array) $document->components->schemas;
        foreach (array_keys($local) as $name) {
            $this->files[$name] = $file;
        }
        $document->components->schemas = new stdClass;
        $document = $this->embed($document, dirname($file), true);
        $this->schemas += array_map(fn (stdClass $schema): mixed => $this->embed($schema, dirname($file), true), $local);

        foreach ($specs as $dir => ['feature' => $feature, 'spec' => $spec]) {
            $this->addPaths($document, $dir, $feature, $spec);
        }

        $this->schemas = array_map(fn (mixed $schema): mixed => $this->fillSlots($schema), $this->schemas);
        $unplaced = array_diff(array_keys($this->extensions), array_keys($this->slots));
        if ($unplaced !== []) {
            throw new RuntimeException('Schema của Core không có `x-vani-slot` cho: '.implode(', ', $unplaced).'.');
        }
        if ($this->blocks !== [] && ! isset($this->slots['block'])) {
            throw new RuntimeException('Schema của Core không có `x-vani-slot: block` cho khối trang chủ.');
        }

        ksort($this->schemas);
        $document->components->schemas = (object) $this->schemas;
        $this->assertLocalRefs($document, $document);

        return $document;
    }

    private function collectContributions(string $dir, string $id, string $feature, stdClass $spec): void
    {
        foreach ((array) ($spec->components->schemas ?? []) as $name => $schema) {
            [$kind, $target] = [...explode('.', (string) $name, 2), ''];
            if ($target === '' || ! in_array($kind, ['extension', 'block'], true)) {
                throw new RuntimeException("{$id}: components.schemas[\"{$name}\"] phải có dạng extension.<tài nguyên> hoặc block.<loại>.");
            }
            $schema = $this->embed($schema, $dir, false);
            if ($kind === 'extension') {
                $this->extensions[$name][$feature] = $schema;

                continue;
            }
            if (isset($this->blocks[$target])) {
                throw new RuntimeException("Khối trang chủ `{$target}` được khai ở cả {$this->blockOwners[$target]} và {$id}.");
            }
            $this->blocks[$target] = $schema;
            $this->blockOwners[$target] = $id;
        }
    }

    private function addPaths(stdClass $document, string $dir, string $feature, stdClass $spec): void
    {
        $paths = (array) ($spec->paths ?? []);
        if ($paths === []) {
            return;
        }
        $server = (string) ($spec->servers[0]->url ?? '');
        if (! str_starts_with($server, self::API_PREFIX.'/')) {
            throw new RuntimeException("{$this->plugins[$dir]}: servers[0].url phải nằm dưới ".self::API_PREFIX.'/.');
        }
        foreach ($paths as $path => $item) {
            $full = substr($server, strlen(self::API_PREFIX)).($path === '/' ? '' : $path);
            if (isset($document->paths->{$full})) {
                throw new RuntimeException("Đường dẫn {$full} được khai hai lần ({$this->plugins[$dir]}).");
            }
            $item = $this->embed($item, $dir, false);
            foreach (self::METHODS as $method) {
                if (isset($item->{$method})) {
                    $item->{$method}->{'x-vani-feature'} = $feature;
                    $item->{$method}->parameters = [
                        ...($item->{$method}->parameters ?? []),
                        ...array_map(fn (string $name): stdClass => (object) ['$ref' => "#/components/parameters/{$name}"], self::COMMON_PARAMETERS),
                    ];
                }
            }
            $document->paths->{$full} = $item;
        }
    }

    /**
     * Bản sao của node với `$ref` tới file đổi thành `$ref` tới component. Slot để nguyên: điền sau cùng (`fillSlots`), vì schema của
     * Core có thể được nhúng từ mảnh của plugin đầu tiên, khi chưa gom đủ các plugin sau.
     *
     * @param  bool  $localRefs  cho phép `#/components/…` (chỉ tài liệu của Core, vì components của nó được giữ nguyên)
     */
    private function embed(mixed $node, string $dir, bool $localRefs): mixed
    {
        if (is_array($node)) {
            return array_map(fn (mixed $child): mixed => $this->embed($child, $dir, $localRefs), $node);
        }
        if (! $node instanceof stdClass) {
            return $node;
        }
        $ref = $node->{'$ref'} ?? null;
        if (is_string($ref)) {
            if (str_starts_with($ref, '#')) {
                return $localRefs ? clone $node : throw new RuntimeException("{$dir}: `\$ref` nội bộ {$ref} chưa hỗ trợ, tách schema ra file.");
            }

            return (object) ['$ref' => '#/components/schemas/'.$this->component($dir, $ref)];
        }

        $copy = new stdClass;
        foreach (get_object_vars($node) as $key => $child) {
            $copy->{$key} = $this->embed($child, $dir, $localRefs);
        }

        return $copy;
    }

    /** Nhúng file schema (một lần, kể cả khi đệ quy) và trả tên component. */
    private function component(string $dir, string $ref): string
    {
        $file = realpath("{$dir}/{$ref}");
        if ($file === false) {
            throw new RuntimeException("Không thấy schema {$ref} (từ {$dir}).");
        }
        if (isset($this->names[$file])) {
            return $this->names[$file];
        }
        $name = $this->nameOf($file);
        if (isset($this->files[$name])) {
            throw new RuntimeException("Hai schema cùng tên `{$name}`: {$this->files[$name]} và {$file}.");
        }
        $this->names[$file] = $name;
        $this->files[$name] = $file;
        $schema = $this->read($file);
        // `$id` trong tài liệu ghép sẽ đổi gốc giải `$ref`; định danh nay là tên component.
        unset($schema->{'$id'}, $schema->{'$schema'});
        $this->schemas[$name] = $this->embed($schema, dirname($file), false);

        return $name;
    }

    /** Schema của Core lấy tên file; của plugin thêm tên tính năng và thư mục con, vd. `wishlist.items`. */
    private function nameOf(string $file): string
    {
        foreach ($this->plugins as $dir => $slug) {
            if (str_starts_with($file, "{$dir}/")) {
                $relative = substr($file, strlen($dir) + 1, -strlen('.json'));

                return $slug.'.'.str_replace('/', '.', preg_replace('~^schemas/~', '', $relative) ?? $relative);
            }
        }
        if (! str_starts_with($file, "{$this->root}/docs/api/schemas/")) {
            throw new RuntimeException("Schema nằm ngoài Core và plugin: {$file}.");
        }

        return basename($file, '.json');
    }

    private function fillSlots(mixed $node): mixed
    {
        if (is_array($node)) {
            return array_map($this->fillSlots(...), $node);
        }
        if (! $node instanceof stdClass) {
            return $node;
        }
        foreach (get_object_vars($node) as $key => $child) {
            $node->{$key} = $this->fillSlots($child);
        }

        return isset($node->{'x-vani-slot'}) ? $this->fillSlot($node) : $node;
    }

    private function fillSlot(stdClass $node): stdClass
    {
        $slot = (string) $node->{'x-vani-slot'};
        unset($node->{'x-vani-slot'});
        $this->slots[$slot] = true;

        if ($slot === 'block') {
            return $this->blocks === [] ? $node : $this->blockUnion($node);
        }
        if (isset($this->extensions[$slot])) {
            // Không khai `additionalProperties`: client vẫn nhận plugin lạ, còn công cụ kiểm hợp đồng báo là trường chưa mô tả.
            unset($node->additionalProperties);
            $node->properties = (object) $this->extensions[$slot];
        }

        return $node;
    }

    /** Mỗi loại khối đã biết một nhánh; nhánh cuối nhận loại chưa biết để client cũ không vỡ khi có khối mới. */
    private function blockUnion(stdClass $unknown): stdClass
    {
        ksort($this->blocks);
        $unknown->properties->type->not = (object) ['enum' => array_keys($this->blocks)];
        $branches = [];
        foreach ($this->blocks as $type => $schema) {
            $branches[] = (object) [
                'type' => 'object',
                'required' => ['type', 'data'],
                'properties' => (object) ['type' => (object) ['type' => 'string', 'const' => $type], 'data' => $schema],
            ];
        }

        return (object) ['oneOf' => [...$branches, $unknown]];
    }

    private function assertLocalRefs(mixed $node, stdClass $document): void
    {
        foreach ($node instanceof stdClass ? get_object_vars($node) : (is_array($node) ? $node : []) as $key => $child) {
            if ($key !== '$ref' || ! is_string($child)) {
                $this->assertLocalRefs($child, $document);

                continue;
            }
            $target = $document;
            foreach (explode('/', substr($child, 2)) as $segment) {
                $target = $target instanceof stdClass ? ($target->{$segment} ?? null) : null;
            }
            if (! str_starts_with($child, '#/') || $target === null) {
                throw new RuntimeException("`\$ref` không giải được trong tài liệu ghép: {$child}.");
            }
        }
    }

    private function read(string $file): stdClass
    {
        $content = is_file($file) ? file_get_contents($file) : false;
        $decoded = $content === false ? null : json_decode($content, flags: JSON_THROW_ON_ERROR);

        return $decoded instanceof stdClass ? $decoded : throw new RuntimeException("Không đọc được JSON object từ {$file}.");
    }
}
