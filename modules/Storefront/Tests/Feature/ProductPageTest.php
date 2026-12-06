<?php

use Modules\Storefront\View\ProductPage;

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

it('gallery: ảnh phóng to chưa có metadata gốc dùng srcset; thiếu ảnh chung chỉ hiện khung ảnh thay thế', function () {
    [$ratioW, $ratioH] = vani_product_ratio();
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
