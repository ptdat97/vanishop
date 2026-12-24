<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Testing\StorefrontApiContract as Api;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Plugin\Cms\CmsServiceProvider;
use Plugin\Cms\Infrastructure\ArticleCategoryLinkType;
use Plugin\Cms\Infrastructure\CmsSitemap;
use Plugin\Cms\Infrastructure\PageLinkType;
use Plugin\Cms\Persistence\Category;
use Plugin\Cms\Persistence\Page;
use Plugin\Cms\Persistence\Post;
use Plugin\Cms\Persistence\Translation;

/*
| Bản dịch nội dung (backlog L1, ADR-038 §4–6): test chạy với `vi` mặc định và `en`.
*/
beforeEach(function () {
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        app(PluginManager::class)->install(CmsServiceProvider::ID);
        app(PluginManager::class)->enable(CmsServiceProvider::ID);
    });
    app()->register(CmsServiceProvider::class);
    Cache::flush();
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'cms.view', 'cms.manage'])->create(), 'staff');
    $this->admin = '/admin/plugins/vani-cms';
    $this->base = ['status' => 'published', 'published_at' => now()->subDay()];
    $this->page = Page::query()->create(['slug' => 'chinh-sach-doi-tra', 'title' => 'Chính sách đổi trả', 'body' => 'Đổi trong bảy ngày.', 'meta_title' => 'Đổi trả', 'show_in_footer' => true, ...$this->base]);
    $this->category = Category::query()->create(['slug' => 'xu-huong', 'name' => 'Xu hướng', 'description' => 'Mặc gì mùa này']);
    $this->post = Post::query()->create(['slug' => 'ao-dai', 'title' => 'Áo dài hôm nay', 'body' => 'Bài tiếng Việt.', 'excerpt' => 'Tóm tắt', 'category_id' => $this->category->id, ...$this->base]);
    $this->pageForm = fn (array $en, array $base = []): array => ['title' => 'Chính sách đổi trả', 'slug' => 'chinh-sach-doi-tra', 'body' => 'Đổi trong bảy ngày.', 'status' => 'published', 'show_in_footer' => true, ...$base, 'translations' => ['en' => $en]];
    $this->savePage = fn (array $en, array $base = []) => $this->put("{$this->admin}/pages/{$this->page->id}", ($this->pageForm)($en, $base));
});

it('trang đã dịch: đường dẫn tiếng Anh, hreflang hai chiều, đường dẫn gốc chuyển hướng, vào sitemap; bản gốc không đổi', function () {
    ($this->savePage)(['title' => 'Returns policy', 'slug' => 'returns-policy', 'body' => 'Return within seven days.'])->assertSessionHasNoErrors();

    $this->get('/en/pages/returns-policy')->assertOk()->assertSee('Return within seven days.')->assertSee('<title>Returns policy', false)
        ->assertDontSee('Đổi trong bảy ngày.')->assertDontSee('name="robots"', false)
        ->assertSee('<link rel="canonical" href="'.url('/en/pages/returns-policy').'">', false)
        ->assertSee('hreflang="vi" href="'.url('/trang/chinh-sach-doi-tra').'"', false);
    $this->get('/en/pages/chinh-sach-doi-tra?ref=mail')->assertStatus(301)->assertRedirect(url('/en/pages/returns-policy?ref=mail'));
    $this->get('/trang/chinh-sach-doi-tra')->assertOk()->assertSee('Đổi trong bảy ngày.')->assertSee('hreflang="en" href="'.url('/en/pages/returns-policy').'"', false)
        ->assertSee('Chính sách đổi trả');
    $this->get('/trang/returns-policy')->assertNotFound();

    expect(app(CmsSitemap::class)->urls(100))->toContain(url('/trang/chinh-sach-doi-tra'), url('/en/pages/returns-policy'))
        ->not->toContain(url('/en/news/ao-dai'))
        ->and(app(PageLinkType::class)->resolve([(string) $this->page->id], 'en'))->toBe([(string) $this->page->id => ['url' => url('/en/pages/returns-policy'), 'label' => 'Returns policy']])
        ->and(app(PageLinkType::class)->resolve([(string) $this->page->id], 'vi')[$this->page->id]['label'])->toBe('Chính sách đổi trả');
});

it('link chân trang và cache trang đổi theo ngôn ngữ, làm mới khi sửa bản dịch', function () {
    config(['vanishop.storefront.page_cache.mode' => 'app']);
    $refresh = function (): void {
        $this->travel(2)->minutes();
        $this->artisan('vani:page-cache:invalidate')->assertSuccessful();
        app()->forgetScopedInstances();
    };
    $this->get('/en/news')->assertSee('Chính sách đổi trả');

    ($this->savePage)(['title' => 'Returns policy', 'slug' => 'returns-policy', 'body' => 'Return within seven days.'])->assertSessionHasNoErrors();
    $refresh();
    $this->get('/en/news')->assertSee('Returns policy')->assertSee(url('/en/pages/returns-policy'), false)->assertDontSee('Chính sách đổi trả');
    $this->get('/tin-tuc')->assertSee('Chính sách đổi trả')->assertDontSee('Returns policy');
    $this->get('/en/pages/returns-policy')->assertSee('Return within seven days.');

    ($this->savePage)(['title' => 'Returns policy', 'slug' => 'returns-policy', 'body' => 'Return within thirty days.'])->assertSessionHasNoErrors();
    $refresh();
    $this->get('/en/pages/returns-policy')->assertSee('Return within thirty days.');
});

it('bài viết và chuyên mục: danh sách, chi tiết và Storefront API theo ngôn ngữ; bài chưa dịch hiện bản gốc với noindex', function () {
    $this->put("{$this->admin}/categories/{$this->category->id}", ['name' => 'Xu hướng', 'slug' => 'xu-huong', 'translations' => ['en' => ['title' => 'Trends', 'slug' => 'trends', 'body' => 'What to wear now']]])->assertSessionHasNoErrors();
    $this->get('/en/news/ao-dai')->assertOk()->assertSee('Bài tiếng Việt.')->assertSee('noindex,follow', false);

    $this->put("{$this->admin}/posts/{$this->post->id}", ['title' => 'Áo dài hôm nay', 'slug' => 'ao-dai', 'body' => 'Bài tiếng Việt.', 'excerpt' => 'Tóm tắt', 'status' => 'published', 'category_id' => $this->category->id,
        'translations' => ['en' => ['title' => 'Ao dai today', 'body' => 'English article.']]])->assertSessionHasNoErrors();

    $this->get('/en/news/trends')->assertOk()->assertSee('What to wear now')->assertSee('Ao dai today')->assertDontSee('Áo dài hôm nay');
    // Ô để trống ở bản dịch không lấy chữ tiếng Việt: tóm tắt lấy từ nội dung tiếng Anh; đường dẫn trống dùng đường dẫn gốc.
    $this->get('/en/news/ao-dai')->assertOk()->assertSee('English article.')->assertSee('Trends')->assertDontSee('Tóm tắt')->assertDontSee('noindex', false);
    $this->get('/tin-tuc/xu-huong')->assertOk()->assertSee('Mặc gì mùa này')->assertSee('Áo dài hôm nay');

    $api = '/api/storefront/v1/x/vani-cms';
    $this->getJson("{$api}/posts?category=trends", ['X-Vani-Locale' => 'en'])->assertOk()->assertJsonPath('data.0.title', 'Ao dai today')
        ->assertJsonPath('data.0.excerpt', 'English article.')->assertJsonPath('data.0.category.slug', 'trends')->assertJsonPath('data.0.url', url('/en/news/ao-dai'));
    $this->getJson("{$api}/posts/ao-dai")->assertOk()->assertJsonPath('data.title', 'Áo dài hôm nay')->assertJsonPath('data.category.name', 'Xu hướng');
    // G53: slug từng ngôn ngữ và ngôn ngữ đã dịch, cho hreflang của storefront ngoài.
    $root = dirname(__DIR__, 2);
    foreach (['vi', 'en'] as $locale) {
        $headers = ['X-Vani-Locale' => $locale];
        Api::assertResponse($this->getJson("{$api}/categories", $headers), $root, '/categories', 'GET')
            ->assertJsonPath('data.0.slugs', ['vi' => 'xu-huong', 'en' => 'trends'])->assertJsonPath('data.0.locales', ['vi', 'en']);
        Api::assertResponse($this->getJson("{$api}/posts/ao-dai", $headers), $root, '/posts/{slug}', 'GET')
            ->assertJsonPath('data.slugs', ['vi' => 'ao-dai', 'en' => 'ao-dai'])->assertJsonPath('data.locales', ['vi', 'en']);
        Api::assertResponse($this->getJson("{$api}/pages/chinh-sach-doi-tra", $headers), $root, '/pages/{slug}', 'GET')
            ->assertJsonPath('data.slugs', ['vi' => 'chinh-sach-doi-tra', 'en' => 'chinh-sach-doi-tra'])->assertJsonPath('data.locales', ['vi']);
    }
    ($this->savePage)(['title' => 'Returns policy', 'slug' => 'returns-policy', 'body' => 'Return within seven days.'])->assertSessionHasNoErrors();
    $this->getJson("{$api}/pages/chinh-sach-doi-tra")->assertJsonPath('data.slugs.en', 'returns-policy')->assertJsonPath('data.locales', ['vi', 'en']);
    expect(app(ArticleCategoryLinkType::class)->resolve([(string) $this->category->id], 'en')[$this->category->id])->toBe(['url' => url('/en/news/trends'), 'label' => 'Trends']);
});

it('Admin: bản dịch dở dang bị từ chối, xoá hết ô thì bỏ bản dịch, form cũ không gửi bản dịch thì giữ nguyên', function () {
    ($this->savePage)(['body' => 'Only the body'])->assertSessionHasErrors('translations.en.title');
    ($this->savePage)(['title' => 'Only the title'])->assertSessionHasErrors('translations.en.body');
    ($this->savePage)(['title' => 'Returns', 'body' => '<p>Text</p><script>alert(1)</script>'])->assertSessionHasNoErrors();
    expect(Translation::query()->sole()->only(['content_type', 'locale', 'slug', 'title', 'body']))->toBe(['content_type' => 'page', 'locale' => 'en', 'slug' => null, 'title' => 'Returns', 'body' => '<p>Text</p>']);
    $this->get("{$this->admin}/pages/{$this->page->id}")->assertInertia(fn (Assert $page) => $page->where('translations.en.title', 'Returns')->missing('translations.vi'));

    $this->put("{$this->admin}/pages/{$this->page->id}", array_diff_key(($this->pageForm)([]), ['translations' => 1]))->assertSessionHasNoErrors();
    expect(Translation::query()->count())->toBe(1);

    ($this->savePage)(['title' => '', 'slug' => '', 'body' => '<p></p>'])->assertSessionHasNoErrors();
    expect(Translation::query()->count())->toBe(0);
});

it('đường dẫn không trùng giữa bản dịch và bản gốc, giữa bài viết và chuyên mục; xoá nội dung thì xoá bản dịch', function () {
    $other = Page::query()->create(['slug' => 'privacy', 'title' => 'Bảo mật', 'body' => 'x', ...$this->base]);
    ($this->savePage)(['title' => 'Returns', 'slug' => 'privacy', 'body' => 'x'])->assertSessionHasErrors('translations.en.slug');
    ($this->savePage)(['title' => 'Returns', 'slug' => 'returns', 'body' => 'x'])->assertSessionHasNoErrors();
    $this->put("{$this->admin}/pages/{$other->id}", ['title' => 'Bảo mật', 'slug' => 'returns', 'body' => 'x', 'status' => 'published'])->assertSessionHasErrors('slug');
    // Lưu lại chính nó không tự báo trùng.
    ($this->savePage)(['title' => 'Returns', 'slug' => 'returns', 'body' => 'x'])->assertSessionHasNoErrors();

    $category = ['name' => 'Xu hướng', 'slug' => 'xu-huong'];
    $this->put("{$this->admin}/categories/{$this->category->id}", [...$category, 'translations' => ['en' => ['title' => 'Trends', 'slug' => 'ao-dai']]])->assertSessionHasErrors('translations.en.slug');
    $this->put("{$this->admin}/categories/{$this->category->id}", [...$category, 'translations' => ['en' => ['title' => 'Trends', 'slug' => 'trends']]])->assertSessionHasNoErrors();
    $this->put("{$this->admin}/posts/{$this->post->id}", ['title' => 'Áo dài', 'slug' => 'ao-dai', 'body' => 'x', 'status' => 'published', 'translations' => ['en' => ['title' => 'Ao dai', 'slug' => 'trends', 'body' => 'x']]])->assertSessionHasErrors('translations.en.slug');

    $this->delete("{$this->admin}/pages/{$this->page->id}")->assertSessionHasNoErrors();
    $this->delete("{$this->admin}/categories/{$this->category->id}")->assertSessionHasNoErrors();
    expect(Translation::query()->count())->toBe(0);
});

it('trang ở ngôn ngữ mặc định không đọc bản dịch cho danh sách; số truy vấn tiếng Anh không tăng theo số bài', function () {
    $count = function (string $url): int {
        app()->forgetScopedInstances();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertOk();

        return collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'plg_cms_translations'))->count();
    };
    expect($count('/tin-tuc'))->toBe(0);
    $before = $count('/en/news');
    foreach (range(1, 5) as $index) {
        Post::query()->create(['slug' => "bai-{$index}", 'title' => "Bài {$index}", 'body' => 'x', 'category_id' => $this->category->id, ...$this->base]);
    }
    expect($count('/en/news'))->toBe($before);
});
