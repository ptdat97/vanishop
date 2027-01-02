<?php

declare(strict_types=1);

namespace Modules\Extension\Testing;

use stdClass;

/**
 * Bề mặt hợp đồng của tài liệu Storefront API đã ghép (ADR-065): mỗi thao tác, mã trạng thái và trường của response một dòng. Dùng để
 * chụp snapshot và để biết một thay đổi là thêm hay phá vỡ.
 */
final class StorefrontApiSurface
{
    /**
     * @return list<string>
     */
    public static function lines(stdClass $document): array
    {
        $spec = json_decode(json_encode($document, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        $paths = $spec['paths'];
        ksort($paths);

        $lines = [];
        foreach ($paths as $path => $operations) {
            unset($operations['parameters']);
            ksort($operations);
            foreach ($operations as $method => $operation) {
                $responses = $operation['responses'];
                ksort($responses);
                $lines[] = strtoupper($method).' '.$path.' security['.implode(',', array_map(fn (array $scheme): string => implode('+', array_keys($scheme)) ?: 'none', $operation['security'] ?? [])).']';
                foreach ($responses as $status => $response) {
                    if (isset($response['$ref'])) {
                        $response = $spec['components']['responses'][basename($response['$ref'])];
                    }
                    $schema = $response['content']['application/json']['schema'] ?? null;
                    $lines[] = "  {$status}".($schema === null ? ' (không nội dung)' : '');
                    foreach ($schema === null ? [] : self::schema($schema, $spec['components']['schemas'], '$') as $field) {
                        $lines[] = '    '.$field;
                    }
                }
            }
        }

        return $lines;
    }

    /**
     * So hai bề mặt theo từng thao tác và mã trạng thái. `removed` là phá vỡ: client đang dùng dòng đó có thể hỏng (trường mất, đổi
     * kiểu, từ bắt buộc thành tuỳ chọn).
     *
     * @param  list<string>  $before
     * @param  list<string>  $after
     * @return array{removed: list<string>, added: list<string>}
     */
    public static function diff(array $before, array $after): array
    {
        [$old, $new] = [self::qualified($before), self::qualified($after)];

        return ['removed' => array_values(array_diff($old, $new)), 'added' => array_values(array_diff($new, $old))];
    }

    /**
     * Trải phẳng schema (giải `$ref`) thành các dòng `đường_dẫn: kiểu [bắt buộc] [enum]`. Schema đệ quy (vd. `category.children`) ghi
     * một dòng `→ <file> (đệ quy)` thay vì giải tiếp.
     *
     * @param  array<string, mixed>  $schema
     * @param  array<string, array<string, mixed>>  $components
     * @param  list<string>  $refs  component đang giải trên nhánh hiện tại
     * @return list<string>
     */
    private static function schema(array $schema, array $components, string $at, bool $required = true, array $refs = []): array
    {
        if (isset($schema['$ref'])) {
            $name = basename($schema['$ref']);
            if (in_array($name, $refs, true)) {
                return [$at.": → {$name}.json (đệ quy)".($required ? '' : ' optional')];
            }

            return self::schema($components[$name], $components, $at, $required, [...$refs, $name]);
        }

        $line = $at.': '.implode('|', (array) ($schema['type'] ?? 'any'));
        if (isset($schema['format'])) {
            $line .= " ({$schema['format']})";
        }
        if (! $required) {
            $line .= ' optional';
        }
        if (isset($schema['enum'])) {
            $line .= ' enum['.implode(',', array_map('strval', $schema['enum'])).']';
        }
        if (array_key_exists('const', $schema)) {
            $line .= ' const['.json_encode($schema['const']).']';
        }
        if (isset($schema['not']['enum'])) {
            $line .= ' not-enum['.implode(',', array_map('strval', $schema['not']['enum'])).']';
        }
        if (($schema['additionalProperties'] ?? null) === false) {
            $line .= ' closed';
        }
        $lines = [$line];

        $requiredKeys = (array) ($schema['required'] ?? []);
        $properties = (array) ($schema['properties'] ?? []);
        ksort($properties);
        foreach ($properties as $name => $property) {
            array_push($lines, ...self::schema($property, $components, "{$at}.{$name}", in_array($name, $requiredKeys, true), $refs));
        }
        if (is_array($schema['items'] ?? null)) {
            array_push($lines, ...self::schema($schema['items'], $components, "{$at}[]", true, $refs));
        }
        if (is_array($schema['additionalProperties'] ?? null)) {
            array_push($lines, ...self::schema($schema['additionalProperties'], $components, "{$at}{}", true, $refs));
        }
        foreach ((array) ($schema['anyOf'] ?? []) as $index => $branch) {
            array_push($lines, ...self::schema($branch, $components, "{$at}|{$index}", true, $refs));
        }
        foreach ((array) ($schema['oneOf'] ?? []) as $index => $branch) {
            // Nhánh có `type` cố định (khối trang chủ) gọi theo loại, để thêm khối mới không làm đổi số thứ tự của khối cũ.
            $label = $branch['properties']['type']['const'] ?? (isset($branch['properties']['type']['not']) ? '*' : $index);
            array_push($lines, ...self::schema($branch, $components, "{$at}^{$label}", true, $refs));
        }

        return $lines;
    }

    /**
     * @param  list<string>  $lines
     * @return list<string> dòng trường kèm thao tác và mã trạng thái
     */
    private static function qualified(array $lines): array
    {
        $qualified = [];
        $operation = $status = '';
        foreach ($lines as $line) {
            if (! str_starts_with($line, ' ')) {
                [$operation, $status] = [$line, ''];
            } elseif (! str_starts_with($line, '    ')) {
                $status = trim($line);
            }
            $qualified[] = match (true) {
                $line === $operation => $operation,
                $status === trim($line) => "{$operation} → {$status}",
                // Danh sách loại khối "chưa biết" dài thêm khi có khối mới: không phải phá vỡ.
                default => "{$operation} → {$status} ".preg_replace('/ not-enum\[[^]]*]/', '', trim($line)),
            };
        }

        return array_values(array_unique($qualified));
    }
}
