<?php

declare(strict_types=1);

namespace Modules\Storefront\Testing;

use Closure;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Storefront\Application\Blocks\BlockJson;
use Modules\Storefront\Contracts\PrefetchesProductCards;
use Modules\Storefront\Contracts\StorefrontBlock;
use PHPUnit\Framework\Assert;
use ReflectionClass;
use Tests\Support\JsonSchemaSubset;

/**
 * Contract test cho StorefrontBlock: mã ổn định + nhãn; fields() là FieldDefinition không trùng khoá; cấu hình mẫu →
 * resolve trả mảng; view tồn tại và render được với dữ liệu đó; khối khai báo trước sản phẩm (PrefetchesProductCards) khai
 * báo đủ mọi thẻ `resolve()` hiện; dữ liệu `GET /pages/home` của khối khớp schema đã công bố (0.5.172, G15) — khối Core:
 * `docs/api/schemas/storefront/blocks/<type>.v1.json`; khối plugin: `components.schemas["block.<type>"]` trong
 * `openapi.json` của plugin, `$ref` tới file schema trong thư mục plugin. Kiểm ở chế độ đóng như response API.
 *
 *   StorefrontBlockContract::define('vani.lookbook', fn () => app(LookbookBlock::class), config: ['title' => 'Hè']);
 *
 * Cấu hình cần dữ liệu trong DB (id ảnh/video của Thư viện ảnh) thì truyền closure — chạy trong từng test, sau beforeEach.
 */
final class StorefrontBlockContract
{
    /**
     * @param  Closure(): StorefrontBlock  $block
     * @param  array<string, mixed>|Closure(): array<string, mixed>  $config
     */
    public static function define(string $label, Closure $block, array|Closure $config): void
    {
        $sample = fn (): array => $config instanceof Closure ? $config() : $config;

        describe("StorefrontBlock contract: {$label}", function () use ($block, $sample): void {
            it('có mã ổn định và nhãn', fn () => expect($block()->type())->toMatch('/^[a-z][a-z0-9_]*$/')->and($block()->label())->not->toBe(''));

            it('fields là FieldDefinition, khoá không trùng', function () use ($block): void {
                $fields = $block()->fields();
                expect($fields)->each->toBeInstanceOf(FieldDefinition::class)
                    ->and(array_unique(array_map(fn (FieldDefinition $field): string => $field->key, $fields)))->toHaveCount(count($fields));
            });

            it('resolve cấu hình mẫu → render được view', function () use ($block, $sample): void {
                $instance = $block();
                $data = $instance->resolve($sample(), 'vi');
                // View dùng namespace theme cần chuỗi theme của request; contract test trỏ theme:: tới vani-base.
                view()->replaceNamespace('theme', [base_path('custom/theme/vani-base/views')]);

                expect($data)->toBeArray()->and(view($instance->view(), $data)->render())->toBeString();
            });

            it('dữ liệu API của khối khớp schema đã công bố cho loại khối', function () use ($block, $sample): void {
                $instance = $block();
                $data = json_decode((string) json_encode(BlockJson::of($instance->resolve($sample(), 'vi'))), true);
                $schema = StorefrontBlockContract::schemaFile($instance);
                $errors = JsonSchemaSubset::validate($data, $schema, closed: true);

                expect($errors)->toBe([], "Khối {$instance->type()} lệch {$schema}: ".implode('; ', $errors));
            });

            it('khai báo trước đủ sản phẩm resolve() hiện (nếu khối có thẻ sản phẩm)', function () use ($block, $sample): void {
                $instance = $block();
                if (! $instance instanceof PrefetchesProductCards) {
                    expect($instance)->toBeInstanceOf(StorefrontBlock::class);

                    return;
                }
                $config = $sample();
                $declared = $instance->productIds($config, 'vi');

                expect($declared)->each->toBeInt()
                    ->and(array_values(array_diff(StorefrontBlockContract::cardIds($instance->resolve($config, 'vi')), $declared)))->toBe([]);
            });
        });
    }

    /**
     * File JSON Schema của dữ liệu khối: khối Core (class trong `modules/`) ở `docs/api/schemas/storefront/blocks/`;
     * khối plugin theo `components.schemas["block.<type>"].$ref` trong `openapi.json` của plugin chứa class khối.
     */
    public static function schemaFile(StorefrontBlock $block): string
    {
        $type = $block->type();
        $dir = dirname((string) (new ReflectionClass($block))->getFileName());
        if (str_starts_with($dir.'/', base_path('modules').'/')) {
            $file = base_path("docs/api/schemas/storefront/blocks/{$type}.v1.json");
            Assert::assertFileExists($file, "Khối Core {$type} phải có schema docs/api/schemas/storefront/blocks/{$type}.v1.json (G15)");

            return $file;
        }
        while (! is_file($dir.'/vanishop.json') && $dir !== dirname($dir)) {
            $dir = dirname($dir);
        }
        $openApi = $dir.'/openapi.json';
        Assert::assertFileExists($openApi, "Plugin có khối {$type} phải khai schema khối trong openapi.json (components.schemas[\"block.{$type}\"])");
        $spec = json_decode((string) file_get_contents($openApi), true, flags: JSON_THROW_ON_ERROR);
        $ref = $spec['components']['schemas']["block.{$type}"]['$ref'] ?? null;
        Assert::assertIsString($ref, "openapi.json của plugin thiếu components.schemas[\"block.{$type}\"] với \$ref tới file schema");
        Assert::assertFileExists($dir.'/'.$ref);

        return $dir.'/'.$ref;
    }

    /**
     * Id của các thẻ sản phẩm trong dữ liệu khối (mảng có `id` và `price_hidden`, ở bất kỳ độ sâu nào).
     *
     * @param  array<mixed>  $data
     * @return list<int>
     */
    public static function cardIds(array $data): array
    {
        $ids = [];
        foreach ($data as $value) {
            if (! is_array($value)) {
                continue;
            }
            if (isset($value['id']) && array_key_exists('price_hidden', $value)) {
                $ids[] = (int) $value['id'];
            } else {
                $ids = [...$ids, ...self::cardIds($value)];
            }
        }

        return $ids;
    }
}
