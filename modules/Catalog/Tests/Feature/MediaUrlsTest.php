<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Application\Products\VariantImages;
use Modules\Catalog\Contracts\MediaUrls;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Tenancy\Contracts\Settings;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

it('MediaUrls::image: bản thu nhỏ theo bề rộng; id không có → ảnh thay thế đã cấu hình, chưa cấu hình → null', function () {
    Storage::fake('public');
    ['s' => $variant] = C::store();
    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(VariantImages::class)->addFiles($variant->product, $variant, [
        UploadedFile::fake()->image('anh.jpg', 1000, 1000),
    ]));
    $media = $variant->gallery()->with('media')->first()->media;

    expect(app(MediaUrls::class)->image($media->id, 400))->toBe($media->url(400))
        ->and(app(MediaUrls::class)->image(999_999, 400))->toBeNull()
        ->and(app(MediaUrls::class)->image(null, 400))->toBeNull();

    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(Settings::class)->set('core', 'storefront.placeholder_image', $media->id));
    expect(app(MediaUrls::class)->image(null, 160))->toBe($media->url(160))->and(app(MediaUrls::class)->image(999_999, 160))->toBe($media->url(160));
});
