<?php

declare(strict_types=1);

namespace Modules\Storefront\Testing;

use Closure;
use Modules\Storefront\Contracts\StorefrontEnricher;
use PHPUnit\Framework\Assert;
use ReflectionClass;
use Tests\Support\JsonSchemaSubset;

/**
 * Contract test cho StorefrontEnricher: tài nguyên hợp lệ; chỉ trả dữ liệu cho phần tử được đưa vào; dữ liệu là
 * mảng giá trị JSON được; danh sách rỗng → rỗng; xác định; dữ liệu khớp schema plugin đã công bố (G47):
 * `components.schemas["extension.<resource>"]` trong `openapi.json` của plugin, `$ref` tới file schema trong thư mục plugin,
 * kiểm ở chế độ đóng. Phần tử mẫu phải làm enricher trả dữ liệu, nếu không schema không được kiểm.
 *
 *   StorefrontEnricherContract::define('vani.reviews', fn () => app(RatingEnricher::class), items: fn () => [['id' => 1, 'slug' => 'a']]);
 */
final class StorefrontEnricherContract
{
    /**
     * @param  Closure(): StorefrontEnricher  $enricher
     * @param  Closure(): list<array<string, mixed>>  $items  phần tử mẫu (có `id`) — có thể tạo dữ liệu trước khi trả
     */
    public static function define(string $label, Closure $enricher, Closure $items): void
    {
        describe("StorefrontEnricher contract: {$label}", function () use ($enricher, $items): void {
            it('khai báo tài nguyên hợp lệ', fn () => expect($enricher()->resource())->toBeIn(StorefrontEnricher::RESOURCES));

            it('chỉ trả dữ liệu cho phần tử được đưa vào, dạng mảng JSON được, xác định', function () use ($enricher, $items): void {
                $input = $items();
                $result = $enricher()->enrich($input, 'vi');
                $ids = array_map(fn (array $item): string => (string) $item['id'], $input);

                expect(array_diff(array_map('strval', array_keys($result)), $ids))->toBe([])
                    ->and($result)->each->toBeArray()
                    ->and(json_encode($result))->not->toBeFalse()
                    // So dạng JSON (thứ API trả): map rỗng/không liên tiếp được phép trả `(object)` — mỗi lần gọi là object mới.
                    ->and(json_encode($enricher()->enrich($input, 'vi')))->toBe(json_encode($result));
            });

            it('dữ liệu extensions khớp schema plugin đã công bố cho tài nguyên', function () use ($enricher, $items): void {
                $input = $items();
                $instance = $enricher();
                $schema = StorefrontEnricherContract::schemaFile($instance);
                $result = $instance->enrich($input, 'vi');
                expect($result)->not->toBe([], 'Phần tử mẫu phải làm enricher trả dữ liệu để đối chiếu được schema');

                foreach ($result as $id => $data) {
                    $errors = JsonSchemaSubset::validate(json_decode((string) json_encode($data), true), $schema, closed: true);
                    expect($errors)->toBe([], "extensions của {$instance->resource()} {$id} lệch {$schema}: ".implode('; ', $errors));
                }
            });

            it('danh sách rỗng → kết quả rỗng', fn () => expect($enricher()->enrich([], 'vi'))->toBe([]));
        });
    }

    /**
     * File JSON Schema của dữ liệu enricher: `components.schemas["extension.<resource>"].$ref` trong `openapi.json` của
     * plugin chứa class enricher.
     */
    public static function schemaFile(StorefrontEnricher $enricher): string
    {
        $key = 'extension.'.$enricher->resource();
        $dir = dirname((string) (new ReflectionClass($enricher))->getFileName());
        while (! is_file($dir.'/openapi.json') && ! is_file($dir.'/vanishop.json') && $dir !== dirname($dir)) {
            $dir = dirname($dir);
        }
        Assert::assertFileExists($dir.'/openapi.json', "Plugin có StorefrontEnricher phải khai schema dữ liệu trong openapi.json (components.schemas[\"{$key}\"])");
        $spec = json_decode((string) file_get_contents($dir.'/openapi.json'), true, flags: JSON_THROW_ON_ERROR);
        $ref = $spec['components']['schemas'][$key]['$ref'] ?? null;
        Assert::assertIsString($ref, "openapi.json của plugin thiếu components.schemas[\"{$key}\"] với \$ref tới file schema");
        Assert::assertFileExists($dir.'/'.$ref);

        return $dir.'/'.$ref;
    }
}
