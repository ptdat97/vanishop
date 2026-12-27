<?php

use Illuminate\Cache\Events\RetrievingManyKeys;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;
use Modules\Catalog\Application\Media\ImageCache;
use Modules\Catalog\Application\Media\ImageSizes;
use Modules\Catalog\Application\Media\MediaLibrary;
use Modules\Catalog\Contracts\MediaUrls;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\Media;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Catalog\Testing\ImageSizeProviderContract;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Plugins\ManifestRepository;
use Modules\Extension\Application\Plugins\PluginAssets;
use Modules\Extension\Testing\DemoContentContract;
use Modules\Extension\Testing\FakeDemoStore;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Ordering\Contracts\OrderStatistics;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Storefront\Application\Builder\BuilderEngine;
use Modules\Storefront\Testing\StorefrontBlockContract;
use Modules\Storefront\Testing\StorefrontEnricherContract;
use Plugin\StorefrontExtras\Database\StorefrontExtrasDemoContent;
use Plugin\StorefrontExtras\Infrastructure\BestsellerBadgeEnricher;
use Plugin\StorefrontExtras\Infrastructure\BestsellerProductEnricher;
use Plugin\StorefrontExtras\Infrastructure\Blocks\BannerGridBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\BestsellersBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\CategoryGridBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\CategoryTilesBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\CollectionRailBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\FeaturedCollectionBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\FeaturesBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\HeroBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\MarkdownBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\ProductRailBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\ProductTabsBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\RichTextBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\SlideshowBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\StoryGridBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\VideoHeroBlock;
use Plugin\StorefrontExtras\Infrastructure\ExtrasImageSizes;
use Plugin\StorefrontExtras\StorefrontExtrasServiceProvider;

require_once __DIR__.'/../../../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/** Bản ghi Thư viện ảnh (không cần file) cho cấu hình khối. */
function extrasMedia(string $name, string $mime = 'image/jpeg', int $width = 2000): Media
{
    return Media::query()->create(['disk' => 'public', 'path' => "media/{$name}", 'folder' => '', 'original_name' => $name, 'mime_type' => $mime, 'size_bytes' => 1, 'width' => $width, 'height' => $width, 'checksum' => hash('sha256', $name)]);
}

ImageSizeProviderContract::define('vani.storefront-extras', fn () => app(ExtrasImageSizes::class));

StorefrontEnricherContract::define('vani.storefront-extras card', fn () => app(BestsellerBadgeEnricher::class), items: function (): array {
    app()->instance(OrderStatistics::class, Mockery::mock(OrderStatistics::class, fn (MockInterface $mock) => $mock->shouldReceive('topProducts')->andReturn([['product_id' => 7, 'quantity' => 3]])));

    return [['id' => 7], ['id' => 8]];
});
StorefrontEnricherContract::define('vani.storefront-extras product', fn () => app(BestsellerProductEnricher::class), items: function (): array {
    app()->instance(OrderStatistics::class, Mockery::mock(OrderStatistics::class, fn (MockInterface $mock) => $mock->shouldReceive('topProducts')->andReturn([['product_id' => 7, 'quantity' => 3]])));

    return [['id' => 7], ['id' => 8]];
});
StorefrontBlockContract::define('vani.storefront-extras bestsellers', fn () => app(BestsellersBlock::class), config: ['title' => 'Bán chạy', 'limit' => 4, 'days' => '30']);
StorefrontBlockContract::define('vani.storefront-extras video hero', fn () => app(VideoHeroBlock::class), config: fn (): array => ['video' => extrasMedia('hero.mp4', 'video/mp4')->id, 'title' => 'Hè', 'autoplay' => true]);
StorefrontBlockContract::define('vani.storefront-extras slideshow', fn () => app(SlideshowBlock::class), config: fn (): array => ['slides' => [['media' => extrasMedia('1.jpg')->id, 'title' => 'Mới']]]);
StorefrontBlockContract::define('vani.storefront-extras banner grid', fn () => app(BannerGridBlock::class), config: fn (): array => ['layout' => '3', 'cells' => [['media' => extrasMedia('a.jpg')->id], ['media' => extrasMedia('b.jpg')->id]]]);
StorefrontBlockContract::define('vani.storefront-extras product tabs', fn () => app(ProductTabsBlock::class), config: ['tabs' => [['label' => 'Mới', 'source' => 'newest']]]);
StorefrontBlockContract::define('vani.storefront-extras features', fn () => app(FeaturesBlock::class), config: ['items' => [['icon' => 'truck', 'title' => 'Giao nhanh']]]);
StorefrontBlockContract::define('vani.storefront-extras category grid', fn () => app(CategoryGridBlock::class), config: ['title' => 'Danh mục']);
StorefrontBlockContract::define('vani.storefront-extras featured collection', fn () => app(FeaturedCollectionBlock::class), config: ['collection' => '0']);
StorefrontBlockContract::define('vani.storefront-extras hero', fn () => app(HeroBlock::class), config: ['title' => 'Hè 2026', 'link_url' => '/thuong-hieu', 'link_label' => 'Xem']);
StorefrontBlockContract::define('vani.storefront-extras rich text', fn () => app(RichTextBlock::class), config: ['body' => "Dòng 1\nDòng 2"]);
StorefrontBlockContract::define('vani.storefront-extras markdown', fn () => app(MarkdownBlock::class), config: ['body' => '**Chào**']);
StorefrontBlockContract::define('vani.storefront-extras product rail', fn () => app(ProductRailBlock::class), config: ['title' => 'Bán chạy', 'source' => 'bestsellers', 'tone' => 'warm', 'links' => [['label' => 'Đầm', 'link' => '/danh-muc/dam']]]);
StorefrontBlockContract::define('vani.storefront-extras category tiles', fn () => app(CategoryTilesBlock::class), config: function (): array {
    $parent = T::seed(function (): Category {
        $parent = Category::factory()->create(['slug' => 'nu']);
        Category::factory()->create(['slug' => 'dam-nu', 'parent_id' => $parent->id]);

        return $parent;
    });

    return ['title' => 'Danh mục', 'tiles' => [['category' => (string) $parent->id, 'media' => extrasMedia('nu.jpg')->id]]];
});
StorefrontBlockContract::define('vani.storefront-extras collection rail', fn () => app(CollectionRailBlock::class), config: function (): array {
    $collection = ProductCollection::query()->create(['slug' => 'he', 'status' => 'active', 'image_media_id' => extrasMedia('he.jpg')->id]);
    $collection->syncTranslations(['vi' => ['name' => 'Hè']]);

    return ['collections' => [['collection' => (string) $collection->id]]];
});
StorefrontBlockContract::define('vani.storefront-extras story grid', fn () => app(StoryGridBlock::class), config: fn (): array => ['title' => 'Chất liệu', 'tone' => 'dark', 'stories' => [['media' => extrasMedia('lua.jpg')->id, 'title' => 'Lụa', 'link' => '/lua']]]);

beforeEach(function () {
    ['s' => $this->s, 'm' => $this->m, 'brand' => $this->brand] = C::store();
    $this->assets = storage_path('framework/testing/extras-assets-'.uniqid());
    app()->instance(PluginAssets::class, new PluginAssets($this->assets, 'https://shop.test/plugins'));
    // Plugin hệ thống đã bật sẵn (TestCase) — xuất bản asset vào thư mục tạm của test.
    app(PluginAssets::class)->publish(app(ManifestRepository::class)->find(StorefrontExtrasServiceProvider::ID));
    app()->register(StorefrontExtrasServiceProvider::class);
    Cache::flush();
});

afterEach(fn () => File::deleteDirectory($this->assets));

it('trình chiếu chỉ bật điều hướng khi có nhiều ảnh và dùng thời gian chuyển đã cấu hình', function (int $count, int $interval) {
    $first = extrasMedia('first.jpg');
    $config = ['interval' => $interval, 'slides' => [['media' => $first->id]]];
    if ($count > 1) {
        $config['slides'][] = ['media' => extrasMedia('second.jpg')->id];
    }

    $block = app(SlideshowBlock::class);
    $html = view($block->view(), $block->resolve($config, 'vi'))->render();

    if ($count === 1) {
        expect($html)->toContain(e($first->url(ExtrasImageSizes::HERO[2]).'?resized=1'))->not->toContain('data-carousel-next', 'vani-carousel');

        return;
    }

    expect($html)->toContain('class="vani-carousel-track"', 'data-carousel-prev', 'data-carousel-next', 'data-interval="'.$interval.'"');
})->with([[1, 6], [2, 0], [2, 5]]);

it('Bán chạy: theo số lượng đã bán, bỏ sản phẩm không còn bán, thiếu thì bù sản phẩm mới nhất', function () {
    $hidden = T::product($this->brand->id, ['status' => 'draft']);
    $other = T::product($this->brand->id, ['name' => 'Áo mới']);
    app()->instance(OrderStatistics::class, Mockery::mock(OrderStatistics::class, fn (MockInterface $mock) => $mock->shouldReceive('topProducts')->andReturn([
        ['product_id' => $hidden->id, 'quantity' => 9], ['product_id' => $this->s->product_id, 'quantity' => 5],
    ])));

    $products = app(BestsellersBlock::class)->resolve(['limit' => 2, 'days' => '30'], 'vi')['products'];
    expect(array_column($products, 'id'))->toBe([$this->s->product_id, $other->id]);
});

it('Bán chạy: khai báo trước thẻ rồi dựng khối chỉ đọc cache một lần cho mỗi khoảng ngày', function () {
    $reads = [];
    Event::listen(function (RetrievingManyKeys $event) use (&$reads): void {
        $reads = [...$reads, ...array_filter($event->keys, fn (string $key): bool => str_starts_with($key, 'vani-extras:bestsellers:'))];
    });

    $block = app(BestsellersBlock::class);
    foreach (['30', '7'] as $days) {
        $block->productIds(['limit' => 2, 'days' => $days], 'vi');
        $block->resolve(['limit' => 2, 'days' => $days], 'vi');
    }

    expect($reads)->toBe(['vani-extras:bestsellers:30', 'vani-extras:bestsellers:7']);
});

it('Video hero chưa chọn video thì không dựng; Markdown bỏ HTML thô và link javascript:', function () {
    expect(fn () => app(VideoHeroBlock::class)->resolve(['title' => 'Hè'], 'vi'))->toThrow(InvalidArgumentException::class);

    $html = app(MarkdownBlock::class)->resolve(['body' => "<script>alert(1)</script>\n\n[bấm](javascript:alert(1)) **đậm**"], 'vi')['html'];
    expect($html)->not->toContain('<script')->not->toContain('javascript:')->toContain('<strong>đậm</strong>');
});

it('Video hero: video chọn từ Thư viện ảnh (id), di động riêng; ảnh đặt nhầm vào ô video không được dùng làm video', function () {
    $desktop = extrasMedia('hero.mp4', 'video/mp4');
    $mobile = extrasMedia('doc.webm', 'video/webm');
    $photo = extrasMedia('anh.jpg');

    $data = app(VideoHeroBlock::class)->resolve(['video' => $desktop->id, 'video_mobile' => $mobile->id], 'vi');
    expect($data['video'])->toBe(['src' => app(MediaUrls::class)->url($desktop->id), 'type' => 'video/mp4'])
        ->and($data['videoMobile'])->toBe(['src' => app(MediaUrls::class)->url($mobile->id), 'type' => 'video/webm'])
        ->and(fn () => app(VideoHeroBlock::class)->resolve(['video' => $photo->id], 'vi'))->toThrow(InvalidArgumentException::class)
        ->and(collect(app(VideoHeroBlock::class)->fields())->whereIn('key', ['video', 'video_mobile'])->pluck('type')->all())->toBe(['video', 'video']);

    $html = view(app(VideoHeroBlock::class)->view(), $data)->render();
    expect($html)->toContain('src="'.app(MediaUrls::class)->url($mobile->id).'" media="(max-width: 767px)" type="video/webm"')->toContain('type="video/mp4"');

    // Chưa chọn poster → poster của video Thư viện (Core chụp khung hình khi tải lên, 1.7.0).
    expect($data['poster'])->toBe('');
    $desktop->forceFill(['poster_media_id' => $photo->id])->save();
    expect(app(VideoHeroBlock::class)->resolve(['video' => $desktop->id], 'vi')['poster'])->toBe($photo->url(ExtrasImageSizes::HERO[2]).'?resized=1');

    $mobilePoster = extrasMedia('poster-doc.jpg');
    $responsive = app(VideoHeroBlock::class)->resolve(['video' => $desktop->id, 'poster_mobile' => $mobilePoster->id], 'vi');
    expect($responsive['responsive_image']['desktop']['url'])->toBe($responsive['poster'])
        ->and($responsive['responsive_image']['mobile']['url'])->toBe($mobilePoster->url(ExtrasImageSizes::HERO[2]).'?resized=1')
        ->and(view(app(VideoHeroBlock::class)->view(), $responsive)->render())->toContain('data-extras-video-poster', $responsive['responsive_image']['mobile']['url']);

    try {
        app(BuilderEngine::class)->save([['type' => 'extras_video_hero', 'config' => ['video' => $photo->id, 'poster' => $desktop->id, 'video_mobile' => 99999999]]]);
        $this->fail('Phải từ chối tệp sai loại hoặc không tồn tại.');
    } catch (ValidationException $exception) {
        expect(array_keys($exception->errors()))->toEqualCanonicalizing(['blocks.0.config.video', 'blocks.0.config.poster', 'blocks.0.config.video_mobile']);
    }

    // Video đang dùng ở khối trang chủ được khai báo như ảnh — Thư viện ảnh không cho xoá.
    app(BuilderEngine::class)->save([['type' => 'extras_video_hero', 'config' => ['video' => $desktop->id, 'video_mobile' => $mobile->id]]]);
    expect(DB::table('mediables')->where(['mediable_type' => 'storefront.builder', 'role' => 'home'])->pluck('media_id')->sort()->values()->all())->toBe([$desktop->id, $mobile->id]);
});

it('Sản phẩm theo tab: tab thiếu tên/nguồn hoặc không có sản phẩm bị bỏ; chọn tay giữ thứ tự id', function () {
    $tabs = app(ProductTabsBlock::class)->resolve(['tabs' => [
        ['label' => 'Chọn', 'source' => 'ids', 'value' => "{$this->m->product_id}, {$this->s->product_id}"],
        ['label' => 'Trống', 'source' => 'category', 'value' => 'khong-co'],
        ['label' => '', 'source' => 'newest'],
    ]], 'vi')['tabs'];

    expect(array_column($tabs, 'label'))->toBe(['Chọn']);
});

it('trang chủ render khối StorefrontExtras và script của plugin', function () {
    T::seed(fn () => app(BuilderEngine::class)->save([
        ['type' => 'extras_features', 'config' => ['items' => [['icon' => 'truck', 'title' => 'Giao nhanh 2h']]]],
    ]));
    $this->get('/')->assertOk()->assertSee('Giao nhanh 2h')
        ->assertSee('<path d="M3 7h11v8H3z', false) // đường SVG biểu tượng do khối dựng sẵn
        ->assertSee('https://shop.test/plugins/vani.storefront-extras/extras.', false);

    $this->get('/san-pham/'.$this->s->product->slug)->assertOk()->assertDontSee('data-vani-recently-viewed', false);
});

it('lưới banner: ô lớn (bố cục 1 ô, ô đầu của bố cục 3 ô) rộng cả khung, ô khác nửa khung — partial ảnh của theme tính sizes', function () {
    [$a, $b] = [extrasMedia('a.jpg')->id, extrasMedia('b.jpg')->id];
    $cells = app(BannerGridBlock::class)->resolve(['layout' => '3', 'cells' => [['media' => $a], ['media' => $b, 'link' => 'javascript:alert(1)']]], 'vi')['cells'];

    expect(array_map(fn (array $cell) => [$cell['wide'], $cell['image_layout'], $cell['href']], $cells))->toBe([
        [true, [1152, 1, 1], '#'],
        [false, [1152, 2, 1], '#'],
    ])->and(app(BannerGridBlock::class)->resolve(['layout' => '1', 'cells' => [['media' => $a]]], 'vi')['cells'][0]['wide'])->toBeTrue();
});

it('lặp slide kiểm tra ảnh từng mục, bỏ khoá lạ và theo dõi ảnh đã lưu', function () {
    Storage::fake('public');
    $image = T::seed(fn () => app(MediaLibrary::class)->store(UploadedFile::fake()->image('slide.jpg', 800, 600)));
    $this->actingAs(T::staff(['admin.access', 'storefront.manage']), 'staff');
    $url = route('admin.storefront.builder.edit');
    $block = fn (array $slides): array => ['blocks' => [['type' => 'extras_slideshow', 'config' => ['slides' => $slides]]]];

    $this->put($url, $block([['media' => $image->id], ['media' => 999999]]))->assertSessionHasErrors('blocks.0.config.slides.1.media');
    $this->put($url, $block(array_fill(0, 6, [])))->assertSessionHasErrors('blocks.0.config.slides');

    $this->put($url, $block([['media' => $image->id, 'title' => 'Mùa hè', 'unknown' => 'bỏ']]))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('mediables', ['media_id' => $image->id, 'mediable_type' => 'storefront.builder', 'role' => 'home']);
    $this->get($url)->assertInertia(fn (mixed $page) => $page->where('blocks.0.config.slides.0', ['media' => $image->id, 'title' => 'Mùa hè']));
    $this->get('/')->assertSee('Mùa hè');
});

it('tải ảnh slideshow và banner theo batch; ô không có ảnh Thư viện bị bỏ', function () {
    $slideIds = [extrasMedia('slide-1.jpg')->id, extrasMedia('slide-2.jpg')->id, extrasMedia('slide-3.jpg')->id];
    $bannerIds = [extrasMedia('banner-1.jpg')->id, extrasMedia('banner-2.jpg')->id];
    $mediaQueries = 0;
    DB::listen(function (QueryExecuted $query) use (&$mediaQueries): void {
        if (preg_match('/\bfrom\s+[`"]?media[`"]?\s+where\b/i', $query->sql) === 1) {
            $mediaQueries++;
        }
    });

    $slides = app(SlideshowBlock::class)->resolve([
        'slides' => array_map(fn (int $id): array => ['media' => $id], $slideIds),
    ], 'vi')['slides'];
    $cells = app(BannerGridBlock::class)->resolve([
        'layout' => '3',
        'cells' => [...array_map(fn (int $id): array => ['media' => $id], $bannerIds), ['image' => '/legacy.jpg']],
    ], 'vi')['cells'];

    expect($mediaQueries)->toBe(2)
        ->and($slides)->toHaveCount(3)
        ->and($cells)->toHaveCount(2);
});

it('lưu ảnh mobile theo từng slide và trả cùng nguồn cho HTML và Storefront API', function () {
    $desktop = extrasMedia('slide-desktop.jpg', width: 1536);
    $mobile = extrasMedia('slide-mobile.jpg', width: 768);
    $other = extrasMedia('slide-other.jpg', width: 768);
    $this->actingAs(T::staff(['admin.access', 'storefront.manage']), 'staff');
    $url = route('admin.storefront.builder.edit');
    $block = fn (array $slides): array => ['blocks' => [['type' => 'extras_slideshow', 'config' => ['slides' => $slides]]]];

    $this->put($url, $block([['media_mobile' => $mobile->id]]))->assertSessionHasErrors('blocks.0.config.slides.0.media');
    $this->put($url, $block([['media' => $desktop->id, 'media_mobile' => 999999]]))->assertSessionHasErrors('blocks.0.config.slides.0.media_mobile');
    $this->put($url, $block([
        ['media' => $desktop->id, 'media_mobile' => $mobile->id, 'title' => 'Ảnh theo thiết bị'],
        ['media' => $other->id],
    ]))->assertSessionHasNoErrors();

    $this->assertDatabaseHas('mediables', ['media_id' => $mobile->id, 'mediable_type' => 'storefront.builder', 'role' => 'home']);
    $slides = $this->getJson('/api/storefront/v1/pages/home')->assertOk()->json('data.0.data.slides');
    expect($slides[0]['responsive_image']['mobile']['url'])->toContain($mobile->checksum)
        ->and($slides[0]['responsive_image']['desktop']['url'])->toBe($slides[0]['image'])
        ->and($slides[1]['responsive_image'])->not->toHaveKey('mobile');
    $this->get('/')->assertSee('media="(max-width: 767px)"', false)->assertSee($slides[0]['responsive_image']['mobile']['url']);

    $this->put($url, $block([['media' => $desktop->id]]))->assertSessionHasNoErrors();
    $this->assertDatabaseMissing('mediables', ['media_id' => $mobile->id, 'mediable_type' => 'storefront.builder', 'role' => 'home']);
});

it('khối dùng bản thu nhỏ lớn nhất khi thiếu cỡ yêu cầu và bỏ ảnh không thể thu nhỏ', function () {
    $photo = extrasMedia('photo.jpg', width: 1000);
    $tiny = extrasMedia('tiny.jpg', width: 100);
    $rows = [['media' => $photo->id], ['media' => $tiny->id]];

    $slides = app(SlideshowBlock::class)->resolve(['slides' => $rows], 'vi')['slides'];
    $cells = app(BannerGridBlock::class)->resolve(['layout' => '2', 'cells' => $rows], 'vi')['cells'];
    expect($slides)->toHaveCount(1)->and($cells)->toHaveCount(1);
    expect($slides[0]['image'])->toEndWith('-w768.jpg?resized=1')
        ->and($slides[0]['srcset'])->toEndWith(' 768w')->not->toContain($photo->url(), $tiny->url());
    expect($cells[0]['image'])->toEndWith('-w640.jpg?resized=1')
        ->and($cells[0]['srcset'])->toEndWith(' 640w')->not->toContain($photo->url(), $tiny->url());

    $html = app(MarkdownBlock::class)->resolve(['body' => '<p>Nội dung <img src="'.$photo->url().'" data-media-id="'.$photo->id.'" alt="Ảnh mẫu"><img src="https://example.test/original.jpg"></p>'], 'vi')['html'];
    expect($html)->toContain('-w960.jpg?resized=1"', 'width="960"', 'height="960"', 'alt="Ảnh mẫu"')
        ->not->toContain($photo->url(), 'https://example.test/original.jpg');
});

it('thẻ sản phẩm trong khối dùng preset riêng cho ảnh chính và ảnh hover', function () {
    $cover = extrasMedia('card-cover.jpg', width: 500);
    $hover = extrasMedia('card-hover.jpg', width: 1000);
    $this->s->product->commonImages()->createMany([
        ['media_id' => $cover->id, 'role' => 'gallery', 'position' => 0],
        ['media_id' => $hover->id, 'role' => 'gallery', 'position' => 1],
    ]);

    $product = app(ProductTabsBlock::class)->resolve(['tabs' => [
        ['label' => 'Chọn', 'source' => 'ids', 'value' => (string) $this->s->product_id],
    ]], 'vi')['tabs'][0]['products'][0];

    expect($product['image_url'])->toEndWith('-w480.jpg?resized=1')
        ->and($product['image_srcset'])->not->toContain($cover->url())
        ->and($product['hover_image']['url'])->toEndWith('-w768.jpg?resized=1')
        ->and($product['hover_image']['srcset'])->not->toContain($hover->url());
});

it('preset của plugin hiện trong Thư viện và cấu hình ghi đè dùng chung cho Blade, API và file ảnh', function () {
    Storage::fake('public');
    config(['vanishop.media.cache.path' => $this->assets.'/image-cache']);
    app()->forgetInstance(ImageCache::class);
    $photo = app(MediaLibrary::class)->store(UploadedFile::fake()->image('preset.png', 1800, 900));
    $sizes = app(ImageSizes::class);
    $hero = ExtrasImageSizes::HERO[2];
    expect(collect($sizes->catalog())->firstWhere('name', $hero))->toMatchArray([
        'plugin' => StorefrontExtrasServiceProvider::ID, 'overridden' => false,
    ]);
    T::seed(function () use ($sizes, $hero, $photo): void {
        $sizes->save([
            'widths' => [333], 'product_widths' => [222], 'product_ratio' => '1:1', 'quality' => 80,
            'overrides' => [$hero => ['width' => 1200, 'height' => 500, 'crop' => false]],
        ]);
        app(BuilderEngine::class)->save([['type' => 'extras_slideshow', 'config' => ['slides' => [['media' => $photo->id]]]]]);
    });

    $url = $photo->url($hero).'?resized=1';
    $response = $this->getJson('/api/storefront/v1/pages/home')->assertOk()
        ->assertJsonPath('data.0.data.slides.0.image', $url);
    expect($response->json('data.0.data.slides.0.srcset'))->toContain($url.' 1000w')->not->toContain(' 333w', ' 222w');
    $this->get('/')->assertOk()->assertSee('src="'.$url.'"', false);
    $image = $this->get($url)->assertOk();
    expect(getimagesize($image->baseResponse->getFile()->getPathname()))->toMatchArray([1000, 500]);
});

it('lưới danh mục trang chủ giữ thứ tự đã chọn trên Blade và API, bỏ danh mục ẩn hoặc bị xoá', function () {
    Storage::fake('public');
    [$coats, $dresses, $hidden, $deleted, $imageUrl] = T::seed(function (): array {
        $coats = Category::factory()->create(['slug' => 'ao-khoac', 'position' => 1]);
        $coats->syncTranslations(['vi' => ['name' => 'Áo khoác'], 'en' => ['name' => 'Coats', 'slug' => 'coats']]);
        $library = app(MediaLibrary::class);
        $image = $library->store(UploadedFile::fake()->image('coats.jpg', 800, 600));
        $library->attachSingle($coats, 'image', $image);
        $dresses = Category::factory()->create(['slug' => 'dam', 'position' => 2]);
        $dresses->syncTranslations(['vi' => ['name' => 'Đầm'], 'en' => ['name' => 'Dresses', 'slug' => 'dresses']]);
        $hidden = Category::factory()->create(['slug' => 'mua-cu']);
        $deleted = Category::factory()->create(['slug' => 'da-xoa']);

        app(BuilderEngine::class)->save([['type' => 'extras_category_grid', 'config' => [
            'category_1' => (string) $dresses->id,
            'category_2' => (string) $hidden->id,
            'category_3' => (string) $coats->id,
            'category_4' => (string) $deleted->id,
        ]]]);

        return [$coats, $dresses, $hidden, $deleted, $image->url(ExtrasImageSizes::CATEGORY[1]).'?resized=1'];
    });
    T::seed(function () use ($hidden, $deleted): void {
        $hidden->update(['status' => 'hidden']);
        $deleted->delete();
    });

    $this->getJson('/api/storefront/v1/pages/home', ['X-Vani-Locale' => 'en'])->assertOk()
        ->assertJsonPath('data.0.type', 'extras_category_grid')
        ->assertJsonCount(2, 'data.0.data.categories')
        ->assertJsonPath('data.0.data.categories.0', ['id' => $dresses->id, 'slug' => 'dresses', 'name' => 'Dresses', 'image_url' => null])
        ->assertJsonPath('data.0.data.categories.1', ['id' => $coats->id, 'slug' => 'coats', 'name' => 'Coats', 'image_url' => $imageUrl]);
    $html = $this->get('/en')->assertOk()->assertSeeInOrder(['Dresses', 'Coats'])->getContent();
    $grid = str($html)->after('data-block="extras_category_grid"')->before('</section>')->toString();
    expect($grid)->toContain(LocalizedUrls::route('storefront.category', 'dresses', 'en'), LocalizedUrls::route('storefront.category', 'coats', 'en'), 'src="'.e($imageUrl).'"', 'viewBox="0 0 48 48"')
        ->and(substr_count($grid, 'data-category-card'))->toBe(2);
});

it('bộ sưu tập nổi bật dùng đúng locale, ảnh và thẻ sản phẩm; ẩn khối khi bộ sưu tập bị ẩn', function () {
    Storage::fake('public');
    [$collection, $cover] = T::seed(function (): array {
        $collection = ProductCollection::query()->create(['slug' => 'mua-he', 'status' => 'active']);
        $collection->syncTranslations(['vi' => ['name' => 'Mùa hè'], 'en' => ['name' => 'Summer edit', 'slug' => 'summer-edit']]);
        $collection->products()->attach($this->s->product_id);
        $cover = app(MediaLibrary::class)->store(UploadedFile::fake()->image('cover.jpg', 1200, 1500));
        app(BuilderEngine::class)->save([['type' => 'extras_featured_collection', 'config' => [
            'collection' => (string) $collection->id, 'image' => $cover->id, 'image_alt' => 'Ảnh bìa mùa hè',
            'description' => '<strong onclick="ignored">Phối đồ mùa hè</strong>',
        ]]]);

        return [$collection, $cover];
    });

    $this->get('/')->assertOk()->assertSee('data-block="extras_featured_collection"', false)
        ->assertSee('Mùa hè')->assertSee('alt="Ảnh bìa mùa hè"', false)->assertSee('width="960"', false)->assertSee('height="1200"', false)
        ->assertSee($cover->url(ExtrasImageSizes::COLLECTION[1]).'?resized=1 960w', false)->assertDontSee($cover->url(), false)
        ->assertSee('<strong>Phối đồ mùa hè</strong>', false)->assertDontSee('onclick="ignored"', false)
        ->assertSee('data-vani-product="'.$this->s->product->slug.'"', false);
    $this->get('/en')->assertOk()->assertSee('Summer edit')->assertSee('/en/collections/summer-edit');
    $this->getJson('/api/storefront/v1/pages/home', ['X-Vani-Locale' => 'en'])->assertOk()
        ->assertJsonPath('data.0.data.title', 'Summer edit')
        ->assertJsonPath('data.0.data.description', 'Phối đồ mùa hè')
        ->assertJsonPath('data.0.data.description_html', '<strong>Phối đồ mùa hè</strong>')
        ->assertJsonCount(1, 'data.0.data.products')
        ->assertJsonPath('data.0.data.products.0.id', $this->s->product_id);

    T::seed(fn () => $collection->update(['status' => 'hidden']));
    $this->get('/')->assertOk()->assertDontSee('data-block="extras_featured_collection"', false);
});

it('Văn bản định dạng: dựng an toàn, từ chối tài liệu vượt giới hạn ký tự', function () {
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'storefront.manage'])->create(), 'staff');
    $this->url = '/admin/storefront/builder/home';

    $body = json_encode([
        'type' => 'doc',
        'content' => [[
            'type' => 'paragraph',
            'content' => [
                ['type' => 'text', 'text' => 'Nội dung đậm', 'marks' => [['type' => 'bold']]],
                ['type' => 'text', 'text' => '<script>alert(1)</script>', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'javascript:alert(1)']]]],
            ],
        ]],
    ], JSON_THROW_ON_ERROR);

    $this->put($this->url, ['blocks' => [['type' => 'rich_text', 'config' => ['body' => $body]]]])->assertSessionHasNoErrors();
    $html = $this->get('/')->getContent();

    expect($html)->toContain('<strong>Nội dung đậm</strong>')
        ->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->not->toContain('<script>alert(1)</script>')
        ->not->toContain('href="javascript:alert(1)"');

    $tooLong = json_encode([
        'type' => 'doc',
        'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => str_repeat('a', RichTextBlock::MAX_TEXT_LENGTH + 1)]]]],
    ], JSON_THROW_ON_ERROR);

    $this->put($this->url, ['blocks' => [['type' => 'rich_text', 'config' => ['body' => $tooLong]]]])
        ->assertSessionHasErrors(['blocks.0.config.body' => 'Nội dung không được vượt quá 5000 ký tự.']);
});

DemoContentContract::define('vani.storefront-extras', fn () => app(StorefrontExtrasDemoContent::class), fn () => new FakeDemoStore(images: ['VS-1' => [1]]));

it('Dải sản phẩm: nguồn bán chạy xếp theo số đã bán, bỏ nút thiếu nhãn hoặc link không an toàn, tông lạ về không nền', function () {
    app()->instance(OrderStatistics::class, Mockery::mock(OrderStatistics::class, fn (MockInterface $mock) => $mock->shouldReceive('topProducts')->andReturn([['product_id' => $this->s->product_id, 'quantity' => 5]])));

    $data = app(ProductRailBlock::class)->resolve(['source' => 'bestsellers', 'limit' => 1, 'tone' => 'neon', 'links' => [
        ['label' => 'Xấu', 'link' => 'javascript:alert(1)'], ['label' => 'Đầm', 'link' => '/danh-muc/dam'],
    ]], 'vi');

    expect(array_column($data['products'], 'id'))->toBe([$this->s->product_id])
        ->and($data['links'])->toBe([['label' => 'Đầm', 'url' => '/danh-muc/dam']])
        ->and($data['tone'])->toBe('plain');
});

it('Ô danh mục lớn: danh mục con lấy từ cây, bỏ danh mục ẩn; không chọn ảnh thì dùng ảnh danh mục', function () {
    Storage::fake('public');
    [$parent, $hidden, $cover] = T::seed(function (): array {
        $parent = Category::factory()->create(['slug' => 'nu']);
        $cover = app(MediaLibrary::class)->store(UploadedFile::fake()->image('nu.jpg', 1400, 900));
        app(MediaLibrary::class)->attachSingle($parent, 'image', $cover);
        Category::factory()->create(['slug' => 'dam-nu', 'parent_id' => $parent->id]);
        Category::factory()->create(['slug' => 'con-an', 'parent_id' => $parent->id, 'status' => 'hidden']);

        return [$parent, Category::factory()->create(['slug' => 'an', 'status' => 'hidden']), $cover];
    });
    $chosen = extrasMedia('chon.jpg');
    $block = app(CategoryTilesBlock::class);

    $tiles = $block->resolve(['tiles' => [['category' => (string) $hidden->id], ['category' => (string) $parent->id]]], 'vi')['tiles'];
    expect(array_column($tiles, 'slug'))->toBe(['nu'])
        ->and(array_column($tiles[0]['children'], 'slug'))->toBe(['dam-nu'])
        ->and($tiles[0]['image']['url'])->toContain($cover->checksum)
        ->and($block->resolve(['tiles' => [['category' => (string) $parent->id, 'media' => $chosen->id]]], 'vi')['tiles'][0]['image']['url'])->toContain($chosen->checksum);
});

it('Dải bộ sưu tập giữ thứ tự đã chọn, bỏ trùng và bộ sưu tập ẩn, thiếu ảnh bìa vẫn hiện', function () {
    $make = fn (string $slug, string $status, ?int $image): ProductCollection => tap(
        ProductCollection::query()->create(['slug' => $slug, 'status' => $status, 'image_media_id' => $image]),
        fn (ProductCollection $collection) => $collection->syncTranslations(['vi' => ['name' => $slug]]),
    );
    [$first, $second, $hidden] = T::seed(fn (): array => [$make('mot', 'active', null), $make('hai', 'active', extrasMedia('hai.jpg')->id), $make('an', 'hidden', null)]);

    $rows = array_map(fn (ProductCollection $collection): array => ['collection' => (string) $collection->id], [$second, $hidden, $first, $second]);
    $collections = app(CollectionRailBlock::class)->resolve(['collections' => $rows], 'vi')['collections'];

    expect(array_column($collections, 'slug'))->toBe(['hai', 'mot'])
        ->and($collections[0]['image'])->not->toBeNull()
        ->and($collections[1]['image'])->toBeNull();
});

it('Lưới câu chuyện bỏ ô thiếu ảnh và link không an toàn; bố cục lạ về dạng lưới', function () {
    $data = app(StoryGridBlock::class)->resolve(['layout' => 'x', 'stories' => [
        ['title' => 'Thiếu ảnh'], ['media' => extrasMedia('lua.jpg')->id, 'title' => 'Lụa', 'link' => 'javascript:alert(1)'],
    ]], 'vi');

    expect($data['layout'])->toBe('mosaic')
        ->and(array_map(fn (array $story): array => [$story['title'], $story['link']], $data['stories']))->toBe([['Lụa', '']]);
});

it('Trình chiếu hết chiều ngang dùng cỡ ảnh lớn; Cam kết có link', function () {
    $block = app(SlideshowBlock::class);
    $config = ['slides' => [['media' => extrasMedia('rong.jpg', width: 3000)->id, 'title' => 'Hè', 'link' => '/he', 'label' => 'Mua']]];
    $cover = $block->resolve(['layout' => 'cover', ...$config], 'vi');

    expect($cover['slides'][0]['image'])->toContain('-w2400')
        ->and($block->resolve($config, 'vi')['slides'][0]['image'])->toContain('-w1536')
        ->and(view($block->view(), $cover)->render())->toContain('extras-bleed', 'href="/he"', 'sizes="(min-width: 768px) 100vw, 100vw"');

    $features = app(FeaturesBlock::class);
    expect(view($features->view(), $features->resolve(['items' => [['title' => 'Đổi trả', 'link' => '/doi-tra'], ['title' => 'Xấu', 'link' => 'javascript:x']]], 'vi'))->render())
        ->toContain('href="/doi-tra"')->not->toContain('javascript:');
});

it('nhãn Bán chạy chỉ gắn cho N sản phẩm bán nhiều nhất và tắt được', function () {
    app()->instance(OrderStatistics::class, Mockery::mock(OrderStatistics::class, fn (MockInterface $mock) => $mock->shouldReceive('topProducts')->andReturn([
        ['product_id' => $this->s->product_id, 'quantity' => 5], ['product_id' => 999999, 'quantity' => 1],
    ])));
    $other = T::product($this->brand->id, ['name' => 'Áo mới']);
    $enrich = fn (): array => app(BestsellerBadgeEnricher::class)->enrich([['id' => $this->s->product_id], ['id' => $other->id]], 'vi');

    expect($enrich())->toBe([$this->s->product_id => ['bestseller' => true]]);
    $this->get('/tim-kiem')->assertOk()->assertSee('data-extras-bestseller', false);

    // Trang sản phẩm và API chi tiết hiện cùng nhãn, dưới tên sản phẩm.
    $detail = fn (object $product) => $this->get('/san-pham/'.$product->slug)->assertOk();
    $api = fn (object $product) => $this->getJson('/api/storefront/v1/products/'.$product->slug)->assertOk()->json('data.extensions');
    $detail($this->s->product)->assertSeeInOrder(['data-slot="vani.storefront.pdp.badges"', 'data-extras-bestseller', 'data-product-price'], false);
    expect($api($this->s->product)[StorefrontExtrasServiceProvider::ID] ?? null)->toBe(['bestseller' => true])
        ->and($api($other)[StorefrontExtrasServiceProvider::ID] ?? null)->toBeNull();

    app(Settings::class)->set(StorefrontExtrasServiceProvider::ID, BestsellerBadgeEnricher::SETTING, 0);
    expect($enrich())->toBe([]);
});
