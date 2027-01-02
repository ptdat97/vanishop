<?php

declare(strict_types=1);

namespace Tests\Support;

use InvalidArgumentException;

/**
 * Kiểm tra dữ liệu theo tập con JSON Schema dùng trong docs/api/schemas (không thêm dependency — R25):
 * type (kể cả mảng kiểu), required, properties, additionalProperties (bool hoặc schema cho giá trị của map), items, enum, const, pattern, minimum,
 * format date-time, $ref tới file khác (đường dẫn tương đối), anyOf (khớp ít nhất một nhánh, vd. `$ref` hoặc null), oneOf (khớp đúng
 * một nhánh — vd. khối trang chủ theo `type`), not (vd. nhánh mặc định cho loại khối Core không biết). Từ khoá ngoài tập này → lỗi, để schema không âm thầm
 * dùng tính năng mà test không kiểm.
 *
 * `x-vani-slot` chỉ đánh dấu chỗ plugin gắn dữ liệu khi ghép tài liệu, `x-vani-source` ghi nơi client lấy giá trị (ADR-065); cả hai
 * không kiểm gì ở đây.
 *
 * `$closed`: object có `properties` mà không khai `additionalProperties` thì trường ngoài `properties` là lỗi
 * ("không được mô tả") — response thật không được có trường mà hợp đồng không ghi (G17).
 */
final class JsonSchemaSubset
{
    private const KEYWORDS = ['$schema', '$id', 'title', 'description', 'type', 'required', 'properties', 'additionalProperties', 'items', 'enum', 'const', 'pattern', 'minimum', 'maxLength', 'format', '$ref', 'anyOf', 'oneOf', 'not', 'x-vani-slot', 'x-vani-source'];

    /**
     * @return list<string> lỗi; rỗng = hợp lệ
     */
    public static function validate(mixed $data, string $schemaFile, bool $closed = false): array
    {
        $errors = [];
        self::check($data, self::load($schemaFile), dirname($schemaFile), '$', $errors, $closed);

        return $errors;
    }

    /**
     * Kiểm theo schema dạng mảng (vd. schema do API trả về — `GET /store/theme-settings/schema`), không có `$ref` tương đối.
     *
     * @param  array<string, mixed>  $schema
     * @return list<string> lỗi; rỗng = hợp lệ
     */
    public static function validateAgainst(mixed $data, array $schema): array
    {
        $errors = [];
        self::check($data, $schema, sys_get_temp_dir(), '$', $errors, false);

        return $errors;
    }

    /**
     * Kiểm theo một schema trong tài liệu OpenAPI đã ghép: mọi `$ref` dạng `#/components/…` nằm trong chính tài liệu (ADR-065).
     *
     * @param  array<string, mixed>  $document
     * @param  array<string, mixed>  $schema
     * @return list<string> lỗi; rỗng = hợp lệ
     */
    public static function validateInDocument(mixed $data, array $document, array $schema, bool $closed = false): array
    {
        $errors = [];
        self::check($data, $schema, $document, '$', $errors, $closed);

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    private static function pointer(array $document, string $ref): array
    {
        $schema = str_starts_with($ref, '#/') ? data_get($document, explode('/', substr($ref, 2))) : null;
        if (! is_array($schema)) {
            throw new InvalidArgumentException("Tài liệu không có {$ref}.");
        }

        return $schema;
    }

    /**
     * @return array<string, mixed>
     */
    private static function load(string $file): array
    {
        $schema = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($schema)) {
            throw new InvalidArgumentException("Schema [{$file}] không phải object.");
        }

        return $schema;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  string|array<string, mixed>  $dir  thư mục của file schema, hoặc tài liệu chứa mọi `$ref`
     * @param  list<string>  $errors
     */
    private static function check(mixed $data, array $schema, string|array $dir, string $path, array &$errors, bool $closed): void
    {
        if ($unknown = array_diff(array_keys($schema), self::KEYWORDS)) {
            throw new InvalidArgumentException("Từ khoá schema chưa hỗ trợ tại {$path}: ".implode(', ', $unknown));
        }
        if (isset($schema['$ref']) && is_array($dir)) {
            self::check($data, self::pointer($dir, $schema['$ref']), $dir, $path, $errors, $closed);

            return;
        }
        if (isset($schema['$ref'])) {
            $file = $dir.'/'.$schema['$ref'];
            self::check($data, self::load($file), dirname($file), $path, $errors, $closed);

            return;
        }
        if (isset($schema['anyOf'])) {
            $branchErrors = [];
            foreach ($schema['anyOf'] as $branch) {
                $found = [];
                self::check($data, $branch, $dir, $path, $found, $closed);
                if ($found === []) {
                    $branchErrors = [];
                    break;
                }
                $branchErrors[] = implode('; ', $found);
            }
            if ($branchErrors !== []) {
                $errors[] = "{$path}: không khớp nhánh anyOf nào (".implode(' | ', $branchErrors).')';
            }
        }

        if (isset($schema['oneOf'])) {
            $matched = 0;
            $branchErrors = [];
            foreach ($schema['oneOf'] as $branch) {
                $found = [];
                self::check($data, $branch, $dir, $path, $found, $closed);
                if ($found === []) {
                    $matched++;
                } else {
                    $branchErrors[] = implode('; ', $found);
                }
            }
            if ($matched !== 1) {
                $errors[] = "{$path}: cần khớp đúng một nhánh oneOf, khớp {$matched}".($matched === 0 ? ' ('.implode(' | ', $branchErrors).')' : '');
            }
        }
        if (isset($schema['not'])) {
            $found = [];
            self::check($data, $schema['not'], $dir, $path, $found, $closed);
            if ($found === []) {
                $errors[] = "{$path}: không được khớp schema `not`";
            }
        }

        if (isset($schema['type'])) {
            $types = (array) $schema['type'];
            if (! array_filter($types, fn (string $type): bool => self::isType($data, $type))) {
                $errors[] = "{$path}: cần kiểu ".implode('|', $types).', nhận '.get_debug_type($data);

                return;
            }
        }
        if (array_key_exists('const', $schema) && $data !== $schema['const']) {
            $errors[] = "{$path}: phải bằng ".json_encode($schema['const']);
        }
        if (isset($schema['enum']) && ! in_array($data, $schema['enum'], true)) {
            $errors[] = "{$path}: ".json_encode($data).' không thuộc '.json_encode($schema['enum']);
        }
        if (is_string($data) && isset($schema['pattern']) && preg_match('/'.str_replace('/', '\/', $schema['pattern']).'/u', $data) !== 1) {
            $errors[] = "{$path}: '{$data}' không khớp {$schema['pattern']}";
        }
        if (is_string($data) && ($schema['format'] ?? null) === 'date-time' && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:\d{2})$/', $data) !== 1) {
            $errors[] = "{$path}: '{$data}' không phải date-time RFC 3339";
        }
        if (is_string($data) && isset($schema['maxLength']) && mb_strlen($data) > $schema['maxLength']) {
            $errors[] = "{$path}: dài hơn {$schema['maxLength']} ký tự";
        }
        if (is_int($data) && isset($schema['minimum']) && $data < $schema['minimum']) {
            $errors[] = "{$path}: {$data} < {$schema['minimum']}";
        }

        if (is_array($data) && ! array_is_list($data)) {
            foreach ($schema['required'] ?? [] as $key) {
                if (! array_key_exists($key, $data)) {
                    $errors[] = "{$path}: thiếu '{$key}'";
                }
            }
            foreach ($data as $key => $value) {
                if (isset($schema['properties'][$key])) {
                    self::check($value, $schema['properties'][$key], $dir, "{$path}.{$key}", $errors, $closed);
                } elseif (($schema['additionalProperties'] ?? true) === false) {
                    $errors[] = "{$path}: trường thừa '{$key}'";
                } elseif (is_array($schema['additionalProperties'] ?? null)) {
                    self::check($value, $schema['additionalProperties'], $dir, "{$path}.{$key}", $errors, $closed);
                } elseif ($closed && isset($schema['properties']) && ! array_key_exists('additionalProperties', $schema)) {
                    $errors[] = "{$path}: trường '{$key}' không được mô tả trong schema";
                }
            }
        }
        if (is_array($data) && array_is_list($data) && isset($schema['items'])) {
            foreach ($data as $index => $item) {
                self::check($item, $schema['items'], $dir, "{$path}[{$index}]", $errors, $closed);
            }
        }
    }

    private static function isType(mixed $data, string $type): bool
    {
        return match ($type) {
            'object' => is_array($data) && ($data === [] || ! array_is_list($data)),
            'array' => is_array($data) && array_is_list($data),
            'string' => is_string($data),
            'integer' => is_int($data),
            'number' => is_int($data) || is_float($data),
            'boolean' => is_bool($data),
            'null' => $data === null,
            default => throw new InvalidArgumentException("Kiểu [{$type}] chưa hỗ trợ."),
        };
    }
}
