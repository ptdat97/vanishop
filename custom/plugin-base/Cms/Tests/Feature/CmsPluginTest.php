<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Application\Media\ImageCache;
use Modules\Catalog\Persistence\Models\Media;
use Modules\Catalog\Testing\ImageSizeProviderContract;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Testing\DemoContentContract;
use Modules\Extension\Testing\FakeDemoStore;
use Modules\Extension\Testing\StorefrontApiContract as Api;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Application\PageCache\BatchedPageCacheInvalidator;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\PageCacheInvalidator;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Storefront\Application\Builder\BuilderEngine;
use Modules\Storefront\Application\Menus\MenuRepository;
use Modules\Storefront\Application\PageBlocks;
use Modules\Storefront\Application\Seo\SitemapFilesCache;
use Modules\Storefront\Testing\LinkTypeContract;
use Modules\Storefront\Testing\SitemapProviderContract;
use Modules\Storefront\Testing\StorefrontBlockContract;
use Modules\Storefront\Testing\StorefrontEnricherContract;
use Plugin\Cms\CmsServiceProvider;
use Plugin\Cms\Database\CmsDemoContent;
use Plugin\Cms\Infrastructure\ArticleLinkType;
use Plugin\Cms\Infrastructure\CmsImageSizes;
use Plugin\Cms\Infrastructure\CmsSitemap;
use Plugin\Cms\Infrastructure\LatestPostsBlock;
use Plugin\Cms\Infrastructure\NavigationEnricher;
use Plugin\Cms\Infrastructure\PageLinkType;
use Plugin\Cms\Persistence\Category;
use Plugin\Cms\Persistence\Page;
use Plugin\Cms\Persistence\Post;
use Tests\Support\QueryLog;

function cmsPage(array $attributes = []): Page
{
    return Page::query()->create([
        'slug' => 'gioi-thieu', 'title' => 'Giới thiệu', 'body' => "## Về chúng tôi\n\nCửa hàng **thời trang**.", 'status' => 'published',
        'published_at' => now()->subHour(), ...$attributes,
    ]);
}

function cmsPost(array $attributes = []): Post
{
    return Post::query()->create([
        'slug' => 'bo-suu-tap-thu', 'title' => 'Bộ sưu tập thu', 'body' => 'Nội dung bài viết mùa thu.', 'status' => 'published',
        'published_at' => now()->subDay(), ...$attributes,
    ]);
}

LinkTypeContract::define('vani.cms page', fn () => app(PageLinkType::class),
    visible: fn () => (string) cmsPage()->id,
    hidden: fn () => (string) cmsPage(['slug' => 'nhap', 'status' => 'draft'])->id);
LinkTypeContract::define('vani.cms article', fn () => app(ArticleLinkType::class),
    visible: fn () => (string) cmsPost()->id,
    hidden: fn () => (string) cmsPost(['slug' => 'hen-gio', 'published_at' => now()->addDay()])->id);

beforeEach(function () {
    Cache::flush();
    $this->editor = StaffUser::factory()->withPermissions(['admin.access', 'cms.view', 'cms.manage'])->create();
    $this->admin = '/admin/plugins/vani-cms';
});

// R26: implementation của plugin chạy bộ contract test của Core.
StorefrontBlockContract::define('vani.cms latest posts', fn () => app(LatestPostsBlock::class), config: ['title' => 'Tin mới', 'limit' => 3]);
StorefrontEnricherContract::define('vani.cms navigation', fn () => app(NavigationEnricher::class), items: function (): array {
    cmsPage(['show_in_header' => true, 'show_in_footer' => true]);

    return [['id' => 'store']];
});
ImageSizeProviderContract::define('vani.cms', fn () => app(CmsImageSizes::class));

it('trang nội dung: Markdown → HTML, bỏ HTML thô và link javascript:, SEO; nháp/hẹn giờ → 404', function () {
    cmsPage(['body' => "## Về chúng tôi\n\n<script>alert(1)</script>\n\n[bấm](javascript:alert(1)) và [đúng](https://vanishop.dev)", 'meta_description' => 'Mô tả SEO']);
    cmsPage(['slug' => 'nhap', 'status' => 'draft', 'published_at' => null]);
    cmsPage(['slug' => 'sap-dang', 'published_at' => now()->addDay()]);

    $html = $this->get('/trang/gioi-thieu')->assertOk()
        ->assertSee('<h2>Về chúng tôi</h2>', false)
        ->assertSee('<meta name="description" content="Mô tả SEO">', false)
        ->assertSee('<link rel="canonical" href="'.url('/trang/gioi-thieu').'">', false)
        ->getContent();
    expect($html)->not->toContain('<script>alert(1)</script>')->not->toContain('javascript:alert')->toContain('href="https://vanishop.dev"');

    $this->get('/trang/nhap')->assertNotFound();
    $this->get('/trang/sap-dang')->assertNotFound();
    $this->get('/trang/khong-co')->assertNotFound();
});

it('địa chỉ gốc của plugin trong Admin mở danh sách trang', function () {
    $this->actingAs($this->editor, 'staff')->get($this->admin)->assertRedirect("{$this->admin}/pages");
    $this->get("{$this->admin}/pages")->assertOk();
});

it('xem trước bản nháp bằng link ký (noindex), link sai chữ ký → 404', function () {
    cmsPage(['slug' => 'nhap', 'status' => 'draft', 'published_at' => null, 'title' => 'Bản nháp']);

    $this->get(URL::temporarySignedRoute('storefront.p.vani-cms.page', now()->addMinutes(30), ['slug' => 'nhap']))->assertOk()
        ->assertSee('Bản xem trước')->assertSee('<meta name="robots" content="noindex">', false);
    $this->get('/trang/nhap?signature=sai&expires='.now()->addHour()->timestamp)->assertNotFound();
});

it('tin tức: danh sách mới nhất trước, phân trang, bài chi tiết; link header/footer; sitemap', function () {
    cmsPage(['show_in_footer' => true]);
    cmsPage(['slug' => 'chinh-sach-doi-tra', 'title' => 'Chính sách đổi trả', 'show_in_header' => true, 'show_in_footer' => true, 'sort_order' => 1]);
    cmsPost(['slug' => 'cu', 'title' => 'Bài cũ', 'published_at' => now()->subDays(3)]);
    cmsPost(['title' => 'Bài mới']);
    cmsPost(['slug' => 'tuong-lai', 'title' => 'Bài tương lai', 'published_at' => now()->addDay()]);

    $this->get('/tin-tuc')->assertOk()->assertSeeInOrder(['Bài mới', 'Bài cũ'])->assertDontSee('Bài tương lai');
    $this->get('/tin-tuc/bo-suu-tap-thu')->assertOk()->assertSee('Nội dung bài viết mùa thu.')->assertSee('og:type', false);
    $this->get('/tin-tuc/tuong-lai')->assertNotFound();

    $home = $this->get('/')->assertOk();
    // "Tin tức" không tự thêm vào đầu trang — cửa hàng thêm qua Admin → Giao diện → Menu.
    $home->assertSee('href="'.url('/trang/chinh-sach-doi-tra').'"', false)->assertDontSee('href="'.url('/tin-tuc').'"', false)
        ->assertSee('Thông tin')->assertSee('href="'.url('/trang/gioi-thieu').'"', false);

    $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
    expect($sitemap)->toContain(url('/trang/gioi-thieu'))->toContain(url('/tin-tuc/bo-suu-tap-thu'))->toContain(url('/tin-tuc').'</loc>')
        ->not->toContain('tuong-lai');
});

it('GET /store trả link đầu trang, chân trang cho headless; nháp, hẹn giờ không có; đổi trang thì cache API mới lại', function () {
    config(['vanishop.storefront.page_cache.mode' => 'app']);
    $runBatch = function (): void {
        $this->artisan('vani:page-cache:invalidate')->assertSuccessful();
        app()->forgetScopedInstances(); // request mới
    };
    $runBatch();
    $links = fn () => $this->getJson('/api/storefront/v1/store')->assertOk()->json('data.extensions')[CmsServiceProvider::ID] ?? null;
    expect($links())->toBeNull();
    $this->getJson('/api/storefront/v1/store')->assertHeader('X-Vani-Cache', 'HIT');

    $about = cmsPage(['show_in_footer' => true, 'sort_order' => 2]);
    cmsPage(['slug' => 'chinh-sach-doi-tra', 'title' => 'Chính sách đổi trả', 'show_in_header' => true, 'show_in_footer' => true, 'sort_order' => 1]);
    cmsPage(['slug' => 'nhap', 'status' => 'draft', 'show_in_header' => true, 'show_in_footer' => true]);
    cmsPage(['slug' => 'sap-dang', 'published_at' => now()->addDay(), 'show_in_header' => true]);
    $runBatch();
    $policy = ['label' => 'Chính sách đổi trả', 'url' => url('/trang/chinh-sach-doi-tra')];
    expect($links())->toBe(['header_links' => [$policy], 'footer_links' => [$policy, ['label' => 'Giới thiệu', 'url' => url('/trang/gioi-thieu')]]]);

    $about->update(['title' => 'Về cửa hàng']);
    $runBatch();
    expect($links()['footer_links'][1]['label'])->toBe('Về cửa hàng');
});

it('trang, bài viết mới tạo có ngay trong sitemap sau lô xoá cache', function (Closure $create, string $path) {
    $runBatch = fn () => $this->artisan('vani:page-cache:invalidate')->assertSuccessful();
    $category = Category::query()->create(['slug' => 'phong-cach', 'name' => 'Phong cách']);
    $runBatch();
    expect($this->get('/sitemap.xml')->assertOk()->getContent())->not->toContain(url($path));

    $create($category);
    $runBatch();
    expect($this->get('/sitemap.xml')->assertOk()->getContent())->toContain(url($path));
})->with([
    'trang' => [fn () => cmsPage(), '/trang/gioi-thieu'],
    'bài viết' => [fn (Category $category) => cmsPost(['category_id' => $category->id]), '/tin-tuc/bo-suu-tap-thu'],
]);

it('làm mới sitemap theo lô khi URL CMS thay đổi, nhưng giữ cache khi chỉ sửa nội dung', function () {
    $page = cmsPage();
    $category = Category::query()->create(['slug' => 'phong-cach', 'name' => 'Phong cách']);
    $post = cmsPost(['category_id' => $category->id]);
    Cache::put(BatchedPageCacheInvalidator::PROCESSED_AT_KEY, now()->getTimestamp(), 3600);
    $runBatch = fn () => $this->artisan('vani:page-cache:invalidate')->assertSuccessful();
    $runBatch();

    $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
    expect($sitemap)->toContain(url('/trang/gioi-thieu'))
        ->toContain(url('/tin-tuc/phong-cach'))
        ->toContain(url('/tin-tuc/bo-suu-tap-thu'));

    $page->update(['body' => 'Nội dung trang mới.']);
    $runBatch();
    expect(Cache::has(SitemapFilesCache::FILES_KEY))->toBeTrue();

    $page->update(['slug' => 've-chung-toi']);
    $runBatch();
    $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
    expect($sitemap)->toContain(url('/trang/ve-chung-toi'))
        ->not->toContain(url('/trang/gioi-thieu'));

    $post->update(['slug' => 'bo-suu-tap-mua-thu']);
    $runBatch();
    $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
    expect($sitemap)->toContain(url('/tin-tuc/bo-suu-tap-mua-thu'))
        ->not->toContain(url('/tin-tuc/bo-suu-tap-thu'));

    $category->update(['slug' => 'xu-huong']);
    $runBatch();
    $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
    expect($sitemap)->toContain(url('/tin-tuc/xu-huong'))
        ->not->toContain(url('/tin-tuc/phong-cach'));

    app(PageCacheInvalidator::class)->flush();
    expect(Cache::has(SitemapFilesCache::FILES_KEY))->toBeFalse();
});

it('Storefront API (headless): trang, danh sách và chi tiết bài viết', function () {
    cmsPage();
    cmsPost();
    cmsPost(['slug' => 'nhap', 'status' => 'draft', 'published_at' => null]);

    Api::assertRoutesDocumented(dirname(__DIR__, 2));
    Api::assertResponse($this->getJson('/api/storefront/v1/x/vani-cms/pages/gioi-thieu'), dirname(__DIR__, 2), '/pages/{slug}', 'GET')->assertOk()->assertJsonPath('data.title', 'Giới thiệu')
        ->assertJsonPath('data.html', "<h2>Về chúng tôi</h2>\n<p>Cửa hàng <strong>thời trang</strong>.</p>\n");
    Api::assertResponse($this->getJson('/api/storefront/v1/x/vani-cms/posts'), dirname(__DIR__, 2), '/posts', 'GET')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 1);
    Api::assertResponse($this->getJson('/api/storefront/v1/x/vani-cms/posts/nhap'), dirname(__DIR__, 2), '/posts/{slug}', 'GET')->assertNotFound();
    Api::assertResponse($this->getJson('/api/storefront/v1/x/vani-cms/posts/bo-suu-tap-thu'), dirname(__DIR__, 2), '/posts/{slug}', 'GET')->assertOk()->assertJsonPath('data.excerpt', 'Nội dung bài viết mùa thu.');
});

it('Admin: tạo trang (slug từ tiêu đề có dấu), slug trùng → lỗi, sửa, hẹn giờ theo giờ VN, xoá', function () {
    Carbon::setTestNow('2026-10-03T03:00:00Z');
    $this->actingAs($this->editor, 'staff');

    $this->get("{$this->admin}/pages?per_page=50")->assertOk()->assertInertia(fn (Assert $page) => $page->component('Cms::Content/Index')->where('kind', 'pages')->where('pagination.per_page', 50));
    $this->get("{$this->admin}/pages?per_page=101")->assertOk()->assertInertia(fn (Assert $page) => $page->where('pagination.per_page', 30));
    $this->post("{$this->admin}/pages", ['title' => 'Chính sách bảo mật', 'body' => 'Nội dung', 'status' => 'published', 'show_in_footer' => '1'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $page = Page::query()->sole();
    expect($page)->slug->toBe('chinh-sach-bao-mat')->show_in_footer->toBeTrue()->and($page->published_at->equalTo(now()))->toBeTrue();

    $this->post("{$this->admin}/pages", ['title' => 'Khác', 'slug' => 'chinh-sach-bao-mat', 'body' => 'x', 'status' => 'draft'])->assertSessionHasErrors('slug');

    $this->put("{$this->admin}/pages/{$page->id}", ['title' => 'Bảo mật', 'slug' => 'bao-mat', 'body' => 'Mới', 'status' => 'published', 'published_at' => '2026-10-05T08:00'])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($page->fresh())->slug->toBe('bao-mat')->and($page->fresh()->published_at->toIso8601String())->toBe('2026-10-05T01:00:00+00:00');

    $this->get("{$this->admin}/pages")->assertInertia(fn (Assert $p) => $p->where('items.0.status', 'scheduled'));
    $this->get("{$this->admin}/pages/{$page->id}")->assertInertia(fn (Assert $p) => $p->component('Cms::Content/Form')
        ->where('item.published_at', '2026-10-05T08:00')->where('item.preview_url', fn (string $url) => str_contains($url, 'signature=')));

    $this->delete("{$this->admin}/pages/{$page->id}")->assertRedirect("{$this->admin}/pages");
    expect(Page::query()->count())->toBe(0);
    Carbon::setTestNow();
});

it('ảnh bìa mobile của bài viết xuất hiện trên trang chi tiết, trong API và trong danh sách ảnh đang dùng', function () {
    Storage::fake('public');
    config(['vanishop.media.cache.path' => storage_path('framework/testing/image-cache-'.bin2hex(random_bytes(4)))]);
    app()->forgetInstance(ImageCache::class);
    $staff = StaffUser::factory()->withPermissions(['admin.access', 'cms.view', 'cms.manage', 'media.view', 'media.manage'])->create();
    $this->actingAs($staff, 'staff');
    [$cover, $mobile] = $this->postJson('/admin/media/upload', [
        'images' => [UploadedFile::fake()->image('bia-ngang.jpg', 1600, 900), UploadedFile::fake()->image('bia-doc.jpg', 800, 1000)],
    ])->assertOk()->json('items');

    $input = ['title' => 'Bìa theo thiết bị', 'body' => 'Nội dung', 'status' => 'published', 'cover_mobile_media_id' => $mobile['id']];
    $this->post("{$this->admin}/posts", $input)->assertSessionHasErrors('cover_media_id');
    $this->post("{$this->admin}/posts", [...$input, 'cover_media_id' => $cover['id']])->assertRedirect()->assertSessionHasNoErrors();

    $url = '/api/storefront/v1/x/vani-cms/posts/bia-theo-thiet-bi';
    $response = Api::assertResponse($this->getJson($url), dirname(__DIR__, 2), '/posts/{slug}', 'GET')->assertOk()
        ->assertJsonPath('data.responsive_image.mobile.width', 800)
        ->assertJsonPath('data.responsive_image.mobile.height', 1000);
    $this->get('/tin-tuc/bia-theo-thiet-bi')->assertOk()
        ->assertSee('media="(max-width: 767px)"', false)
        ->assertSee($response->json('data.responsive_image.mobile.url'));
    $this->postJson('/admin/media/items/delete', ['ids' => [$mobile['id']]])->assertOk()->assertJsonPath('in_use', 1);
});

it('Admin: bài viết dùng ảnh bìa + ảnh trong bài từ Thư viện ảnh; xem trước Markdown; quyền xem không sửa được; plugin tắt → 404', function () {
    Storage::fake('public');
    config(['vanishop.media.cache.path' => storage_path('framework/testing/image-cache-'.bin2hex(random_bytes(4)))]);
    app()->forgetInstance(ImageCache::class);
    $this->editor = StaffUser::factory()->withPermissions(['admin.access', 'cms.view', 'cms.manage', 'media.view', 'media.manage'])->create();
    $this->actingAs($this->editor, 'staff');
    [$cover, $inline] = $this->postJson('/admin/media/upload', ['images' => [UploadedFile::fake()->image('bia.jpg', 2000, 1125), UploadedFile::fake()->image('ao.jpg', 1200, 1500)]])->assertOk()->json('items');

    $body = "Gợi ý...\n\n![Áo đi biển](media:{$inline['id']})\n\n![đã xoá](media:999999)";
    $this->post("{$this->admin}/posts", ['title' => 'Mặc gì đi biển', 'body' => $body, 'status' => 'published', 'cover_media_id' => $cover['id']])->assertRedirect()->assertSessionHasNoErrors();
    $this->post("{$this->admin}/posts", ['title' => 'Ảnh lạ', 'body' => 'x', 'status' => 'draft', 'cover_media_id' => 999_999])->assertSessionHasErrors('cover_media_id');
    $post = Post::query()->sole();
    expect($post->cover_media_id)->toBe($cover['id']);

    $html = $this->get('/tin-tuc/mac-gi-di-bien')->assertOk()->getContent();
    $prefix = fn (array $item) => '/cache/media/'.substr(Media::query()->find($item['id'])->checksum, 0, 2).'/';
    expect($html)->toContain($prefix($cover).Media::query()->find($cover['id'])->checksum.'-w1600.jpg')
        ->toContain('width="2000" height="1125"')
        ->toContain('alt="Áo đi biển"')
        ->toContain('srcset="')
        ->toContain($prefix($inline).Media::query()->find($inline['id'])->checksum.'-w800.jpg')
        ->not->toContain('media:')
        ->not->toContain('đã xoá');

    // Ảnh đang dùng ở CMS không xoá được trong Thư viện ảnh; xoá bài → xoá được.
    $this->postJson('/admin/media/items/delete', ['ids' => [$cover['id'], $inline['id']]])->assertOk()->assertJsonPath('deleted', 0)->assertJsonPath('in_use', 2);

    // Lưu lại không gửi ảnh bìa → bỏ ảnh bìa chỉ khi bấm "Bỏ"; ảnh trong bài bỏ khỏi nội dung → hết "đang dùng".
    $this->put("{$this->admin}/posts/{$post->id}", ['title' => 'Mặc gì đi biển', 'body' => 'Không còn ảnh', 'status' => 'published', 'cover_media_id' => $cover['id']])->assertSessionHasNoErrors();
    $this->postJson('/admin/media/items/delete', ['ids' => [$inline['id']]])->assertOk()->assertJsonPath('deleted', 1);
    $this->put("{$this->admin}/posts/{$post->id}", ['title' => 'Mặc gì đi biển', 'body' => 'x', 'status' => 'published', 'remove_cover' => true])->assertSessionHasNoErrors();
    expect($post->refresh()->cover_media_id)->toBeNull();
    $this->postJson('/admin/media/items/delete', ['ids' => [$cover['id']]])->assertOk()->assertJsonPath('deleted', 1);

    $this->postJson("{$this->admin}/preview", ['body' => '**đậm** <b>thô</b>'])->assertOk()->assertJsonPath('html', "<p><strong>đậm</strong> thô</p>\n");

    $viewer = StaffUser::factory()->withPermissions(['admin.access', 'cms.view'])->create();
    $this->actingAs($viewer, 'staff')->get("{$this->admin}/posts")->assertOk();
    $this->actingAs($viewer, 'staff')->post("{$this->admin}/posts", ['title' => 'x', 'body' => 'x', 'status' => 'draft'])->assertForbidden();

    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(PluginManager::class)->disable(CmsServiceProvider::ID));
    $this->get('/tin-tuc/mac-gi-di-bien')->assertNotFound();
    $this->actingAs($this->editor, 'staff')->get("{$this->admin}/posts")->assertNotFound();
});

it('nội dung HTML từ RichTextField được lưu an toàn và hiển thị khi tắt editor', function () {
    $this->actingAs($this->editor, 'staff');
    $body = '<h2>Hướng dẫn</h2><ol><li><a href="/danh-muc/nu">Xem thêm</a></li></ol><script>ignored</script>';
    $this->post("{$this->admin}/pages", ['title' => 'Trang Rich Text', 'body' => $body, 'status' => 'published'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $page = Page::query()->sole();
    expect($page->body)->toBe('<h2>Hướng dẫn</h2><ol><li><a href="/danh-muc/nu">Xem thêm</a></li></ol>');

    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(PluginManager::class)->disable('vani.tiptap-editor'));
    $this->get("/trang/{$page->slug}")->assertOk()->assertSee('<h2>Hướng dẫn</h2>', false)->assertDontSee('<script>ignored</script>', false);
    $this->get("{$this->admin}/pages/{$page->id}")->assertInertia(fn (AssertableInertia $props) => $props
        ->where('richTextEditor', null)->where('item.body_html', $page->body));
});

it('xoá bài bỏ ghi nhận đang dùng ảnh: Thư viện ảnh xoá được ảnh đó', function () {
    Storage::fake('public');
    cmsPost();

    $this->editor = StaffUser::factory()->withPermissions(['admin.access', 'cms.view', 'cms.manage', 'media.view', 'media.manage'])->create();
    $this->actingAs($this->editor, 'staff');
    [$image] = $this->postJson('/admin/media/upload', ['images' => [UploadedFile::fake()->image('a.jpg', 600, 400)]])->assertOk()->json('items');
    $post = Post::query()->sole();
    $this->put("{$this->admin}/posts/{$post->id}", ['title' => $post->title, 'body' => "![](media:{$image['id']})", 'status' => 'published'])->assertSessionHasNoErrors();

    $this->delete("{$this->admin}/posts/{$post->id}")->assertRedirect();
    $this->postJson('/admin/media/items/delete', ['ids' => [$image['id']]])->assertOk()->assertJsonPath('deleted', 1);
});

it('khối "Bài viết mới" cho page builder trang chủ', function () {
    cmsPost();
    $blocks = app(PageBlocks::class);
    expect(array_keys($blocks->types()))->toContain('cms_latest_posts');

    app(BuilderEngine::class)->save([['type' => 'cms_latest_posts', 'config' => ['title' => 'Góc thời trang', 'limit' => 3]]]);
    $this->get('/')->assertOk()->assertSee('Góc thời trang')->assertSee('Bộ sưu tập thu');
});

it('tag cache CMS theo trang, bài viết, chuyên mục và các trang phụ thuộc', function () {
    config(['vanishop.storefront.page_cache.mode' => 'app']);
    $page = cmsPage();
    $category = Category::query()->create(['slug' => 'phong-cach', 'name' => 'Phong cách']);
    $post = cmsPost(['category_id' => $category->id]);
    app(BuilderEngine::class)->save([['type' => 'cms_latest_posts', 'config' => ['title' => 'Bài mới', 'limit' => 3]]]);
    Cache::put(BatchedPageCacheInvalidator::PROCESSED_AT_KEY, now()->getTimestamp(), 3600);
    $runBatch = fn () => $this->artisan('vani:page-cache:invalidate')->assertSuccessful();
    $paths = ['/', '/trang/gioi-thieu', '/tin-tuc', '/tin-tuc/phong-cach', '/tin-tuc/bo-suu-tap-thu'];
    $load = fn (string $path) => $this->get($path);

    $runBatch();
    foreach ($paths as $path) {
        $load($path)->assertOk()->assertHeader('X-Vani-Cache', 'MISS');
        $load($path)->assertOk()->assertHeader('X-Vani-Cache', 'HIT');
    }

    $page->update(['body' => 'Nội dung trang đã sửa.']);
    $runBatch();

    $load('/trang/gioi-thieu')->assertHeader('X-Vani-Cache', 'MISS')->assertSee('Nội dung trang đã sửa.');
    $load('/')->assertHeader('X-Vani-Cache', 'HIT');
    $load('/tin-tuc')->assertHeader('X-Vani-Cache', 'HIT');
    $load('/tin-tuc/bo-suu-tap-thu')->assertHeader('X-Vani-Cache', 'HIT');

    $this->actingAs($this->editor, 'staff')->put("{$this->admin}/pages/{$page->id}", [
        'title' => 'Giới thiệu cửa hàng', 'slug' => 'gioi-thieu', 'body' => 'Nội dung trang đã sửa.',
        'status' => 'published', 'show_in_header' => true, 'show_in_footer' => false, 'sort_order' => 1,
    ])->assertSessionHasNoErrors();
    $runBatch();

    $this->assertDatabaseHas('plg_cms_pages', ['id' => $page->id, 'show_in_header' => true]);
    app()->forgetScopedInstances(); // request mới
    $load('/')->assertHeader('X-Vani-Cache', 'MISS')->assertSee('>Giới thiệu cửa hàng<', false);
    $load('/tin-tuc')->assertHeader('X-Vani-Cache', 'MISS');
    $load('/trang/gioi-thieu')->assertHeader('X-Vani-Cache', 'MISS');

    $post->update(['body' => 'Nội dung bài viết đã sửa.']);
    $runBatch();

    $load('/')->assertHeader('X-Vani-Cache', 'MISS')->assertSee('Nội dung bài viết đã sửa.');
    $load('/tin-tuc')->assertHeader('X-Vani-Cache', 'MISS')->assertSee('Nội dung bài viết đã sửa.');
    $load('/tin-tuc/phong-cach')->assertHeader('X-Vani-Cache', 'MISS')->assertSee('Nội dung bài viết đã sửa.');
    $load('/tin-tuc/bo-suu-tap-thu')->assertHeader('X-Vani-Cache', 'MISS')->assertSee('Nội dung bài viết đã sửa.');
    $load('/trang/gioi-thieu')->assertHeader('X-Vani-Cache', 'HIT');

    $category->update(['name' => 'Phong cách mới']);
    $runBatch();

    $load('/tin-tuc')->assertHeader('X-Vani-Cache', 'MISS')->assertSee('Phong cách mới');
    $load('/tin-tuc/phong-cach')->assertHeader('X-Vani-Cache', 'MISS')->assertSee('Phong cách mới');
    $load('/tin-tuc/bo-suu-tap-thu')->assertHeader('X-Vani-Cache', 'MISS')->assertSee('Phong cách mới');
    $load('/trang/gioi-thieu')->assertHeader('X-Vani-Cache', 'HIT');

    $this->actingAs($this->editor, 'staff')->delete("{$this->admin}/categories/{$category->id}")->assertRedirect();
    $runBatch();

    $this->assertDatabaseMissing('plg_cms_categories', ['id' => $category->id]);
    expect($post->refresh()->category_id)->toBeNull();
    $load('/tin-tuc/phong-cach')->assertNotFound();
    $load('/tin-tuc/bo-suu-tap-thu')->assertHeader('X-Vani-Cache', 'MISS')->assertDontSee('Phong cách mới');
    $load('/')->assertHeader('X-Vani-Cache', 'MISS')->assertSee('Nội dung bài viết đã sửa.');
    $load('/tin-tuc')->assertHeader('X-Vani-Cache', 'MISS')->assertSee('Nội dung bài viết đã sửa.');
    $load('/trang/gioi-thieu')->assertHeader('X-Vani-Cache', 'HIT');

    $this->actingAs($this->editor, 'staff')->delete("{$this->admin}/posts/{$post->id}")->assertRedirect();
    $runBatch();

    $load('/')->assertHeader('X-Vani-Cache', 'MISS')->assertDontSee('Nội dung bài viết đã sửa.');
    $load('/tin-tuc')->assertHeader('X-Vani-Cache', 'MISS')->assertDontSee('Nội dung bài viết đã sửa.');
    $load('/trang/gioi-thieu')->assertHeader('X-Vani-Cache', 'HIT');
});

it('danh sách CMS rỗng vẫn ghi tag để bài viết đầu tiên làm mới trang chủ và blog', function () {
    config(['vanishop.storefront.page_cache.mode' => 'app']);
    app(BuilderEngine::class)->save([['type' => 'cms_latest_posts', 'config' => ['title' => 'Bài mới', 'limit' => 3]]]);
    Cache::put(BatchedPageCacheInvalidator::PROCESSED_AT_KEY, now()->getTimestamp(), 3600);
    $runBatch = fn () => $this->artisan('vani:page-cache:invalidate')->assertSuccessful();
    $runBatch();

    $this->get('/')->assertOk()->assertHeader('X-Vani-Cache', 'MISS')->assertDontSee('Bộ sưu tập thu');
    $this->get('/')->assertHeader('X-Vani-Cache', 'HIT');
    $this->get('/tin-tuc')->assertOk()->assertHeader('X-Vani-Cache', 'MISS');
    $this->get('/tin-tuc')->assertHeader('X-Vani-Cache', 'HIT');

    cmsPost();
    $runBatch();

    $this->get('/')->assertHeader('X-Vani-Cache', 'MISS')->assertSee('Bộ sưu tập thu');
    $this->get('/tin-tuc')->assertHeader('X-Vani-Cache', 'MISS')->assertSee('Bộ sưu tập thu');
});

it('tải ảnh bìa bài viết mới nhất theo batch trên trang chủ', function () {
    foreach (range(1, 3) as $index) {
        $media = Media::query()->create([
            'disk' => 'public',
            'path' => "cms/post-cover-{$index}.jpg",
            'original_name' => "post-cover-{$index}.jpg",
            'mime_type' => 'image/jpeg',
            'size_bytes' => 1,
            'checksum' => hash('sha256', "post-cover-{$index}"),
        ]);
        cmsPost([
            'slug' => "bai-viet-{$index}",
            'title' => "Bài viết {$index}",
            'cover_media_id' => $media->id,
        ]);
    }

    app(BuilderEngine::class)->save([['type' => 'cms_latest_posts', 'config' => ['title' => 'Bài mới', 'limit' => 3]]]);

    $mediaQueries = 0;
    $captureQueries = true;
    DB::listen(function (QueryExecuted $query) use (&$captureQueries, &$mediaQueries): void {
        if ($captureQueries && preg_match('/\bfrom\s+[`"]?media[`"]?\s+where\b/i', $query->sql) === 1) {
            $mediaQueries++;
        }
    });

    $response = $this->get('/');
    $captureQueries = false;

    $response->assertOk()->assertSee('Bài viết 1')->assertSee('Bài viết 2')->assertSee('Bài viết 3');
    expect($mediaQueries)->toBe(1);
});

it('trang và tin tức có bản tiếng Anh dưới /en/pages, /en/news (ADR-038)', function () {
    cmsPage();
    cmsPost();

    $this->get('/en/pages/gioi-thieu')->assertOk()->assertSee('<html lang="en"', false);
    $this->get('/en/news')->assertOk()->assertSee(url('/en/news/bo-suu-tap-thu'), false);
    expect(LocalizedUrls::route('storefront.p.vani-cms.page', 'gioi-thieu', 'en'))->toBe(url('/en/pages/gioi-thieu'));
});

it('nội dung CMS chỉ một ngôn ngữ: bản /en noindex, canonical về bản tiếng Việt', function () {
    cmsPage();

    $this->get('/en/pages/gioi-thieu')->assertOk()
        ->assertSee('<meta name="robots" content="noindex,follow">', false)
        ->assertSee('<link rel="canonical" href="'.url('/trang/gioi-thieu').'">', false);
    $this->get('/trang/gioi-thieu')->assertDontSee('name="robots"', false);
});

// Củng cố kiến trúc K3 (P4): sitemap của CMS chạy bộ contract test của Core.
SitemapProviderContract::define('vani.cms', fn () => app(CmsSitemap::class), function (): void {
    cmsPage();
    cmsPost();
});

DemoContentContract::define('vani.cms', fn () => app(CmsDemoContent::class), fn () => new FakeDemoStore);

it('nội dung hẹn giờ đăng: trang đã cache (khối bài viết, danh sách tin, menu, link menu) hết hạn đúng lúc đăng', function () {
    config(['vanishop.storefront.page_cache.mode' => 'app']);
    cmsPost(['slug' => 'da-dang', 'title' => 'Bài đã đăng']);
    cmsPost(['slug' => 'hen-gio', 'title' => 'Bài hẹn giờ', 'published_at' => now()->addMinutes(10)]);
    cmsPage(['slug' => 'khuyen-mai', 'title' => 'Trang hẹn giờ', 'show_in_header' => true, 'published_at' => now()->addMinutes(20)]);
    $later = function (int $minutes): void {
        $this->travel($minutes)->minutes();
        Cache::put(BatchedPageCacheInvalidator::PROCESSED_AT_KEY, now()->getTimestamp(), 3600);
        app()->forgetScopedInstances(); // request mới
    };
    $this->artisan('vani:page-cache:invalidate')->assertSuccessful();

    foreach (['MISS', 'HIT'] as $state) {
        $this->get('/tin-tuc')->assertHeader('X-Vani-Cache', $state)->assertDontSee('Bài hẹn giờ')->assertDontSee('Trang hẹn giờ');
    }

    $later(11);
    $this->get('/tin-tuc')->assertHeader('X-Vani-Cache', 'MISS')->assertSee('Bài hẹn giờ')->assertDontSee('Trang hẹn giờ');

    $later(10);
    $this->get('/tin-tuc')->assertHeader('X-Vani-Cache', 'MISS')->assertSee('Trang hẹn giờ');
});

it('link menu tới trang hẹn giờ: hiện đúng lúc đăng dù trang đã cache; không cần truy vấn riêng để biết mốc đăng', function () {
    config(['vanishop.storefront.page_cache.mode' => 'app']);
    $page = cmsPage(['slug' => 'khai-truong', 'title' => 'Khai trương', 'published_at' => now()->addMinutes(10)]);
    $menus = app(MenuRepository::class);
    $menus->saveDraft('footer_1', [['id' => 'a', 'link' => ['type' => 'page', 'value' => (string) $page->id], 'label' => [], 'badge' => null, 'enabled' => true, 'children' => []]]);
    $menus->publish('footer_1');
    $this->artisan('vani:page-cache:invalidate')->assertSuccessful();
    app()->forgetScopedInstances();

    DB::enableQueryLog();
    $this->get('/thuong-hieu')->assertHeader('X-Vani-Cache', 'MISS')->assertDontSee('Khai trương');
    expect(array_filter(QueryLog::queries(), fn (string $sql): bool => str_starts_with($sql, 'select "published_at"')))->toBe([]);
    $this->get('/thuong-hieu')->assertHeader('X-Vani-Cache', 'HIT');

    $this->travel(11)->minutes();
    Cache::put(BatchedPageCacheInvalidator::PROCESSED_AT_KEY, now()->getTimestamp(), 3600);
    app()->forgetScopedInstances();
    $this->get('/thuong-hieu')->assertHeader('X-Vani-Cache', 'MISS')->assertSee('Khai trương');
});
