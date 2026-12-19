<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Application\Media\EloquentMediaUrls;
use Modules\Catalog\Application\Media\ImageCache;
use Modules\Catalog\Contracts\MediaUrls;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\Media;
use Modules\Catalog\Persistence\Models\OptionType;
use Modules\Catalog\Persistence\Models\OptionValue;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Pricing\Tests\Feature\PricingTestHelpers;
use Modules\Shared\Contracts\Settings;

require_once __DIR__.'/CatalogTestHelpers.php';
require_once __DIR__.'/../../../Pricing/Tests/Feature/PricingTestHelpers.php';

beforeEach(function () {
    Storage::fake('public');
    $this->cacheDir = storage_path('framework/testing/image-cache-'.bin2hex(random_bytes(4)));
    config(['vanishop.media.cache.path' => $this->cacheDir]);
    app()->forgetInstance(ImageCache::class);
    $this->base = '/admin/media';
    $this->actingAs(T::staff(['admin.access', 'catalog.view', 'catalog.manage', 'media.view', 'media.manage']), 'staff');
});

afterEach(fn () => File::deleteDirectory($this->cacheDir));

/** Form sửa danh mục với ảnh chọn từ Thư viện ảnh (khuôn Admin chung của thương hiệu/danh mục/bộ sưu tập). */
function categoryWithImage(Category $category, ?int $mediaId): array
{
    return ['slug' => $category->slug, 'parent_id' => null, 'status' => 'active', 'position' => 0, 'lock_version' => $category->fresh()->lock_version,
        'translations' => ['vi' => ['name' => 'Đầm']], 'image_media_id' => $mediaId];
}

function uploadTo(string $folder, array $files): array
{
    return test()->postJson('/admin/media/upload', ['folder' => $folder, 'images' => $files])->assertOk()->json('items');
}

it('phân quyền: xem/chọn ảnh cần media.view, thao tác ghi cần media.manage', function () {
    $this->actingAs(T::staff(), 'staff');
    $this->get($this->base)->assertForbidden();
    $this->getJson("{$this->base}/browse")->assertForbidden();
    $this->get('/admin/catalog/products')->assertInertia(fn (Assert $page) => $page->where('urls.media', null));

    $this->actingAs(T::staff(['admin.access', 'media.view']), 'staff');
    $this->get($this->base)->assertInertia(fn (Assert $page) => $page->component('Catalog::Media/Index')->where('canManage', false)->where('urls.media', url($this->base)));
    $this->getJson("{$this->base}/browse")->assertOk()->assertJsonPath('can_manage', false);
    $this->postJson("{$this->base}/upload", ['images' => [UploadedFile::fake()->image('a.jpg')]])->assertForbidden();
    $this->postJson("{$this->base}/folders", ['name' => 'Sản phẩm'])->assertForbidden();
    $this->postJson("{$this->base}/items/delete", ['ids' => [1]])->assertForbidden();
});

it('thư mục ảo: tạo lồng nhau (slug), đổi tên kéo theo thư mục con và ảnh, chỉ xoá thư mục rỗng', function () {
    $this->postJson("{$this->base}/folders", ['name' => 'Sản phẩm'])->assertOk()->assertJsonPath('path', 'san-pham');
    $this->postJson("{$this->base}/folders", ['parent' => 'san-pham', 'name' => 'Áo thun'])->assertOk()->assertJsonPath('path', 'san-pham/ao-thun');
    $this->postJson("{$this->base}/folders", ['name' => 'san pham'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->postJson("{$this->base}/folders", ['parent' => 'khong-co', 'name' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('parent');
    $this->postJson("{$this->base}/folders", ['name' => '!!!'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->postJson("{$this->base}/folders", ['parent' => 'san-pham/ao-thun', 'name' => 'c3'])->assertOk();
    $this->postJson("{$this->base}/folders", ['parent' => 'san-pham/ao-thun/c3', 'name' => 'c4'])->assertOk();
    $this->postJson("{$this->base}/folders", ['parent' => 'san-pham/ao-thun/c3/c4', 'name' => 'c5'])->assertUnprocessable();

    [$image] = uploadTo('san-pham/ao-thun', [UploadedFile::fake()->image('ao-trang.jpg', 800, 1000)]);

    $this->postJson("{$this->base}/folders/rename", ['path' => 'san-pham', 'name' => 'Hàng mới'])->assertOk()->assertJsonPath('path', 'hang-moi');
    $this->getJson("{$this->base}/browse?folder=hang-moi/ao-thun")->assertOk()
        ->assertJsonPath('folders', ['hang-moi', 'hang-moi/ao-thun', 'hang-moi/ao-thun/c3', 'hang-moi/ao-thun/c3/c4'])
        ->assertJsonPath('items.0.id', $image['id'])
        ->assertJsonPath('items.0.folder', 'hang-moi/ao-thun');

    $this->postJson("{$this->base}/folders/delete", ['path' => 'hang-moi'])->assertUnprocessable()->assertJsonValidationErrors('folder');
    $this->postJson("{$this->base}/folders/delete", ['path' => 'hang-moi/ao-thun/c3/c4'])->assertOk();
    $this->postJson("{$this->base}/folders/delete", ['path' => ''])->assertUnprocessable();
});

it('tải lên: chỉ ảnh hợp lệ; ảnh trùng nội dung dùng lại ảnh cũ; duyệt theo thư mục, tìm theo tên mọi thư mục, sắp xếp', function () {
    $this->postJson("{$this->base}/folders", ['name' => 'Banner'])->assertOk();
    $photo = UploadedFile::fake()->image('dam-lua.jpg', 900, 1200);
    [$first] = uploadTo('', [$photo, UploadedFile::fake()->image('ao-so-mi.png', 600, 800)]);
    $again = uploadTo('banner', [$photo]);

    expect($again[0]['id'])->toBe($first['id'])->and($again[0]['folder'])->toBe('')
        ->and($first)->toMatchArray(['name' => 'dam-lua.jpg', 'width' => 900, 'height' => 1200, 'usages_count' => 0]);

    $this->postJson("{$this->base}/upload", ['images' => [UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]])->assertUnprocessable()->assertJsonValidationErrors('images.0');
    $this->postJson("{$this->base}/upload", ['folder' => 'khong-co', 'images' => [UploadedFile::fake()->image('a.jpg')]])->assertUnprocessable()->assertJsonValidationErrors('folder');

    $this->getJson("{$this->base}/browse?folder=banner")->assertOk()->assertJsonCount(0, 'items');
    $this->getJson("{$this->base}/browse?sort=original_name&order=asc")->assertOk()->assertJsonPath('items.*.name', ['ao-so-mi.png', 'dam-lua.jpg']);

    uploadTo('banner', [UploadedFile::fake()->image('banner-dam-he.jpg', 1200, 600)]);
    $this->getJson("{$this->base}/browse?keyword=dam")->assertOk()->assertJsonPath('meta.total', 2);
    $this->getJson("{$this->base}/browse?keyword=100%25")->assertOk()->assertJsonPath('meta.total', 0);
});

it('ảnh chọn ở cấu hình kiểu media là "đang dùng" (không xoá được); đổi/bỏ cấu hình thì ảnh cũ xoá được — L22', function () {
    [$first, $second] = uploadTo('', [UploadedFile::fake()->image('thay-the.jpg', 600, 900), UploadedFile::fake()->image('chia-se.jpg', 1200, 630)]);
    $this->actingAs(T::staff(['admin.access', 'settings.manage', 'media.view', 'media.manage']), 'staff');

    $this->put('/admin/settings', ['namespace' => 'core', 'values' => [EloquentMediaUrls::PLACEHOLDER_SETTING => $first['id']]])->assertSessionHasNoErrors();
    $this->postJson("{$this->base}/items/delete", ['ids' => [$first['id']]])->assertOk()->assertJsonPath('deleted', 0)->assertJsonPath('in_use', 1);

    // Đổi sang ảnh khác: ảnh mới đang dùng, ảnh cũ được thả.
    $this->put('/admin/settings', ['namespace' => 'core', 'values' => [EloquentMediaUrls::PLACEHOLDER_SETTING => $second['id']]])->assertSessionHasNoErrors();
    $this->postJson("{$this->base}/items/delete", ['ids' => [$second['id']]])->assertOk()->assertJsonPath('in_use', 1);
    $this->postJson("{$this->base}/items/delete", ['ids' => [$first['id']]])->assertOk()->assertJsonPath('deleted', 1);

    // Bỏ cấu hình (về mặc định) → ảnh xoá được.
    T::seed(fn () => app(Settings::class)->forget('core', EloquentMediaUrls::PLACEHOLDER_SETTING));
    $this->postJson("{$this->base}/items/delete", ['ids' => [$second['id']]])->assertOk()->assertJsonPath('deleted', 1);
});

it('đổi tên, chuyển thư mục; xoá chỉ ảnh không còn dùng (kèm file gốc và bản thu nhỏ)', function () {
    $this->postJson("{$this->base}/folders", ['name' => 'Cũ'])->assertOk();
    [$used, $unused] = uploadTo('', [UploadedFile::fake()->image('dang-dung.jpg', 900, 1200), UploadedFile::fake()->image('bo-di.jpg', 900, 1201)]);

    $this->postJson("{$this->base}/items/{$unused['id']}/rename", ['name' => '  Ảnh bỏ đi  '])->assertOk()->assertJsonPath('item.name', 'Ảnh bỏ đi');
    $this->postJson("{$this->base}/items/move", ['ids' => [$unused['id']], 'folder' => 'cu'])->assertOk();
    $this->postJson("{$this->base}/items/move", ['ids' => [$unused['id']], 'folder' => 'khong-co'])->assertUnprocessable();
    expect(Media::query()->find($unused['id'])->folder)->toBe('cu');

    $category = T::seed(fn () => Category::factory()->create());
    $this->put("/admin/catalog/categories/{$category->id}", categoryWithImage($category, $used['id']))->assertSessionHasNoErrors();

    $unusedMedia = Media::query()->find($unused['id']);
    $this->get(parse_url($unusedMedia->url(400), PHP_URL_PATH))->assertOk();
    $cached = app(ImageCache::class)->path($unusedMedia->checksum, 'w400', 'jpg');
    expect(File::exists($cached))->toBeTrue();

    $this->postJson("{$this->base}/items/delete", ['ids' => [$used['id'], $unused['id']]])->assertOk()->assertJsonPath('deleted', 1)->assertJsonPath('in_use', 1);

    expect(Media::query()->find($unused['id']))->toBeNull()
        ->and(Media::query()->find($used['id']))->not->toBeNull()
        ->and(File::exists($cached))->toBeFalse();
    Storage::disk('public')->assertMissing($unusedMedia->path);
    $this->getJson("{$this->base}/browse")->assertJsonPath('items.0.usages_count', 1);
});

it('chọn từ thư viện: gắn ảnh có sẵn vào SKU (bỏ qua ảnh đã có) và làm ảnh danh mục', function () {
    $items = uploadTo('', [UploadedFile::fake()->image('a.jpg', 900, 1200), UploadedFile::fake()->image('b.jpg', 900, 1201)]);
    $ids = array_column($items, 'id');
    $product = T::product();
    [$variant] = PricingTestHelpers::variants($product, ['S']);
    $url = "/admin/catalog/products/{$product->id}/variants/{$variant->id}/images/library";

    $this->post($url, ['media_ids' => [$ids[0]]])->assertSessionHasNoErrors();
    $this->post($url, ['media_ids' => $ids])->assertSessionHasNoErrors();
    expect(T::seed(fn () => $variant->gallery()->pluck('media_id')->all()))->toBe($ids);

    $this->post($url, ['media_ids' => [999_999]])->assertSessionHasErrors('images');

    $category = T::seed(fn () => Category::factory()->create());
    $this->put("/admin/catalog/categories/{$category->id}", categoryWithImage($category, $ids[1]))->assertSessionHasNoErrors();
    $mediable = T::seed(fn () => $category->media()->sole());
    expect($mediable->media_id)->toBe($ids[1]);
    // Lưu lại form với ảnh cũ giữ nguyên bản ghi gắn ảnh; chọn ảnh không tồn tại báo lỗi tại ô ảnh; bỏ chọn thì gỡ ảnh.
    $this->put("/admin/catalog/categories/{$category->id}", categoryWithImage($category, $ids[1]))->assertSessionHasNoErrors();
    expect(T::seed(fn () => $category->media()->sole()->id))->toBe($mediable->id);
    $this->put("/admin/catalog/categories/{$category->id}", categoryWithImage($category, 999_999))->assertSessionHasErrors('image_media_id');
    $this->put("/admin/catalog/categories/{$category->id}", categoryWithImage($category, null))->assertSessionHasNoErrors();
    expect(T::seed(fn () => $category->media()->count()))->toBe(0);

    $this->actingAs(T::staff(['admin.access', 'catalog.view']), 'staff');
    $this->post($url, ['media_ids' => $ids])->assertForbidden();
});

it('gán một bộ ảnh cho nhiều SKU cùng lúc: giữ thứ tự đã chọn, bỏ ảnh SKU đã có; vượt giới hạn hay SKU lạ thì không gán gì', function () {
    $ids = array_column(uploadTo('', [UploadedFile::fake()->image('a.jpg', 900, 1200), UploadedFile::fake()->image('b.jpg', 900, 1201)]), 'id');
    $product = T::product();
    [$small, $medium, $large] = PricingTestHelpers::variants($product, ['S', 'M', 'L']);
    $url = "/admin/catalog/products/{$product->id}/images/assign";
    $gallery = fn (mixed $variant): array => T::seed(fn () => $variant->gallery()->pluck('media_id')->all());

    $this->post("/admin/catalog/products/{$product->id}/variants/{$small->id}/images/library", ['media_ids' => [$ids[1]]])->assertSessionHasNoErrors();
    $this->post($url, ['media_ids' => [$ids[1], $ids[0]], 'variant_ids' => [$small->id, $medium->id]])->assertSessionHasNoErrors()->assertSessionHas('success');
    expect($gallery($small))->toBe([$ids[1], $ids[0]])
        ->and($gallery($medium))->toBe([$ids[1], $ids[0]])
        ->and($gallery($large))->toBe([]);

    $foreign = PricingTestHelpers::variants(T::product(), ['XL'])[0];
    $this->post($url, ['media_ids' => [$ids[0]], 'variant_ids' => [$large->id, $foreign->id]])->assertSessionHasErrors('variant_ids');
    expect($gallery($large))->toBe([]);

    // SKU đầu (S) gán được, SKU sau (L) đã đủ 20 ảnh → huỷ cả lượt, S giữ nguyên.
    T::seed(fn () => collect(range(1, 20))->each(fn (int $position) => $large->gallery()->create(['media_id' => $ids[1], 'role' => 'gallery', 'position' => $position])));
    $other = array_column(uploadTo('', [UploadedFile::fake()->image('c.jpg', 900, 1202)]), 'id');
    $this->post($url, ['media_ids' => $other, 'variant_ids' => [$small->id, $large->id]])->assertSessionHasErrors('images');
    expect($gallery($small))->toBe([$ids[1], $ids[0]]);

    $this->actingAs(T::staff(['admin.access', 'catalog.view']), 'staff');
    $this->post($url, ['media_ids' => [$ids[0]], 'variant_ids' => [$medium->id]])->assertForbidden();
});

it('ô chọn ảnh dùng chung: /admin/media/items trả ảnh theo id (giữ thứ tự, bỏ id không còn), cần media.view', function () {
    [$a, $b] = uploadTo('', [UploadedFile::fake()->image('a.jpg', 800, 1200), UploadedFile::fake()->image('b.jpg', 640, 960)]);

    $this->getJson("{$this->base}/items?ids[]={$b['id']}&ids[]=999999&ids[]={$a['id']}")->assertOk()
        ->assertJsonPath('items.0.id', $b['id'])->assertJsonPath('items.1.id', $a['id'])->assertJsonCount(2, 'items');

    $this->actingAs(T::staff(['admin.access']), 'staff');
    $this->getJson("{$this->base}/items?ids[]={$a['id']}")->assertForbidden();
});

it('kiểu trường media: FieldDefinition nhận id ảnh; cấu hình "Ảnh thay thế" là ô chọn ảnh', function () {
    $field = FieldDefinition::media('cover', 'Ảnh bìa', required: true);
    expect($field->rules())->toBe(['required', 'integer', 'min:1'])
        ->and(collect(app(Settings::class)->definitions('core'))->firstWhere('key', EloquentMediaUrls::PLACEHOLDER_SETTING)?->type)->toBe('media');
});

it('logo thương hiệu chọn từ Thư viện ảnh: khai báo đang dùng, storefront dùng bản thu nhỏ; xoá thương hiệu bỏ khai báo', function () {
    [$logo] = uploadTo('', [UploadedFile::fake()->image('logo.png', 900, 300)]);
    $brand = T::seed(fn () => Brand::factory()->create(['slug' => 'lumiere', 'code' => 'LM', 'status' => 'active']));
    $payload = ['code' => 'LM', 'slug' => 'lumiere', 'name' => 'Lumière', 'description' => null, 'status' => 'active', 'position' => 0];

    $this->put("/admin/catalog/brands/{$brand->id}", [...$payload, 'logo_media_id' => 999999])->assertSessionHasErrors('logo_media_id');
    $this->put("/admin/catalog/brands/{$brand->id}", [...$payload, 'logo_media_id' => $logo['id'], 'lock_version' => $brand->fresh()->lock_version])->assertSessionHasNoErrors();

    expect(DB::table('mediables')->where(['media_id' => $logo['id'], 'mediable_type' => 'brand', 'role' => 'logo'])->exists())->toBeTrue()
        ->and($this->getJson('/api/storefront/v1/brands/lumiere')->assertOk()->json('data.logo_url'))->toContain('-w400.');

    $this->delete("/admin/catalog/brands/{$brand->id}")->assertRedirect();
    expect(DB::table('mediables')->where('media_id', $logo['id'])->exists())->toBeFalse();
});

/** MP4 tối thiểu: ftyp + moov/trak/tkhd (version 0) mang kích thước khung $width×$height. */
function fakeMp4(string $name, int $width, int $height): UploadedFile
{
    $box = fn (string $type, string $body): string => pack('N', 8 + strlen($body)).$type.$body;
    $tkhd = "\0\0\0\x03".str_repeat("\0", 20).str_repeat("\0", 8).str_repeat("\0", 8).str_repeat("\0", 36).pack('N', $width * 65536).pack('N', $height * 65536);
    $bytes = $box('ftyp', 'isom'."\0\0\x02\0".'isomiso2mp41').$box('moov', $box('trak', $box('tkhd', $tkhd)));

    return UploadedFile::fake()->createWithContent($name, $bytes.str_repeat("\0", 2048));
}

/** WebM có Segment chưa biết kích thước và track âm thanh trước track video. */
function fakeWebmWithDimensions(string $name): UploadedFile
{
    $element = fn (string $id, string $payload): string => $id.chr(0x80 | strlen($payload)).$payload;
    $entry = fn (int $type, int $width, int $height): string => $element("\xAE",
        $element("\x83", chr($type)).$element("\xE0",
            $element("\xB0", pack('n', $width)).$element("\xBA", pack('n', $height))));
    $header = $element("\x1A\x45\xDF\xA3", $element("\x42\x82", 'webm'));
    $tracks = $element("\x16\x54\xAE\x6B", $entry(2, 1, 1).$entry(1, 720, 1280));

    return UploadedFile::fake()->createWithContent($name, $header."\x18\x53\x80\x67\x01".str_repeat("\xFF", 7).$tracks);
}

it('đọc khung WebM từ track video ngay cả khi Segment không có kích thước cố định', function () {
    [$video] = uploadTo('', [fakeWebmWithDimensions('hero.webm')]);
    expect($video)->toMatchArray(['kind' => 'video', 'mime_type' => 'video/webm', 'width' => 720, 'height' => 1280, 'thumb_url' => null]);
});

it('tải lại đúng video cũ bổ sung metadata và giữ ID, tên, thư mục', function () {
    $this->postJson("{$this->base}/folders", ['name' => 'banner'])->assertOk();
    [$original] = uploadTo('banner', [fakeWebmWithDimensions('hero.webm')]);
    Media::query()->whereKey($original['id'])->update(['width' => null, 'height' => null]);

    [$reused] = uploadTo('', [fakeWebmWithDimensions('renamed.webm')]);
    expect($reused)->toMatchArray(['id' => $original['id'], 'name' => 'hero.webm', 'folder' => 'banner', 'width' => 720, 'height' => 1280])
        ->and(Media::query()->count())->toBe(1);
});

it('video: tải lên MP4/WebM (giới hạn dung lượng riêng), đọc khung hình MP4, không có bản thu nhỏ; duyệt lọc theo loại', function () {
    [$mp4] = uploadTo('', [fakeMp4('hero.mp4', 1920, 1080)]);
    $webm = UploadedFile::fake()->createWithContent('doc.webm', "\x1A\x45\xDF\xA3\x9F\x42\x86\x81\x01\x42\xF7\x81\x01\x42\xF2\x81\x04\x42\xF3\x81\x08\x42\x82\x84webm\x42\x87\x81\x04\x42\x85\x81\x02".str_repeat("\0", 2048));
    [$doc] = uploadTo('', [$webm]);
    [$photo] = uploadTo('', [UploadedFile::fake()->image('anh.jpg', 800, 1200)]);

    expect($mp4)->toMatchArray(['kind' => 'video', 'mime_type' => 'video/mp4', 'width' => 1920, 'height' => 1080, 'thumb_url' => null])
        ->and($doc)->toMatchArray(['kind' => 'video', 'mime_type' => 'video/webm', 'width' => null, 'thumb_url' => null])
        ->and($photo['kind'])->toBe('image')
        ->and(app(MediaUrls::class)->url($mp4['id']))->toBe($mp4['url'])
        ->and(app(MediaUrls::class)->image($mp4['id'], 400))->toBe($mp4['url']);

    $this->getJson("{$this->base}/browse?kind=video&sort=original_name&order=asc")->assertOk()->assertJsonPath('items.*.name', ['doc.webm', 'hero.mp4'])
        ->assertJsonPath('limits.video_kb', 100 * 1024);
    $this->getJson("{$this->base}/browse?kind=image")->assertOk()->assertJsonPath('items.*.id', [$photo['id']]);
    $this->getJson("{$this->base}/browse?kind=pdf")->assertUnprocessable();

    config(['vanishop.media.max_video_kb' => 1]);
    $this->postJson("{$this->base}/upload", ['images' => [fakeMp4('lon.mp4', 640, 360)]])->assertUnprocessable()->assertJsonValidationErrors('images.0');
    $this->postJson("{$this->base}/upload", ['images' => [UploadedFile::fake()->create('clip.mov', 10, 'video/quicktime')]])->assertUnprocessable()->assertJsonValidationErrors('images.0');
});

it('kiểu trường video: FieldDefinition nhận id video của Thư viện ảnh', function () {
    expect(FieldDefinition::video('clip', 'Video', required: true)->rules())->toBe(['required', 'integer', 'min:1'])
        ->and(FieldDefinition::video('clip', 'Video')->type)->toBe('video');
});

it('lưu và sửa ảnh chung theo thứ tự, dùng lại khi SKU chưa có ảnh, hiển thị ảnh đầu ở danh sách', function () {
    skipOnMysqlSearch();
    [$first, $second, $skuImage] = array_column(uploadTo('', [
        UploadedFile::fake()->image('chung-1.jpg', 600, 800),
        UploadedFile::fake()->image('chung-2.jpg', 610, 810),
        UploadedFile::fake()->image('sku.jpg', 620, 820),
    ]), 'id');
    $data = ['product_code' => 'ANH-CHUNG', 'slug' => 'anh-chung', 'status' => 'draft', 'translations' => ['vi' => ['name' => 'Áo có ảnh chung']]];
    $this->post('/admin/catalog/products', $data + ['common_media_ids' => [$second, $first]])->assertSessionHasNoErrors();
    $product = T::seed(fn () => Product::query()->where('product_code', 'ANH-CHUNG')->sole());
    $url = "/admin/catalog/products/{$product->id}";

    $this->get("{$url}/edit")->assertInertia(fn (Assert $page) => $page->where('product.common_media_ids', [$second, $first]));
    $this->get('/admin/catalog/products?q=ANH-CHUNG&missing=image')->assertInertia(fn (Assert $page) => $page->where('pagination.total', 0));
    $cover = Media::query()->findOrFail($second)->url(160);
    $this->get('/admin/catalog/products?q=ANH-CHUNG')->assertInertia(fn (Assert $page) => $page->where('products.0.image_url', $cover));

    [$withImage, $withoutImage] = PricingTestHelpers::variants($product, ['S', 'M']);
    $this->post("{$url}/variants/{$withImage->id}/images/library", ['media_ids' => [$skuImage]])->assertSessionHasNoErrors();
    $this->put($url, array_replace($data, ['status' => 'active', 'lock_version' => $product->fresh()->lock_version]))->assertSessionHasNoErrors();
    $response = $this->getJson('/api/storefront/v1/products/anh-chung')->assertOk()
        ->assertJsonPath('data.media.common_image_ids', [$second, $first])
        ->assertJsonPath('data.media.gallery.*.id', [$second, $first, $skuImage]);
    $variants = collect($response->json('data.variants'))->keyBy('id');
    expect($variants[$withImage->id]['media']['image_ids'])->toBe([$skuImage])
        ->and($variants[$withoutImage->id]['media']['image_ids'])->toBe([$second, $first])
        ->and($withoutImage->gallery()->count())->toBe(0);

    $this->put($url, $data + ['lock_version' => $product->fresh()->lock_version, 'common_media_ids' => [999999]])
        ->assertSessionHasErrors('common_media_ids');
    expect($product->commonImages()->pluck('media_id')->all())->toBe([$second, $first]);

    $this->put($url, $data + ['lock_version' => $product->fresh()->lock_version, 'common_media_ids' => []])->assertSessionHasNoErrors();
    expect($product->commonImages()->count())->toBe(0)
        ->and($withImage->gallery()->pluck('media_id')->all())->toBe([$skuImage]);
});

it('thêm sản phẩm kèm ảnh chung theo thứ tự đã chọn, kể cả khi chưa tạo SKU', function () {
    $ids = array_column(uploadTo('', [UploadedFile::fake()->image('a.jpg', 900, 1200), UploadedFile::fake()->image('b.jpg', 900, 1201)]), 'id');
    [$ivory, $black] = T::seed(fn () => [OptionValue::factory()->color()->create(['code' => 'IVR']), OptionValue::factory()->color()->create(['code' => 'BLK'])]);
    $colorType = T::seed(fn () => (int) OptionType::query()->where('code', OptionType::COLOR)->value('id'));
    $payload = fn (string $code, array $extra = []): array => [
        'product_code' => $code, 'slug' => strtolower($code), 'status' => 'draft', 'translations' => ['vi' => ['name' => 'Áo mới']], 'common_media_ids' => [$ids[1], $ids[0]], ...$extra,
    ];
    $cell = fn (OptionValue $color, string $code): array => ['values' => [$color->id], 'enabled' => true, 'status' => 'active', 'sku' => "{$code}-{$color->code}", 'fields' => []];

    $this->post('/admin/catalog/products', $payload('NEW-02'))->assertSessionHasNoErrors()->assertRedirect();
    $draft = T::seed(fn () => Product::query()->where('product_code', 'NEW-02')->withCount('variants')->with('commonImages')->sole());
    expect($draft->variants_count)->toBe(0)
        ->and($draft->commonImages->pluck('media_id')->all())->toBe([$ids[1], $ids[0]]);

    $this->post('/admin/catalog/products', $payload('NEW-01', ['media_ids' => [$ids[0]], 'variants' => [
        'axes' => [['option_type_id' => $colorType, 'value_ids' => [$ivory->id, $black->id]]],
        'cells' => [$cell($ivory, 'NEW-01'), $cell($black, 'NEW-01')],
    ]]))->assertSessionHasNoErrors()->assertRedirect();

    $variants = T::seed(fn () => Product::query()->where('product_code', 'NEW-01')->sole()->variants()->with('gallery')->get());
    expect($variants)->toHaveCount(2)
        ->and($variants->map(fn (mixed $variant): array => $variant->gallery->pluck('media_id')->all())->all())->toBe([[], []]);
});

it('thêm sản phẩm kèm ảnh theo màu trong một lần Lưu: màu có ảnh riêng dùng ảnh riêng, màu còn lại dùng ảnh chung; màu không có SKU thì không tạo gì', function () {
    [$a, $b, $c] = array_column(uploadTo('', [UploadedFile::fake()->image('a.jpg', 900, 1200), UploadedFile::fake()->image('b.jpg', 900, 1201), UploadedFile::fake()->image('c.jpg', 900, 1202)]), 'id');
    [$ivory, $black, $red, $s, $m] = T::seed(fn () => [
        OptionValue::factory()->color()->create(['code' => 'IVR']), OptionValue::factory()->color()->create(['code' => 'BLK']), OptionValue::factory()->color()->create(['code' => 'RED']),
        OptionValue::factory()->size()->create(['code' => 'S']), OptionValue::factory()->size()->create(['code' => 'M']),
    ]);
    [$colorType, $sizeType] = T::seed(fn () => [(int) OptionType::query()->where('code', OptionType::COLOR)->value('id'), (int) OptionType::query()->where('code', OptionType::SIZE)->value('id')]);
    $cell = fn (OptionValue $color, OptionValue $size): array => ['values' => [$color->id, $size->id], 'enabled' => true, 'status' => 'active', 'sku' => "NEW-{$color->code}-{$size->code}", 'fields' => []];
    $payload = fn (string $code, array $images): array => [
        'product_code' => $code, 'slug' => strtolower($code), 'status' => 'draft', 'translations' => ['vi' => ['name' => 'Áo mới']], 'common_media_ids' => [$c],
        'variants' => [
            'axes' => [['option_type_id' => $colorType, 'value_ids' => [$ivory->id, $black->id]], ['option_type_id' => $sizeType, 'value_ids' => [$s->id, $m->id]]],
            'cells' => [$cell($ivory, $s), $cell($ivory, $m), $cell($black, $s)],
            'images' => $images,
        ],
    ];

    // Màu đỏ không có SKU nào → lỗi, không tạo sản phẩm.
    $this->post('/admin/catalog/products', $payload('NEW-02', [['value_id' => $red->id, 'media_ids' => [$a]]]))->assertSessionHasErrors('variants.images.0');
    expect(T::seed(fn () => Product::query()->where('product_code', 'NEW-02')->exists()))->toBeFalse();

    $this->post('/admin/catalog/products', $payload('NEW-01', [['value_id' => $ivory->id, 'media_ids' => [$b, $a]]]))->assertSessionHasNoErrors()->assertRedirect();
    $gallery = T::seed(fn () => Product::query()->where('product_code', 'NEW-01')->sole()->variants()->with('gallery')->get()
        ->mapWithKeys(fn (mixed $variant): array => [$variant->sku => $variant->gallery->pluck('media_id')->all()])->all());
    expect($gallery)->toBe([
        'NEW-IVR-S' => [$b, $a],
        'NEW-IVR-M' => [$b, $a],
        'NEW-BLK-S' => [],
    ]);
});

it('poster video (L24): gắn ảnh poster do trình duyệt chụp; poster đang được video dùng nên không xoá riêng; xoá video xoá luôn poster', function () {
    [$mp4] = uploadTo('', [fakeMp4('hero.mp4', 1920, 1080)]);
    [$image] = uploadTo('', [UploadedFile::fake()->image('anh.jpg', 400, 400)]);

    $this->postJson("{$this->base}/items/{$image['id']}/poster", ['poster' => UploadedFile::fake()->image('p.jpg', 640, 360)])->assertStatus(422);
    $item = $this->postJson("{$this->base}/items/{$mp4['id']}/poster", ['poster' => UploadedFile::fake()->image('hero-poster.jpg', 640, 360)])->assertOk()->json('item');
    $posterId = (int) Media::query()->whereKey($mp4['id'])->value('poster_media_id');

    expect($item['poster_url'])->not->toBeNull()->and($item['thumb_url'])->not->toBeNull()
        ->and(app(MediaUrls::class)->poster($mp4['id'], 800))->toBe($item['poster_url']);
    $this->postJson("{$this->base}/items/delete", ['ids' => [$posterId]])->assertOk()->assertJsonPath('deleted', 0);

    $this->postJson("{$this->base}/items/delete", ['ids' => [$mp4['id']]])->assertOk()->assertJsonPath('deleted', 1);
    expect(Media::query()->whereKey([$mp4['id'], $posterId])->count())->toBe(0);
});
