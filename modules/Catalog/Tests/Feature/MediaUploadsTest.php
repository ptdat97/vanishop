<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Application\Media\ImageCache;
use Modules\Catalog\Contracts\MediaUploads;
use Modules\Catalog\Persistence\Models\Media;
use Modules\Catalog\Testing\MediaUploadsContract;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

require_once __DIR__.'/CatalogTestHelpers.php';

beforeEach(function () {
    Storage::fake('public');
    $this->cacheDir = storage_path('framework/testing/image-cache-'.bin2hex(random_bytes(4)));
    config(['vanishop.media.cache.path' => $this->cacheDir]);
    app()->forgetInstance(ImageCache::class);
});

afterEach(fn () => File::deleteDirectory($this->cacheDir));

MediaUploadsContract::define('core', fn (): MediaUploads => app(MediaUploads::class));

it('ảnh khách gửi không hiện trong Thư viện ảnh, kể cả khi tìm theo tên', function () {
    app(MediaUploads::class)->store(UploadedFile::fake()->image('khach-mac.jpg', 320, 420), 'acme.reviews');
    $this->actingAs(T::staff(['admin.access', 'media.view']), 'staff');

    $this->getJson('/admin/media/browse')->assertOk()->assertJsonPath('meta.total', 0)->assertJsonPath('folders', []);
    $this->getJson('/admin/media/browse?keyword=khach-mac')->assertOk()->assertJsonPath('meta.total', 0);
});

it('không xoá ảnh của thư viện khi khách gửi trùng nội dung; nhân viên tải lại ảnh khách thì thành ảnh thư viện', function () {
    $this->actingAs(T::staff(['admin.access', 'media.view', 'media.manage']), 'staff');
    $uploads = app(MediaUploads::class);
    $file = UploadedFile::fake()->image('ao.jpg', 330, 430);
    $fromCustomer = $uploads->store($file, 'acme.reviews')->id;
    $this->postJson('/admin/media/upload', ['images' => [$file]])->assertOk()->assertJsonPath('items.0.id', $fromCustomer);
    $this->getJson('/admin/media/browse')->assertJsonPath('meta.total', 1);

    expect($uploads->store($file, 'acme.reviews')->id)->toBe($fromCustomer);
    $uploads->discard($fromCustomer);
    expect(Media::query()->whereKey($fromCustomer)->exists())->toBeTrue();
});

it('URL phục vụ ra ngoài không chứa EXIF của ảnh khách gửi', function () {
    $image = imagecreatetruecolor(40, 60);
    ob_start();
    imagejpeg($image);
    $jpeg = (string) ob_get_clean();
    $payload = "Exif\0\0GPS-21.0278-105.8342";
    $path = tempnam(sys_get_temp_dir(), 'exif');
    file_put_contents($path, substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($payload) + 2).$payload.substr($jpeg, 2));

    $media = app(MediaUploads::class)->store(new UploadedFile($path, 'gps.jpg', 'image/jpeg', null, true), 'acme.reviews');
    $served = $this->get($media->url)->assertOk();
    $bytes = $served->baseResponse instanceof BinaryFileResponse ? (string) file_get_contents($served->baseResponse->getFile()->getPathname()) : (string) $served->getContent();

    expect($bytes)->not->toBe('')->not->toContain('GPS-21.0278');
});
