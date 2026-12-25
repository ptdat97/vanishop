<?php

use Modules\Catalog\Contracts\MediaUrls;
use Modules\Extension\Application\Hooks\HookManager;
use Modules\Storefront\View\ProductPage;
use Modules\Storefront\View\VariantSelector;

/*
| Dữ liệu hiển thị trang sản phẩm dựng sẵn ở Core (`$page` của `theme::pages.product`): metadata có dự phòng, ảnh phóng to,
| bộ chọn thoát ký tự theo ngữ cảnh HTML và JSON.
*/

beforeEach(function () {
    $this->product = fn (array $overrides = []): array => [
        'id' => 1, 'name' => 'Đầm lụa', 'product_code' => 'DAM01', 'description' => "Lụa <b>mềm</b>,\n\nmặc mát.", 'meta_title' => null, 'meta_description' => null,
        'image_url' => '/anh/goc.jpg', 'brand' => null, 'price' => null, 'in_stock' => true, 'breadcrumb' => [['name' => 'Nữ', 'slug' => 'nu']],
        'media' => ['common_image_ids' => [1, 2], 'gallery' => [
            ['id' => 1, 'url' => '/anh/1-600.jpg', 'srcset' => '/anh/1-300.jpg 300w, /anh/1-1200.jpg 1200w, /anh/1-600.jpg 600w', 'thumb_url' => '/anh/1-160.jpg', 'alt' => null],
            ['id' => 2, 'url' => '/anh/2.jpg', 'srcset' => null, 'thumb_url' => null, 'alt' => 'Mặt sau'],
        ]],
        'options' => [], 'variants' => [['id' => 9, 'sku' => 'DAM01-S', 'is_active' => true, 'is_default' => true]], 'purchase' => ['is_purchasable' => true],
        ...$overrides,
    ];
});

it('metadata: meta_title/meta_description, thiếu thì dùng tên và đoạn đầu mô tả (bỏ thẻ); JSON-LD dùng ảnh gallery đầu', function () {
    $meta = app(ProductPage::class)->for(($this->product)())['meta'];
    expect($meta['title'])->toBe('Đầm lụa')
        ->and($meta['description'])->toBe('Lụa mềm, mặc mát.')
        ->and(json_decode($meta['json_ld'][0], true))->toMatchArray(['@type' => 'Product', 'sku' => 'DAM01', 'image' => url('/anh/1-600.jpg')]);

    $meta = app(ProductPage::class)->for(($this->product)(['meta_title' => 'Đầm lụa cao cấp', 'meta_description' => ' Mô tả SEO ', 'description' => null]))['meta'];
    expect([$meta['title'], $meta['description']])->toBe(['Đầm lụa cao cấp', 'Mô tả SEO'])
        ->and(app(ProductPage::class)->for(($this->product)(['description' => '  ']))['meta']['description'])->toBeNull();
});

it('JSON-LD: mọi SKU cùng giá → Offer một giá; khác giá → khoảng giá', function () {
    $offers = fn (int $min, int $max): array => json_decode(app(ProductPage::class)->for(($this->product)([
        'slug' => 'dam-lua', 'price' => ['min' => ['amount' => $min, 'currency' => 'VND'], 'max' => ['amount' => $max, 'currency' => 'VND']],
    ]))['meta']['json_ld'][0], true)['offers'];

    expect($offers(300_000, 300_000))->toBe(['@type' => 'Offer', 'price' => 300_000, 'priceCurrency' => 'VND',
        'availability' => 'https://schema.org/InStock', 'url' => route('storefront.product', 'dam-lua')])
        ->and($offers(200_000, 300_000))->toMatchArray(['@type' => 'AggregateOffer', 'lowPrice' => 200_000, 'highPrice' => 300_000]);
});

it('JSON-LD: hook thêm được khoá mới, không đổi khoá của Core (kể cả khoá đang vắng); listener lỗi giữ dữ liệu Core', function () {
    $hooks = app(HookManager::class);
    $jsonLd = fn (): array => json_decode(app(ProductPage::class)->for(($this->product)())['meta']['json_ld'][0], true);
    $core = $jsonLd();
    $hooks->onFilter('vani.storefront.structured_data.product', fn (array $data, array $product): array => [
        ...$data, 'name' => 'Tên khác', 'offers' => ['@type' => 'Offer', 'price' => 1], 'aggregateRating' => ['@type' => 'AggregateRating', 'ratingValue' => 4.5, 'reviewCount' => $product['id']],
    ]);
    $hooks->onFilter('vani.storefront.structured_data.product', fn (): never => throw new RuntimeException('lỗi plugin'));

    expect($core)->not->toHaveKey('offers')
        ->and($jsonLd())->toBe([...$core, 'aggregateRating' => ['@type' => 'AggregateRating', 'ratingValue' => 4.5, 'reviewCount' => 1]]);
});

it('gallery: ảnh phóng to chưa có metadata gốc dùng srcset; thiếu ảnh chung chỉ hiện khung ảnh thay thế', function () {
    [$ratioW, $ratioH] = app(MediaUrls::class)->productRatio() ?? [3, 4];
    $gallery = app(ProductPage::class)->for(($this->product)())['gallery'];

    expect($gallery['slides'][0]['zoom'])->toBe(['url' => '/anh/1-1200.jpg', 'width' => 1200, 'height' => (int) round(1200 * $ratioH / $ratioW)])
        ->and($gallery['slides'][0]['main'])->toBeTrue()
        ->and($gallery['slides'][1]['zoom']['url'])->toBe('/anh/2.jpg')
        ->and($gallery['slides'][1]['zoom']['width'])->toBe(800)
        ->and($gallery['slides'][1]['alt'])->toBe('Mặt sau')
        ->and(array_column($gallery['thumbs'], 'thumb_url'))->toBe(['/anh/1-160.jpg', '/anh/2.jpg'])
        ->and($gallery['navigation'])->toBeTrue();

    $media = ($this->product)()['media'];
    unset($media['common_image_ids']);
    $skuOnly = app(ProductPage::class)->for(($this->product)(['media' => $media]))['gallery'];
    expect($skuOnly['visible_count'])->toBe(0)
        ->and(array_column($skuOnly['slides'], 'hidden'))->toBe([true, true]);

    $single = app(ProductPage::class)->for(($this->product)(['media' => ['gallery' => []]]))['gallery'];
    expect($single['slides'])->toBe([])
        ->and($single['thumbs'])->toBe([])
        ->and($single['navigation'])->toBeFalse();
});

it('mã giá trị được thoát trong thuộc tính HTML và dữ liệu nhúng của bộ chọn', function () {
    $product = ($this->product)([
        'options' => [['code' => 'color', 'name' => 'Màu', 'display_type' => 'swatch', 'values' => [['id' => 5, 'code' => 'x"]</style><script>', 'name' => 'X']]]],
        'variants' => [['id' => 9, 'sku' => 'A', 'is_active' => true, 'is_default' => true, 'availability' => 'in_stock', 'price' => null, 'option_values' => [['option' => 'color', 'value_id' => 5]]]],
        'price_hidden' => true,
    ]);
    app('view')->addNamespace('theme', base_path('custom/theme/vani-base/views'));
    $state = app(ProductPage::class)->for($product)['variant_state'];
    $html = view('theme::partials.variant-picker', ['picker' => $state, 'productSlug' => 'dam', 'canBuy' => true])->render();

    expect($html)->toContain('value="x&quot;]&lt;/style&gt;&lt;script&gt;"')
        ->not->toContain('</style><script>')
        ->and(substr_count($html, '</script>'))->toBe(1);
});

it('ảnh theo lựa chọn dở: màu chọn sẵn hiện ảnh riêng của màu; lựa chọn không thu hẹp được hoặc SKU không ảnh riêng → ảnh chung', function () {
    $image = fn (int $id): array => ['id' => $id, 'url' => "/anh/{$id}.jpg", 'srcset' => null, 'thumb_url' => null, 'alt' => null];
    $sku = fn (int $id, string $code, int $color, int $size, array $images, bool $default = false): array => [
        'id' => $id, 'sku' => $code, 'is_active' => true, 'is_default' => $default, 'availability' => 'in_stock', 'price' => null,
        'option_values' => [['option' => 'color', 'value_id' => $color], ['option' => 'size', 'value_id' => $size]],
        'media' => ['primary_image_id' => $images[0], 'image_ids' => $images],
    ];
    // Ảnh chung 1; Hồng (S, M) ảnh 2, 3; Navy S ảnh 4; Navy M không ảnh riêng (nhận ảnh chung).
    $product = ($this->product)([
        'media' => ['common_image_ids' => [1], 'gallery' => array_map($image, [1, 2, 3, 4])],
        'options' => [
            ['code' => 'color', 'name' => 'Màu', 'display_type' => 'swatch', 'values' => [['id' => 10, 'code' => 'PNK', 'name' => 'Hồng'], ['id' => 11, 'code' => 'NVY', 'name' => 'Navy']]],
            ['code' => 'size', 'name' => 'Size', 'display_type' => 'button', 'values' => [['id' => 20, 'code' => 'S', 'name' => 'S'], ['id' => 21, 'code' => 'M', 'name' => 'M']]],
        ],
        'variants' => [$sku(1, 'P-S', 10, 20, [2, 3], true), $sku(2, 'P-M', 10, 21, [2, 3]), $sku(3, 'N-S', 11, 20, [4]), $sku(4, 'N-M', 11, 21, [1])],
        'price_hidden' => true,
    ]);
    $page = app(ProductPage::class)->for($product);
    $state = $page['variant_state'];
    $images = fn (array $selection): array => VariantSelector::imagesFor($state['variants'], $selection, $state['common_images']);

    // Mở trang: Hồng chọn sẵn → gallery SSR chỉ hiện ảnh của Hồng (slide 1, 2), ảnh đầu là ảnh chính.
    expect($state['initial_images'])->toBe([1, 2])
        ->and(array_column($page['gallery']['slides'], 'hidden'))->toBe([true, false, false, true])
        ->and($page['gallery']['slides'][1]['main'])->toBeTrue()
        ->and(array_column($state['variants'], 'own_images'))->toBe([true, true, true, false])
        ->and($images(['color' => 11]))->toBe([3])
        ->and($images(['size' => 20]))->toBe([0]) // mọi màu đều có S: không thu hẹp được → ảnh chung
        ->and($images(['size' => 21]))->toBe([1, 2])
        ->and($images([]))->toBe([0])
        // Link SKU (đủ trục) vẫn dùng ảnh của SKU; SKU không ảnh riêng → ảnh chung.
        ->and(app(ProductPage::class)->for($product, 'N-S')['variant_state']['initial_images'])->toBe([3])
        ->and(app(ProductPage::class)->for($product, 'N-M')['variant_state']['initial_images'])->toBe([0]);

    // Không SKU nào có ảnh riêng → ảnh chung như trước.
    $plain = ($this->product)([...$product, 'variants' => [$sku(1, 'P-S', 10, 20, [1], true), $sku(3, 'N-S', 11, 20, [1])]]);
    expect(app(ProductPage::class)->for($plain)['variant_state']['initial_images'])->toBe([0]);
});
