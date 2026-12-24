<?php

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Catalog\Contracts\MediaUrls;
use Modules\Catalog\Persistence\Models\Media;
use Modules\Catalog\Persistence\Models\OptionValue;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\Variant;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Tests\Support\QueryLog;

require_once __DIR__.'/CatalogTestHelpers.php';
require_once __DIR__.'/../../../Pricing/Tests/Feature/PricingTestHelpers.php';

/*
| Thẻ sản phẩm (danh sách, khối trang chủ, `productsByIds`): swatch là mọi màu của sản phẩm theo thứ tự của sản phẩm (kể cả
| màu chưa có SKU), ảnh swatch = ảnh đầu tiên của SKU đầu tiên mang màu đó. Giá trị tuỳ chọn của SKU dùng chung model với
| giá trị của sản phẩm: số truy vấn không tăng theo số sản phẩm/SKU.
*/

function cardMedia(string $name): Media
{
    return Media::query()->create(['disk' => 'public', 'path' => "media/{$name}.jpg", 'folder' => '', 'original_name' => "{$name}.jpg", 'mime_type' => 'image/jpeg', 'size_bytes' => 1, 'width' => 1, 'height' => 1, 'checksum' => hash('sha256', $name)]);
}

/**
 * Sản phẩm có `$colors` màu × 2 size; SKU size thứ hai của màu thứ hai có ảnh; thêm một màu chưa có SKU.
 *
 * @return array{product: int, colors: list<string>, image: string, second_color_variant: int} `image` = checksum của ảnh (URL ảnh dựng theo checksum)
 */
function cardProduct(int $colors): array
{
    $product = T::product();
    $codes = [];
    $variants = [];
    for ($c = 0; $c < $colors; $c++) {
        $created = P::variants($product, ['S', 'M']);
        $variants[] = $created;
        $codes[] = Variant::query()->with('optionValues.type')->find($created[0]->id)->optionValues->first(fn (OptionValue $value): bool => $value->type->code === 'color')->code;
    }
    $unused = OptionValue::factory()->color()->create();
    T::optionValues($product, $unused);
    $codes[] = $unused->code;
    $media = cardMedia("p{$product->id}");
    T::seed(fn () => $variants[1][1]->gallery()->create(['media_id' => $media->id, 'role' => 'gallery', 'position' => 1]));

    return ['product' => $product->id, 'colors' => $codes, 'image' => $media->checksum, 'second_color_variant' => $variants[1][0]->id];
}

it('swatch thẻ sản phẩm theo thứ tự màu của sản phẩm, ảnh của SKU đầu tiên mang màu; số truy vấn không tăng theo số sản phẩm', function () {
    $first = cardProduct(3);
    $second = cardProduct(2);
    $reader = app(CatalogReader::class);

    $cards = collect($reader->productsByIds([$second['product'], $first['product']], 'vi', now()->getTimestamp()))->keyBy('id');

    foreach ([$first, $second] as $expected) {
        $colors = $cards[$expected['product']]['colors'];
        expect(array_column($colors, 'code'))->toBe($expected['colors'])
            ->and($colors[0]['image_url'])->toBeNull()
            ->and($colors[1]['image_url'])->toContain($expected['image'])
            ->and(end($colors)['image_url'])->toBeNull()
            ->and($colors[1]['sku'])->toBe(Variant::query()->findOrFail($expected['second_color_variant'])->sku)
            ->and(end($colors)['sku'])->toBeNull();
    }
    expect($cards->keys()->all())->toBe([$second['product'], $first['product']])
        ->and($cards[$first['product']]['variant_ids'])->toHaveCount(6)
        ->and($cards[$first['product']]['image_url'])->toContain($first['image']);

    $count = function (array $ids): int {
        app()->forgetScopedInstances();
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(CatalogReader::class)->productsByIds($ids, 'vi', now()->getTimestamp());
        DB::disableQueryLog();

        return count(QueryLog::queries());
    };
    $count([$first['product']]); // lượt đầu đưa cấu hình cửa hàng vào cache — không thuộc phần đo
    expect($count([$first['product'], $second['product']]))->toBe($count([$first['product']]));
});

it('ảnh của thẻ dùng lại trong request: lấy lại theo id hay theo URL không tra bảng media lần nữa; ảnh đổi thì đọc lại', function () {
    ['product' => $productId] = cardProduct(2);
    $media = cardMedia('cover');
    $media->forceFill(['width' => 2000, 'height' => 3000])->save();
    T::seed(fn () => Product::query()->findOrFail($productId)->commonImages()->create(['media_id' => $media->id, 'role' => 'gallery', 'position' => 1]));
    app()->forgetScopedInstances();

    DB::enableQueryLog();
    DB::flushQueryLog();
    $card = app(CatalogReader::class)->productsByIds([$productId], 'vi', now()->getTimestamp())[0];
    app(MediaUrls::class)->resized(['cover' => $card['image_url']], []);
    $found = app(MediaDirectory::class)->find([$media->id]);
    $mediaQueries = array_filter(QueryLog::queries(), fn (string $sql): bool => str_contains($sql, 'from "media"'));

    expect($card['image_url'])->toContain($media->checksum)
        ->and($found[$media->id]->width)->toBe(2000)
        ->and($mediaQueries)->toHaveCount(1);

    $media->forceFill(['width' => 1000, 'height' => 1500])->save();
    expect(app(MediaDirectory::class)->find([$media->id])[$media->id]->width)->toBe(1000);
});

it('trang sản phẩm rồi thẻ của chính nó (combo, liên kết): thương hiệu, loại và giá trị tuỳ chọn không tra lại', function () {
    ['product' => $productId, 'colors' => $codes] = cardProduct(2);
    $slug = Product::query()->findOrFail($productId)->slugFor('vi');
    app()->forgetScopedInstances();
    $reader = app(CatalogReader::class);

    $detail = $reader->productDetail($slug, 'vi', now()->getTimestamp());
    DB::enableQueryLog();
    DB::flushQueryLog();
    $card = $reader->productsByIds([$productId], 'vi', now()->getTimestamp())[0];
    $repeated = array_filter(QueryLog::queries(), fn (string $sql): bool => preg_match('/from "(brands|option_types|option_values|option_value_translations|media)"/', $sql) === 1);

    expect($repeated)->toBe([])
        ->and($card['brand'])->toBe($detail['brand'])
        ->and(array_column($card['colors'], 'code'))->toBe($codes)
        ->and(collect($detail['options'])->firstWhere('code', 'color')['values'])->toHaveCount(2)
        ->and($detail['variants'][0]['option_values'])->toHaveCount(2);
});
