<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Application\Products\VariantImages;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Pricing\Tests\Feature\PricingTestHelpers;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Storefront\View\ResponsiveImage;
use Modules\Tenancy\Contracts\Settings;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

it('sizes theo bố cục: cột cố định px khi màn hình rộng hơn vùng chứa, theo vw khi hẹp hơn, tràn màn hình', function () {
    expect(ResponsiveImage::sizes(1152, 4, 2))->toBe('(min-width: 1152px) 288px, (min-width: 768px) 25vw, 50vw')
        ->and(ResponsiveImage::sizes(896, 3, 2))->toBe('(min-width: 896px) 299px, (min-width: 768px) 34vw, 50vw')
        ->and(ResponsiveImage::sizes(null, 1, 1))->toBe('(min-width: 768px) 100vw, 100vw')
        ->and(ResponsiveImage::sizes(1152, 0, 0))->toBe('(min-width: 1152px) 1152px, (min-width: 768px) 100vw, 100vw');
});

it('thẻ sản phẩm có srcset từ bản thu nhỏ (theo kích thước đã lưu) + sizes theo lưới; ảnh nhỏ không có bản thu nhỏ thì chỉ src', function () {
    config(['vanishop.storefront.page_cache.mode' => 'app']);
    Storage::fake('public');
    ['brand' => $brand, 's' => $variant] = C::store();
    $product = $variant->product;
    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(VariantImages::class)->addFiles($product, $variant, [
        UploadedFile::fake()->image('lon.jpg', 1000, 1333),
    ]));
    $media = $variant->gallery()->with('media')->first()->media;

    $html = $this->get('/thuong-hieu/'.$brand->slug)->assertOk()->getContent();
    // Ảnh sản phẩm cắt theo tỉ lệ cấu hình (mặc định 2:3): mọi bản cùng khung, không kèm ảnh gốc (khác tỉ lệ).
    $srcset = $media->srcset('product');
    expect($srcset)->toBe($media->url(160, 'product').' 160w, '.$media->url(400, 'product').' 400w, '.$media->url(800, 'product').' 800w')
        ->and($media->url(400, 'product'))->toEndWith('-w400h600c.jpg')
        ->and($media->srcset())->toEndWith($media->url().' 1000w') // ảnh thường giữ tỉ lệ, có ảnh gốc
        ->and($html)->toContain('srcset="'.e($srcset).'"')
        ->and($html)->toContain('sizes="(min-width: 1152px) 288px, (min-width: 768px) 25vw, 50vw"');

    $this->artisan('vani:page-cache:invalidate')->assertSuccessful();
    $this->getJson('/api/storefront/v1/products')->assertOk()->assertJsonPath('data.0.image_srcset', $srcset)->assertJsonMissingPath('data.0.hover_image');
    $this->getJson('/api/storefront/v1/products')->assertHeader('X-Vani-Cache', 'HIT');

    $this->actingAs(CatalogTestHelpers::staff(['admin.access', 'media.manage']), 'staff')
        ->postJson("/admin/media/items/{$media->id}/focal-point", ['x' => 90, 'y' => 20])->assertOk();
    $focused = $media->refresh()->srcset('product');
    $this->artisan('vani:page-cache:invalidate')->assertSuccessful();
    expect($focused)->toContain('-f90-20-')->not->toBe($srcset);
    $this->get('/thuong-hieu/'.$brand->slug)->assertSee('srcset="'.e($focused).'"', false);
    $this->get('/san-pham/'.$product->slug)->assertSee('srcset="'.e($focused).'"', false);
    $this->getJson('/api/storefront/v1/products')->assertOk()->assertJsonPath('data.0.image_srcset', $focused);
});

it('ảnh nhỏ hơn mọi bề rộng cấu hình: không có srcset', function () {
    Storage::fake('public');
    ['brand' => $brand, 's' => $variant] = C::store();
    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(VariantImages::class)->addFiles($variant->product, $variant, [
        UploadedFile::fake()->image('nho.jpg', 120, 160),
    ]));

    expect($this->get('/thuong-hieu/'.$brand->slug)->assertOk()->getContent())->not->toContain('srcset=');
});

it('sản phẩm chưa có ảnh: thẻ sản phẩm dùng ảnh thay thế đã cấu hình (storefront.placeholder_image)', function () {
    Storage::fake('public');
    ['brand' => $brand, 's' => $variant] = C::store();
    [$other] = PricingTestHelpers::variants(CatalogTestHelpers::product($brand->id, ['name' => 'Áo chưa ảnh']), ['M']);
    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(VariantImages::class)->addFiles($variant->product, $variant, [
        UploadedFile::fake()->image('mau.jpg', 600, 800),
    ]));
    $media = $variant->gallery()->with('media')->first()->media;

    $this->getJson('/api/storefront/v1/products?ids='.$other->product_id)->assertJsonPath('data.0.image_url', null);
    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(Settings::class)->set('core', 'storefront.placeholder_image', $media->id));
    $this->getJson('/api/storefront/v1/products?ids='.$other->product_id)->assertJsonPath('data.0.image_url', $media->url(400));
});

it('thẻ chọn ảnh hover khác bìa, ưu tiên ảnh chung rồi đến ảnh SKU đang bán', function () {
    Storage::fake('public');
    ['brand' => $brand, 's' => $variant] = C::store();
    $product = $variant->product;
    [$cover, $skuImage, $secondCommon] = CatalogTestHelpers::seed(function () use ($product, $variant): array {
        app(VariantImages::class)->addFiles($product, $variant, [
            UploadedFile::fake()->image('bia.jpg', 600, 900),
            UploadedFile::fake()->image('sku.jpg', 800, 1200),
            UploadedFile::fake()->image('anh-chung.jpg', 800, 1200),
        ]);
        $media = $variant->gallery()->with('media')->get()->pluck('media')->all();
        $product->commonImages()->create(['media_id' => $media[0]->id, 'role' => 'gallery', 'position' => 0]);

        return $media;
    });

    $url = '/api/storefront/v1/products?ids='.$product->id;
    $this->getJson($url)->assertOk()
        ->assertJsonPath('data.0.image_url', $cover->url(400, 'product'))
        ->assertJsonPath('data.0.hover_image.url', $skuImage->url(400, 'product'));

    CatalogTestHelpers::seed(fn () => $product->commonImages()->create(['media_id' => $secondCommon->id, 'role' => 'gallery', 'position' => 1]));
    $this->getJson($url)->assertOk()
        ->assertJsonPath('data.0.hover_image.url', $secondCommon->url(400, 'product'))
        ->assertJsonPath('data.0.hover_image.srcset', $secondCommon->srcset('product'));
    $this->get('/thuong-hieu/'.$brand->slug)->assertOk()
        ->assertSee('data-vani-card-hover', false)
        ->assertSee('srcset="'.e($secondCommon->srcset('product')).'"', false);
    $this->getJson('/api/storefront/v1/products/'.$product->slug)->assertJsonMissingPath('data.hover_image');
});
