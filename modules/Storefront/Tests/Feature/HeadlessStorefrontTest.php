<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Events\PageCacheTagsInvalidated;
use Modules\Storefront\Application\Headless\DeliverCacheInvalidation;
use Modules\Storefront\Application\Seo\SitemapFilesCache;

it('dùng chung sitemap và robots giữa Blade và Storefront API', function () {
    $this->get('/robots.txt')->assertOk()->assertContent($this->get('/api/storefront/v1/robots')->assertOk()->getContent());
    $this->get('/sitemap.xml')->assertOk()->assertContent($this->get('/api/storefront/v1/sitemap')->assertOk()->getContent());

    config(['vanishop.storefront.mode' => 'headless', 'vanishop.storefront.url' => 'https://shop.example.test']);
    Cache::forget(SitemapFilesCache::FILES_KEY);
    $this->get('/robots.txt')->assertNotFound();
    $this->get('/api/storefront/v1/robots')->assertOk()->assertSee('Sitemap: https://shop.example.test/sitemap.xml', false);
    $this->get('/api/storefront/v1/sitemap?default_locale_only=1')->assertOk()->assertSee('https://shop.example.test/', false)->assertDontSee('hreflang="en"', false);
    $this->get('/api/storefront/v1/sitemap')->assertOk()->assertSee('hreflang="en"', false);
    $this->getJson('/api/storefront/v1/sitemap?page=0')->assertUnprocessable();
    $this->getJson('/api/storefront/v1/sitemap?page=2')->assertNotFound();
});

it('sitemap theo trang dùng URL công khai của Next và bị xóa khi có tag sitemap', function () {
    config(['vanishop.storefront.mode' => 'headless', 'vanishop.storefront.url' => 'https://shop.example.test']);
    $page = ['<urlset><url><loc>https://shop.example.test/first</loc></url></urlset>', '<urlset><url><loc>https://shop.example.test/second</loc></url></urlset>'];
    Cache::flexible(SitemapFilesCache::DEFAULT_LOCALE_KEY, [3600, 7200], fn (): array => $page);

    $this->get('/api/storefront/v1/sitemap?default_locale_only=1')->assertOk()->assertSee('https://shop.example.test/sitemap/2.xml', false);
    $this->get('/api/storefront/v1/sitemap?default_locale_only=1&page=2')->assertOk()->assertContent($page[1]);
    event(new PageCacheTagsInvalidated(['storefront:sitemap']));
    expect(Cache::get(SitemapFilesCache::DEFAULT_LOCALE_KEY))->toBeNull();
});

it('chỉ xếp webhook khi cấu hình đầy đủ và gửi tên tài nguyên API, không gửi tag nội bộ', function () {
    Bus::fake();
    event(new PageCacheTagsInvalidated(['product:1']));
    Bus::assertNothingDispatched();

    config(['vanishop.storefront.revalidate_url' => 'https://shop.example.test/api/internal/revalidate', 'vanishop.storefront.revalidate_secret' => str_repeat('k', 32)]);
    event(new PageCacheTagsInvalidated(['stock:1', 'pages:home']));
    Bus::assertNothingDispatched();
    event(new PageCacheTagsInvalidated(['menu:header', 'builder:home']));
    Bus::assertDispatched(DeliverCacheInvalidation::class, fn (DeliverCacheInvalidation $job): bool => $job->resources === ['menus', 'pages']);
});

it('lưu Builder từ Admin làm mới Storefront API và worker gửi lại khi Next lỗi tạm thời', function () {
    $this->freezeTime();
    $url = 'https://shop.example.test/api/internal/revalidate';
    $queue = 'headless-test';
    config([
        'queue.default' => 'database',
        'queue.connections.database.queue' => $queue,
        'vanishop.storefront.mode' => 'headless',
        'vanishop.storefront.url' => 'https://shop.example.test',
        'vanishop.storefront.page_cache.mode' => 'app',
        'vanishop.storefront.revalidate_url' => $url,
        'vanishop.storefront.revalidate_secret' => str_repeat('k', 32),
    ]);
    $staff = StaffUser::factory()->withPermissions(['admin.access', 'storefront.manage'])->create();
    Http::preventStrayRequests();
    Http::fake([$url => Http::sequence()->pushStatus(503)->pushStatus(204)]);
    $content = 'Nội dung trang chủ mới từ Admin';
    $api = '/api/storefront/v1/pages/home';
    $this->getJson($api)->assertOk()->assertJsonPath('data', null);
    $this->getJson($api)->assertHeader('X-Vani-Cache', 'HIT');

    $this->actingAs($staff, 'staff')
        ->put('/admin/storefront/builder/home', ['blocks' => [['type' => 'rich_text', 'config' => ['body' => $content]]]])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('jobs', ['queue' => $queue, 'attempts' => 0]);
    Http::assertNothingSent();
    $response = $this->getJson($api)->assertOk()->assertHeader('X-Vani-Cache', 'MISS');
    expect($response->json('data.0.data.bodyHtml'))->toContain($content);

    $this->artisan('queue:work', ['connection' => 'database', '--queue' => $queue, '--once' => true])->assertSuccessful();
    Http::assertSentCount(1);
    $this->assertDatabaseHas('jobs', ['queue' => $queue, 'attempts' => 1, 'available_at' => now()->addSeconds(10)->getTimestamp()]);

    $this->travel(10)->seconds();
    $this->artisan('queue:work', ['connection' => 'database', '--queue' => $queue, '--once' => true])->assertSuccessful();
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => $request->url() === $url && $request['resources'] === ['pages']);
    $this->assertDatabaseMissing('jobs', ['queue' => $queue]);
    $this->assertDatabaseMissing('failed_jobs', ['queue' => $queue]);
});

it('worker ký đúng byte body và để queue thử lại khi Next lỗi', function () {
    $this->freezeTime();
    $url = 'https://shop.example.test/api/internal/revalidate';
    $secret = str_repeat('k', 32);
    config(['vanishop.storefront.revalidate_url' => $url, 'vanishop.storefront.revalidate_secret' => $secret]);
    Http::preventStrayRequests();
    Http::fake([$url => Http::sequence()->pushStatus(204)->pushStatus(503)]);
    $job = new DeliverCacheInvalidation(['products', 'sitemap']);
    $job->handle();

    Http::assertSent(function (Request $request) use ($secret, $url): bool {
        $timestamp = (string) now()->getTimestamp();

        return $request->url() === $url
            && $request->hasHeader('X-Vani-Timestamp', $timestamp)
            && $request->hasHeader('X-Vani-Signature', hash_hmac('sha256', $timestamp.'.'.$request->body(), $secret))
            && $request['resources'] === ['products', 'sitemap'];
    });
    expect(fn () => $job->handle())->toThrow(RuntimeException::class, 'HTTP 503');
});
