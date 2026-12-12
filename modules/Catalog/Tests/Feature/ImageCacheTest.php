<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Application\Media\ImageCache;
use Modules\Catalog\Application\Media\ImageSizes;
use Modules\Catalog\Application\Media\MediaLibrary;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Catalog\Contracts\MediaUrls;
use Modules\Catalog\Persistence\Models\Media;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Tenancy\Contracts\Settings;

beforeEach(function () {
    Storage::fake('public');
    $this->cacheDir = storage_path('framework/testing/image-cache-'.bin2hex(random_bytes(4)));
    config(['vanishop.media.cache.path' => $this->cacheDir, 'vanishop.media.cache.widths' => [400, 800, 1600]]);
    app()->forgetInstance(ImageCache::class);
    $this->library = app(MediaLibrary::class);
});

afterEach(fn () => File::deleteDirectory($this->cacheDir));

it('url(width): bản nhỏ nhất rộng ≥ width trong /cache, giữ định dạng gốc; không phóng to → ảnh gốc đã xử lý', function () {
    $large = $this->library->store(UploadedFile::fake()->image('dam.jpg', 1200, 1500));
    $small = $this->library->store(UploadedFile::fake()->image('logo.png', 300, 100));
    $prefix = asset('cache/media/'.substr($large->checksum, 0, 2).'/'.$large->checksum);

    expect($large->url(400))->toBe("{$prefix}-w400.jpg")
        ->and($large->url(500))->toBe("{$prefix}-w800.jpg")
        ->and($large->url(1600))->toBe($large->url())
        ->and($large->url())->toBe("{$prefix}-o4160h6240.jpg")
        ->and($small->url(400))->toBe($small->url())
        ->and(File::exists($this->cacheDir))->toBeFalse();
});

it('request đầu tiên tạo file cache đúng kích thước rồi trả về; lần sau dùng lại file', function () {
    $media = $this->library->store(UploadedFile::fake()->image('dam.png', 1200, 1500));
    $url = parse_url($media->url(400), PHP_URL_PATH);

    $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')
        ->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');

    $file = app(ImageCache::class)->path($media->checksum, 'w400', 'png');
    expect(getimagesize($file))->toMatchArray([0 => 400, 1 => 500, 'mime' => 'image/png']);

    $modified = filemtime($file);
    $this->travel(5)->seconds();
    $this->get($url)->assertOk();
    clearstatcache();
    expect(filemtime($file))->toBe($modified);
});

it('chỉ tạo đúng chiều rộng/đuôi file của cấu hình: kích thước tuỳ ý, phóng to, sai đuôi, ảnh lạ → 404', function () {
    $media = $this->library->store(UploadedFile::fake()->image('dam.jpg', 1000, 1200));
    $base = '/cache/media/'.substr($media->checksum, 0, 2).'/'.$media->checksum;

    $this->get("{$base}-w500.jpg")->assertNotFound();
    $this->get("{$base}-w1600.jpg")->assertNotFound();
    $this->get("{$base}-w400.webp")->assertNotFound();
    $this->get('/cache/media/ff/'.str_repeat('f', 64).'-w400.jpg')->assertNotFound();
    $this->get('/cache/media/00/'.$media->checksum.'-w400.jpg')->assertNotFound();

    expect(File::exists($this->cacheDir.'/media'))->toBeFalse();
});

it('ảnh hỏng không giải mã được → chuyển về ảnh gốc, không tạo file', function () {
    $media = $this->library->store(UploadedFile::fake()->image('dam.jpg', 1000, 1200));
    Storage::disk('public')->put($media->path, 'không phải ảnh');

    $this->get(parse_url($media->url(400), PHP_URL_PATH))->assertRedirect(app(ImageCache::class)->sourceUrl($media));
    $this->get(parse_url($media->url(400), PHP_URL_PATH).'?resized=1')->assertNotFound();
    $this->get(parse_url($media->url(), PHP_URL_PATH))->assertRedirect(app(ImageCache::class)->sourceUrl($media));

    expect(File::exists(app(ImageCache::class)->path($media->checksum, 'w400', 'jpg')))->toBeFalse();
});

it('ảnh gốc dùng chung: thu vừa khung cấu hình, ảnh nhỏ hơn khung vẫn qua xử lý; srcset/MediaData theo kích thước đã thu; video giữ file gốc', function () {
    config(['vanishop.media.cache.original' => ['width' => 600, 'height' => 900]]);
    $large = $this->library->store(UploadedFile::fake()->image('dam.jpg', 1200, 1500));
    $small = $this->library->store(UploadedFile::fake()->image('logo.png', 300, 100));
    $cache = app(ImageCache::class);

    expect($large->url())->toEndWith("{$large->checksum}-o600h900.jpg")
        ->and($large->srcset())->toEndWith("{$large->checksum}-o600h900.jpg 600w")
        ->and(app(MediaDirectory::class)->find([$large->id])[$large->id])->toMatchArray(['url' => $large->url(), 'width' => 600, 'height' => 750])
        ->and(app(MediaUrls::class)->url($large->id))->toBe($large->url());

    $this->get(parse_url($large->url(), PHP_URL_PATH))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect(getimagesize($cache->path($large->checksum, 'o600h900', 'jpg')))->toMatchArray([0 => 600, 1 => 750]);
    $this->get(parse_url($small->url(), PHP_URL_PATH))->assertOk();
    expect(getimagesize($cache->path($small->checksum, 'o600h900', 'png')))->toMatchArray([0 => 300, 1 => 100]);

    // Khung cũ/không đúng cấu hình → 404 (không tạo kích thước tuỳ ý).
    $this->get('/cache/media/'.substr($large->checksum, 0, 2).'/'.$large->checksum.'-o4160h6240.jpg')->assertNotFound();

    $video = Media::query()->create(['disk' => 'public', 'path' => 'media/aa/video.mp4', 'folder' => '', 'original_name' => 'clip.mp4', 'mime_type' => 'video/mp4', 'size_bytes' => 10, 'checksum' => str_repeat('a', 64)]);
    expect($video->url())->toBe(Storage::disk('public')->url('media/aa/video.mp4'));

    $cache->forget($large);
    expect(File::exists($cache->path($large->checksum, 'o600h900', 'jpg')))->toBeFalse();
});

it('vani:media:cache --warm tạo trước mọi bản, --clear xoá hết', function () {
    $media = $this->library->store(UploadedFile::fake()->image('dam.jpg', 1000, 1200));
    $cache = app(ImageCache::class);

    // Số bản phụ thuộc preset của plugin đang bật (vd. `vani.storefront-extras` bundled) — chỉ kiểm bản của Core.
    $this->artisan('vani:media:cache --warm')->expectsOutputToContain('bản thu nhỏ trong cache')->assertSuccessful();
    expect(File::exists($cache->path($media->checksum, 'o4160h6240', 'jpg')))->toBeTrue()
        ->and(File::exists($cache->path($media->checksum, 'w400', 'jpg')))->toBeTrue()
        ->and(File::exists($cache->path($media->checksum, 'w800', 'jpg')))->toBeTrue();

    $this->artisan('vani:media:cache --clear')->assertSuccessful();
    expect(File::exists($cache->path($media->checksum, 'w400', 'jpg')))->toBeFalse();

    $this->artisan('vani:media:cache')->assertFailed();
});

it('ảnh sản phẩm cắt theo tỉ lệ cấu hình (mặc định 2:3), không phóng to; "giữ tỉ lệ gốc" thì như ảnh thường', function () {
    $media = $this->library->store(UploadedFile::fake()->image('dam.jpg', 1000, 1200));
    $prefix = asset('cache/media/'.substr($media->checksum, 0, 2).'/'.$media->checksum);

    // Khung 2:3 lớn nhất trong 1000×1200 rộng 800 → có 400, 800; không có 1600.
    expect($media->url(400, 'product'))->toBe("{$prefix}-w400h600c.jpg")
        ->and($media->url(1000, 'product'))->toBe($media->url())
        ->and($media->srcset('product'))->toBe("{$prefix}-w400h600c.jpg 400w, {$prefix}-w800h1200c.jpg 800w");

    $this->get(parse_url($media->url(800, 'product'), PHP_URL_PATH))->assertOk();
    expect(getimagesize(app(ImageCache::class)->path($media->checksum, 'w800h1200c', 'jpg')))->toMatchArray([0 => 800, 1 => 1200]);

    app(Settings::class)->set('core', 'media.product_ratio', 'original');
    app()->forgetInstance(ImageSizes::class);
    app()->forgetInstance(ImageCache::class);
    expect($media->url(400, 'product'))->toBe("{$prefix}-w400.jpg");
});

it('Admin → Kích thước ảnh: đổi bề rộng/tỉ lệ đổi URL; kích thước ngoài cấu hình → 404; xoá cache', function () {
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'media.view', 'media.manage'])->create(), 'staff');
    $media = $this->library->store(UploadedFile::fake()->image('dam.jpg', 1200, 1800));
    $base = '/cache/media/'.substr($media->checksum, 0, 2).'/'.$media->checksum;

    $this->get('/admin/media/sizes')->assertInertia(fn (mixed $page) => $page->component('Catalog::Media/Sizes')
        ->where('widths', [400, 800, 1600])->where('productRatio', '2:3')->where('productSizes.0.height', 600));

    $this->put('/admin/media/sizes', ['widths' => [300, 600], 'product_ratio' => '3:4', 'quality' => 75])->assertSessionHasNoErrors();
    $this->put('/admin/media/sizes', ['widths' => [5], 'product_ratio' => '3:4', 'quality' => 75])->assertSessionHasErrors('widths.0');
    $this->put('/admin/media/sizes', ['widths' => [300], 'product_ratio' => '9:16', 'quality' => 75])->assertSessionHasErrors('product_ratio');

    app()->forgetInstance(ImageSizes::class);
    app()->forgetInstance(ImageCache::class);
    expect($media->fresh()->url(500, 'product'))->toEndWith('-w600h800c.jpg')
        ->and($media->fresh()->url(500))->toEndWith('-w600.jpg');
    $this->get("{$base}-w600h800c.jpg")->assertOk();
    $this->get("{$base}-w400.jpg")->assertNotFound();      // bề rộng cũ không còn trong cấu hình
    $this->get("{$base}-w600h900c.jpg")->assertNotFound(); // tỉ lệ cũ

    $this->post('/admin/media/sizes/flush')->assertRedirect();
    expect(File::exists($this->cacheDir.'/media'))->toBeFalse();
});

it('cắt ảnh sản phẩm quanh điểm lấy nét và tái tạo đúng ảnh từ URL cũ sau khi đổi điểm', function () {
    $fixture = UploadedFile::fake()->image('ba-dai-mau.png', 1200, 600);
    $image = imagecreatetruecolor(1200, 600);
    imagefilledrectangle($image, 0, 0, 399, 599, 0xFF0000);
    imagefilledrectangle($image, 400, 0, 799, 599, 0x00FF00);
    imagefilledrectangle($image, 800, 0, 1199, 599, 0x0000FF);
    imagepng($image, $fixture->getRealPath());
    $media = $this->library->store($fixture);
    $center = $media->url(400, 'product');
    $uncropped = $media->url(400);
    $endpoint = "/admin/media/items/{$media->id}/focal-point";
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'media.view', 'media.manage'])->create(), 'staff');
    $this->postJson($endpoint, ['x' => 100, 'y' => 50])->assertOk()->assertJsonPath('item.focal_point', ['x' => 100, 'y' => 50]);
    $right = $media->refresh()->url(400, 'product');
    $this->postJson($endpoint, ['x' => 0, 'y' => 50])->assertOk();
    $left = $media->refresh()->url(400, 'product');

    expect($left)->not->toBe($right)->and($right)->not->toBe($center);
    expect($media->url(400))->toBe($uncropped)->and($media->srcset('product'))->toContain($left.' 400w');
    foreach ([[$left, 0xFF0000], [$center, 0x00FF00], [$right, 0x0000FF]] as [$url, $color]) {
        $response = $this->get(parse_url($url, PHP_URL_PATH))->assertOk();
        $file = $response->baseResponse->getFile()->getPathname();
        $crop = imagecreatefrompng($file);
        expect([imagesx($crop), imagesy($crop)])->toBe([400, 600])
            ->and(imagecolorat($crop, 200, 300))->toBe($color);
    }
    $forged = str_replace('-f0-50-', '-f1-50-', parse_url($left, PHP_URL_PATH));
    $this->get($forged)->assertNotFound();

    $this->postJson($endpoint, ['x' => 50, 'y' => 50])->assertOk()->assertJsonPath('item.focal_point', null);
    expect($media->refresh()->url(400, 'product'))->toBe($center);
});

it('điểm lấy nét yêu cầu quyền quản lý ảnh, tọa độ hợp lệ và tệp ảnh', function () {
    $media = $this->library->store(UploadedFile::fake()->image('anh.png', 800, 800));
    $video = Media::query()->create([
        'disk' => 'public', 'path' => 'video.mp4', 'original_name' => 'video.mp4', 'mime_type' => 'video/mp4',
        'size_bytes' => 100, 'width' => 800, 'height' => 800, 'checksum' => str_repeat('1', 64),
    ]);
    $url = "/admin/media/items/{$media->id}/focal-point";
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'media.view'])->create(), 'staff');
    $this->postJson($url, ['x' => 70, 'y' => 30])->assertForbidden();
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'media.manage'])->create(), 'staff');
    $this->postJson($url, ['x' => 101, 'y' => 30])->assertUnprocessable()->assertJsonValidationErrors('x');
    $this->postJson("/admin/media/items/{$video->id}/focal-point", ['x' => 70, 'y' => 30])->assertUnprocessable()->assertJsonValidationErrors('image');
    expect($media->refresh()->focalPoint())->toBeNull();
});

it('lưu bề rộng sản phẩm riêng và tạo ảnh đúng kích thước tự tạo qua URL', function () {
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'media.view', 'media.manage'])->create(), 'staff');
    $media = $this->library->store(UploadedFile::fake()->image('banner.png', 1200, 1800));
    $presets = [
        ['code' => 'mobile-banner', 'label' => 'Banner mobile', 'width' => 300, 'height' => 500, 'crop' => true],
        ['code' => 'fit-banner', 'label' => 'Banner giữ tỉ lệ', 'width' => 300, 'height' => 240, 'crop' => false],
    ];
    // 6000 px ở tỉ lệ 2:3 cao 9000 > ImageSize::MAX (8000): ảnh sản phẩm kế thừa bề rộng chung thì bỏ cỡ này.
    $payload = ['widths' => [320, 640, 6000], 'product_widths' => [480, 240], 'product_ratio' => '2:3', 'quality' => 80, 'custom_sizes' => $presets];

    $this->putJson('/admin/media/sizes', $payload)->assertRedirect();
    $this->get('/admin/media/sizes')->assertInertia(fn (mixed $page) => $page
        ->where('widths', [320, 640, 6000])->where('productWidths', [240, 480])->where('customSizes', $presets));

    expect($media->url(350))->toEndWith('-w640.png')
        ->and($media->url(350, 'product'))->toEndWith('-w480h720c.png')
        ->and($media->srcset('product'))->toContain(' 240w', ' 480w')->not->toContain(' 320w', ' 640w');
    foreach (['custom.mobile-banner' => [300, 500], 'custom.fit-banner' => [160, 240]] as $name => $dimensions) {
        $response = $this->get(parse_url($media->url($name), PHP_URL_PATH))->assertOk();
        expect(getimagesize($response->baseResponse->getFile()->getPathname()))->toMatchArray($dimensions);
    }

    $this->putJson('/admin/media/sizes', array_replace($payload, ['product_widths' => null, 'custom_sizes' => []]))->assertRedirect();
    $this->get('/admin/media/sizes')->assertInertia(fn (mixed $page) => $page
        ->where('productWidths', null)->where('customSizes', [])->has('productSizes', 2));
    expect($media->url(350, 'product'))->toEndWith('-w640h960c.png')
        ->and($media->url('custom.mobile-banner'))->toBe($media->url());
});

it('từ chối cấu hình resize sai trước khi lưu bất kỳ kích thước nào', function (array $fields, string $error) {
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'media.view', 'media.manage'])->create(), 'staff');
    $payload = ['widths' => [500], 'product_ratio' => '2:3', 'quality' => 80];

    $this->putJson('/admin/media/sizes', array_replace($payload, $fields))
        ->assertUnprocessable()->assertJsonValidationErrors($error);
    expect(app(ImageSizes::class)->widths())->toBe([400, 800, 1600]);
})->with([
    'tỉ lệ làm ảnh vượt chiều cao tối đa' => [['product_widths' => [400, 6000]], 'product_widths.1'], // 2:3 → cao 9000 > 8000
    'cắt khung thiếu chiều cao' => [['custom_sizes' => [
        ['code' => 'crop', 'label' => 'Banner', 'width' => 400, 'height' => null, 'crop' => true],
    ]], 'custom_sizes.0.height'],
    'mã kích thước trùng' => [['custom_sizes' => [
        ['code' => 'banner', 'label' => 'Banner 1', 'width' => 400, 'crop' => false],
        ['code' => 'banner', 'label' => 'Banner 2', 'width' => 500, 'crop' => false],
    ]], 'custom_sizes.1.code'],
]);

it('chỉ cho nhân viên có quyền quản lý ảnh lưu cấu hình resize', function () {
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'media.view'])->create(), 'staff');

    $this->get('/admin/media/sizes')->assertInertia(fn (mixed $page) => $page->where('canManage', false));
    $this->putJson('/admin/media/sizes', ['widths' => [320], 'product_ratio' => '2:3', 'quality' => 80])->assertForbidden();
});
