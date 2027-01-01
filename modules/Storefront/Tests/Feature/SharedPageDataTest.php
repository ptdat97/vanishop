<?php

use Illuminate\Support\Facades\Cache;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Shared\Application\PageCache\BatchedPageCacheInvalidator;
use Modules\Shared\Application\PageCache\RequestPageTags;
use Modules\Shared\Contracts\PageCacheTags;
use Modules\Shared\Contracts\Settings;
use Modules\Storefront\Application\Menus\MenuRepository;
use Modules\Storefront\Application\PageCache\PageCacheKey;
use Modules\Storefront\Application\PageCache\PageCacheStore;
use Modules\Storefront\Application\Theme\Themes;
use Modules\Storefront\Contracts\Data\LinkTarget;
use Modules\Storefront\Contracts\LinkResolver;
use Modules\Storefront\Contracts\PublicPageExpiry;
use Modules\Storefront\Contracts\SharedPageData;
use Plugin\Cms\CmsServiceProvider;
use Plugin\Cms\Persistence\Category as ArticleCategory;
use Plugin\Cms\Persistence\Page;
use Plugin\Cms\Persistence\Post;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Dữ liệu dùng chung giữa các trang đã cache (menu…, ADR-051): trang nào dùng lại cũng phải hết hiệu lực khi dữ liệu đổi.
*/

beforeEach(function () {
    config(['vanishop.storefront.page_cache.mode' => 'app']);
    ['s' => $this->s, 'brand' => $this->brand] = C::store();
    $this->category = T::seed(fn () => Category::factory()->create(['slug' => 'dam-vay']));
    $this->category->syncTranslations(['vi' => ['name' => 'Đầm váy']]);
    $this->page = Page::query()->create(['title' => 'Giới thiệu', 'slug' => 'gioi-thieu-shop', 'body' => 'Nội dung', 'status' => Page::PUBLISHED, 'published_at' => now()->subHour()]);
    $this->menu = function (array $links): void {
        app(MenuRepository::class)->saveDraft('header', array_map(
            fn (array $link, int $index): array => ['id' => "m{$index}", 'link' => $link, 'label' => [], 'badge' => null, 'enabled' => true, 'children' => []], $links, array_keys($links),
        ));
        app(MenuRepository::class)->publish('header');
        $this->artisan('vani:page-cache:invalidate')->assertSuccessful();
        app()->forgetScopedInstances();
    };
    Cache::put(BatchedPageCacheInvalidator::PROCESSED_AT_KEY, now()->getTimestamp(), 3600);
});

it('đổi tên danh mục trong menu: trang nội dung đã cache dựng lại, dù trang nào dựng menu trước', function (string $first) {
    ($this->menu)([['type' => 'category', 'value' => (string) $this->category->id]]);
    $url = '/trang/'.$this->page->slug;
    $this->get($first === 'sản phẩm' ? '/san-pham/'.$this->s->product->slug : $url)->assertOk();
    app()->forgetScopedInstances();
    $this->get($url)->assertOk()->assertSee('Đầm váy');
    app()->forgetScopedInstances();
    $this->get($url)->assertHeader('X-Vani-Cache', 'HIT');

    T::seed(fn () => $this->category->fresh()->syncTranslations(['vi' => ['name' => 'Váy dạ hội']]));
    T::seed(fn () => $this->category->fresh()->update(['slug' => 'vay-da-hoi']));
    $this->artisan('vani:page-cache:invalidate')->assertSuccessful();
    app()->forgetScopedInstances();

    $this->get($url)->assertHeader('X-Vani-Cache', 'MISS')->assertSee('Váy dạ hội')->assertDontSee('Đầm váy');
})->with(['sản phẩm', 'nội dung']);

it('link tới đối tượng ghi tag của đối tượng, kể cả khi đang ẩn hoặc kết quả lấy từ bộ nhớ', function (Closure $target, Closure $tag) {
    [$type, $id] = $target->call($this);
    $tags = app(RequestPageTags::class);
    $resolve = fn (): array => $tags->capture(fn () => app(LinkResolver::class)->resolve(new LinkTarget($type, (string) $id), 'vi'))[1];

    $tags->reset();
    expect($resolve())->toContain($tag($id))->and($resolve())->toContain($tag($id));
})->with([
    'danh mục' => [fn () => ['category', $this->category->id], fn (int $id) => PageCacheTags::CATALOG_TAXONOMY],
    'thương hiệu' => [fn () => ['brand', $this->brand->id], fn (int $id) => PageCacheTags::CATALOG_TAXONOMY],
    'bộ sưu tập ẩn' => [fn () => ['collection', T::seed(fn () => ProductCollection::query()->create(['slug' => 'an', 'status' => 'hidden']))->id], fn (int $id) => PageCacheTags::CATALOG_TAXONOMY],
    'sản phẩm' => [fn () => ['product', $this->s->product_id], fn (int $id) => "product:{$id}"],
    'sản phẩm nháp' => [fn () => ['product', T::product($this->brand->id, ['name' => 'Áo nháp', 'status' => 'draft'])->id], fn (int $id) => "product:{$id}"],
    'trang' => [fn () => ['page', $this->page->id], fn (int $id) => CmsServiceProvider::TAG_PAGE.$id],
    'bài viết nháp' => [fn () => ['article', Post::query()->create(['title' => 'Nháp', 'slug' => 'nhap', 'body' => 'x', 'status' => 'draft'])->id], fn (int $id) => CmsServiceProvider::TAG_POST.$id],
    'chuyên mục' => [fn () => ['article_category', ArticleCategory::query()->create(['name' => 'Tin', 'slug' => 'tin'])->id], fn (int $id) => CmsServiceProvider::TAG_CATEGORY.$id],
]);

it('link tới trang hẹn giờ giới hạn hạn cache của mọi nơi dùng link đó trong request', function () {
    $at = now()->addMinutes(10)->startOfSecond();
    $page = Page::query()->create(['title' => 'Sắp mở', 'slug' => 'sap-mo', 'body' => 'x', 'status' => Page::PUBLISHED, 'published_at' => $at]);
    $expiry = fn (): ?int => PublicPageExpiry::capture(request(), fn () => app(LinkResolver::class)->resolve(new LinkTarget('page', (string) $page->id), 'vi'))[1];

    expect([$expiry(), $expiry()])->toBe([$at->getTimestamp(), $at->getTimestamp()]);
});

it('tag trang đã có trước vẫn được lưu kèm dữ liệu dùng chung, trang sau nhận đủ', function () {
    $compute = function (): string {
        app(PageCacheTags::class)->add('settings:core', 'test:menu');

        return 'menu';
    };
    app(PageCacheTags::class)->add('settings:core');
    app(SharedPageData::class)->remember('test', $compute);
    app()->forgetScopedInstances();

    app(SharedPageData::class)->remember('test', fn (): never => throw new LogicException('phải đọc từ cache'));
    expect(app(RequestPageTags::class)->tags())->toContain('settings:core', 'test:menu');
});

it('dữ liệu dùng chung của bản phát hành này không được bản khác đọc (lúc deploy hai bản cùng chạy)', function () {
    $build = new ReflectionProperty(PageCacheKey::class, 'build');
    $original = PageCacheKey::build();
    $entry = ['value' => 'bản cũ', 'tags' => [], 'expires_at' => null];
    $store = app(PageCacheStore::class);
    try {
        $store->putShared('test', $entry, 60, $store->renderGeneration());
        $build->setValue(null, 'bản-mới');
        expect($store->shared('test'))->toBeNull();
        $build->setValue(null, $original);
        expect($store->shared('test'))->toBe($entry);
    } finally {
        $build->setValue(null, $original);
    }
});

it('worker chạy nhiều job: job sau thấy theme tokens mới, không giữ cài đặt của job đầu', function () {
    $tokens = fn (): string => json_encode(app(Themes::class)->tokens());
    app(Settings::class)->set('core', 'theme.tokens', ['color-primary' => '#111111']);
    app()->forgetScopedInstances();
    expect($tokens())->toContain('#111111');

    app(Settings::class)->set('core', 'theme.tokens', ['color-primary' => '#222222']);
    app()->forgetScopedInstances(); // worker gọi trước mỗi job
    expect($tokens())->toContain('#222222');
});
