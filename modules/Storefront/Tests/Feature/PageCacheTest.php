<?php

use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Mockery\MockInterface;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Extension\Contracts\PluginViews;
use Modules\Identity\Persistence\Models\AuditLog;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Pricing\Contracts\PriceListSchedule;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Application\PageCache\BatchedPageCacheInvalidator;
use Modules\Shared\Contracts\PageCacheTags;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Events\PageCacheTagsInvalidated;
use Modules\Storefront\Application\PageCache\ContentSchedule;
use Tests\Support\QueryLog;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../../Customer/Tests/Feature/CustomerTestHelpers.php';

/*
| Cache trang trong ứng dụng (ADR-051, storefront §5): HIT/MISS/BYPASS, xoá theo tag trong lô mỗi phút, xoá ngay, hạn
| theo lịch bảng giá, khoá cache, không lộ dữ liệu riêng của khách.
*/

beforeEach(function () {
    config(['vanishop.storefront.page_cache.mode' => 'app']);
    H::fakeOtp();
    ['s' => $this->s, 'brand' => $this->brand] = C::store();
    $this->product = '/san-pham/'.$this->s->product->slug;
    // Cron đang chạy: request không tự chạy lô xoá.
    Cache::put(BatchedPageCacheInvalidator::PROCESSED_AT_KEY, now()->getTimestamp(), 3600);
    $this->runBatch = fn () => $this->artisan('vani:page-cache:invalidate')->assertSuccessful();
    // Bỏ tag do dữ liệu mẫu vừa tạo.
    ($this->runBatch)();
});

it('lượt đầu MISS, lượt sau HIT cùng HTML, không truy vấn DB; không Set-Cookie, không lộ trạng thái khách đã đăng nhập', function () {
    $first = $this->get($this->product)->assertOk()->assertHeader('X-Vani-Cache', 'MISS')->assertHeader('Cache-Control', 'no-store, private');
    $this->post('/tai-khoan/dang-nhap', ['email' => H::account('0912345678')->email, 'password' => H::PASSWORD]);
    DB::enableQueryLog();
    $second = $this->get($this->product)->assertOk()->assertHeader('X-Vani-Cache', 'HIT');

    expect(QueryLog::entries())->toBe([])
        ->and($second->getContent())->toBe($first->getContent())
        ->and($second->headers->getCookies())->toBe([])
        ->and($first->getContent())->not->toContain('name="_token"');
});

it('cache HIT và JSON phiên bỏ qua khởi tạo view của theme và plugin', function () {
    $html = $this->get($this->product)->assertHeader('X-Vani-Cache', 'MISS')->getContent();
    $this->mock(PluginViews::class, fn (MockInterface $views) => $views->shouldNotReceive('all'));

    $this->get($this->product)->assertOk()->assertHeader('X-Vani-Cache', 'HIT')->assertContent($html);
    $session = $this->getJson('/_vani/phien')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    expect($session->json('csrf_token'))->toBeString()->not->toBeEmpty();
});

it('bản lưu nén (store nhỏ chứa được nhiều trang); bản hỏng = render lại, không lỗi', function () {
    $stored = [];
    Event::listen(KeyWritten::class, function (KeyWritten $event) use (&$stored): void {
        if (str_starts_with($event->key, 'vani:page:') && ! str_ends_with($event->key, ':lock')) {
            $stored[$event->key] = $event->value;
        }
    });
    $html = $this->get($this->product)->assertHeader('X-Vani-Cache', 'MISS')->getContent();

    [$key, $entry] = [array_key_first($stored), reset($stored)];
    expect(strlen($entry['content']))->toBeLessThan(intdiv(strlen($html), 3))
        ->and($entry['content'])->not->toContain('<html');
    $this->get($this->product)->assertHeader('X-Vani-Cache', 'HIT')->assertContent($html);

    Cache::put($key, ['content' => 'không phải base64'] + $entry, 3600);
    $this->get($this->product)->assertOk()->assertHeader('X-Vani-Cache', 'MISS')->assertContent($html);
});

it('tham số theo dõi không tạo bản cache riêng; query khác thứ tự dùng chung một bản', function () {
    $this->get('/thuong-hieu?page=1&sort=newest')->assertHeader('X-Vani-Cache', 'MISS');

    $this->get('/thuong-hieu?sort=newest&page=1&utm_source=zalo&fbclid=x')->assertHeader('X-Vani-Cache', 'HIT');
});

it('không lưu: tìm kiếm có từ khoá, quá nhiều giá trị lọc, 404, link xem trước, khối đánh dấu không cache', function () {
    $this->get('/tim-kiem?q=dam')->assertOk()->assertHeader('X-Vani-Cache', 'BYPASS')->assertHeader('X-Vani-Cache-Reason', 'search');
    $this->get('/thuong-hieu?brand[]=a&brand[]=b&brand[]=c&opt[size][]=s&opt[size][]=m')->assertHeader('X-Vani-Cache-Reason', 'filters');
    $this->get('/san-pham/khong-ton-tai')->assertNotFound()->assertHeader('X-Vani-Cache-Reason', 'status');
    $this->get($this->product.'?signature=x')->assertHeader('X-Vani-Cache-Reason', 'preview');

    View::composer('theme::layouts.app', fn () => app(PageCacheTags::class)->uncacheable('geo'));
    $this->get('/thuong-hieu')->assertHeader('X-Vani-Cache', 'BYPASS')->assertHeader('X-Vani-Cache-Reason', 'geo');
    $this->get('/thuong-hieu')->assertHeader('X-Vani-Cache', 'BYPASS');
});

it('đổi giá ít sản phẩm: trang thấy giá mới ngay, không chờ lô; plugin CDN nhận tag đã xoá', function () {
    $sale = P::priceList(['type' => 'sale', 'priority' => 10, 'status' => 'inactive'], [$this->s->id => [250_000]]);
    $this->get($this->product)->assertSee('300.000');

    Event::fake([PageCacheTagsInvalidated::class]);
    app(PriceListSchedule::class)->schedule($sale->id, null, null, true, 'sale');
    Event::assertDispatched(PageCacheTagsInvalidated::class, fn (PageCacheTagsInvalidated $event): bool => in_array('product:'.$this->s->product_id, $event->tags, true));

    $this->get($this->product)->assertHeader('X-Vani-Cache', 'MISS')->assertSee('250.000');
});

it('đổi giá hàng loạt (vượt ngưỡng tag): trang cũ tới khi lô xoá chạy, sau lô thấy giá mới; plugin CDN nhận tag đã xoá', function () {
    config(['vanishop.storefront.page_cache.immediate_max_tags' => 0]);
    $sale = P::priceList(['type' => 'sale', 'priority' => 10, 'status' => 'inactive'], [$this->s->id => [250_000]]);
    $this->get($this->product)->assertSee('300.000');

    app(PriceListSchedule::class)->schedule($sale->id, null, null, true, 'sale');
    $this->get($this->product)->assertHeader('X-Vani-Cache', 'HIT')->assertDontSee('250.000');

    Event::fake([PageCacheTagsInvalidated::class]);
    ($this->runBatch)();
    Event::assertDispatched(PageCacheTagsInvalidated::class, fn (PageCacheTagsInvalidated $event): bool => in_array('product:'.$this->s->product_id, $event->tags, true));
});

it('sau lô xoá, trang có sản phẩm đổi giá render lại với giá mới', function () {
    config(['vanishop.storefront.page_cache.immediate_max_tags' => 0]);
    $sale = P::priceList(['type' => 'sale', 'priority' => 10, 'status' => 'inactive'], [$this->s->id => [250_000]]);
    $this->get($this->product);

    app(PriceListSchedule::class)->schedule($sale->id, null, null, true, 'sale');
    ($this->runBatch)();

    $this->get($this->product)->assertHeader('X-Vani-Cache', 'MISS')->assertSee('250.000');
});

it('lưu Builder trang chủ: chỉ trang chủ render lại, trang sản phẩm vẫn HIT', function () {
    $this->get('/');
    $this->get($this->product);

    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'storefront.manage'])->create(), 'staff')
        ->put('/admin/storefront/builder/home', ['blocks' => [['type' => 'rich_text', 'config' => ['body' => 'Khối mới tinh']]]])->assertSessionHasNoErrors();
    ($this->runBatch)();

    $this->get('/')->assertHeader('X-Vani-Cache', 'MISS')->assertSee('Khối mới tinh');
    $this->get($this->product)->assertHeader('X-Vani-Cache', 'HIT');
});

it('nhân viên lưu trong Admin (ít tag): trang mới ngay khi tải lại, không chờ lô hay cron; sửa nhiều thì vẫn theo lô', function () {
    $staff = StaffUser::factory()->withPermissions(['admin.access', 'storefront.manage'])->create();
    $save = fn (string $body) => $this->actingAs($staff, 'staff')
        ->put('/admin/storefront/builder/home', ['blocks' => [['type' => 'rich_text', 'config' => ['body' => $body]]]])->assertSessionHasNoErrors();
    $this->get('/');

    $save('Khối ngay lập tức');
    $this->get('/')->assertHeader('X-Vani-Cache', 'MISS')->assertSee('Khối ngay lập tức');

    config(['vanishop.storefront.page_cache.immediate_max_tags' => 0]);
    $save('Khối chờ lô');
    $this->get('/')->assertHeader('X-Vani-Cache', 'HIT')->assertDontSee('Khối chờ lô');
    ($this->runBatch)();
    $this->get('/')->assertHeader('X-Vani-Cache', 'MISS')->assertSee('Khối chờ lô');
});

it('bảng giá hẹn giờ: bản cache hết hạn đúng lúc sale bắt đầu', function () {
    P::priceList(['type' => 'sale', 'priority' => 10, 'starts_at' => now()->addMinutes(10)], [$this->s->id => [250_000]]);
    $this->get($this->product)->assertHeader('X-Vani-Cache', 'MISS')->assertDontSee('250.000');
    $this->get($this->product)->assertHeader('X-Vani-Cache', 'HIT');

    $this->travel(11)->minutes();
    Cache::put(BatchedPageCacheInvalidator::PROCESSED_AT_KEY, now()->getTimestamp(), 3600);

    $this->get($this->product)->assertHeader('X-Vani-Cache', 'MISS')->assertSee('250.000');
});

it('sale bắt đầu khi trang đang render: bản giá cũ không được lưu trong ứng dụng hoặc CDN', function () {
    config(['vanishop.storefront.page_cache.mode' => 'cdn']);
    P::priceList(['type' => 'sale', 'priority' => 10, 'starts_at' => now()->addMinutes(10)], [$this->s->id => [250_000]]);
    $firstRender = true;
    View::composer('theme::layouts.app', function () use (&$firstRender): void {
        if ($firstRender) {
            $firstRender = false;
            $this->travel(11)->minutes();
            app(ContentSchedule::class)->nextChange(now()->getTimestamp());
        }
    });

    $this->get($this->product)->assertOk()->assertDontSee('250.000')
        ->assertHeader('X-Vani-Cache', 'BYPASS')->assertHeader('X-Vani-Cache-Reason', 'expired')
        ->assertHeader('Cache-Control', 'no-store, private')->assertHeaderMissing('Cache-Tag');
    $this->get($this->product)->assertHeader('X-Vani-Cache', 'MISS')->assertSee('250.000');
    $this->get($this->product)->assertHeader('X-Vani-Cache', 'HIT')->assertSee('250.000');
});

it('tìm kiếm ở chế độ app không truy vấn lịch chỉ dùng cho cache', function () {
    DB::enableQueryLog();

    $this->get('/tim-kiem?q=lua')->assertOk()->assertHeader('X-Vani-Cache', 'BYPASS')
        ->assertHeader('Cache-Control', 'no-store, private');

    $scheduleReads = array_filter(QueryLog::queries(), fn (string $sql): bool => str_contains($sql, 'from "price_lists" where "status"'));
    expect(count($scheduleReads))->toBe(0);
});

it('mốc lịch bảng giá tính một lần cho các trang; đổi lịch (có lượt xoá) thì tính lại', function () {
    $sale = P::priceList(['type' => 'sale', 'priority' => 10, 'starts_at' => now()->addMinutes(30)], [$this->s->id => [250_000]]);
    $scheduleReads = function (string $url): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertHeader('X-Vani-Cache', 'MISS');

        return count(array_filter(QueryLog::queries(), fn (string $sql): bool => str_contains($sql, 'from "price_lists" where "status"')));
    };

    expect($scheduleReads($this->product))->toBeGreaterThan(0)
        ->and($scheduleReads('/'))->toBe(0);

    app(PriceListSchedule::class)->schedule($sale->id, now()->addMinutes(5), null, true, 'sale');
    ($this->runBatch)();
    expect($scheduleReads($this->product))->toBeGreaterThan(0);

    $this->travel(6)->minutes();
    Cache::put(BatchedPageCacheInvalidator::PROCESSED_AT_KEY, now()->getTimestamp(), 3600);
    $this->get('/')->assertHeader('X-Vani-Cache', 'MISS');
    $this->get($this->product)->assertHeader('X-Vani-Cache', 'MISS')->assertSee('250.000');
});

it('đổi tên thương hiệu: trang thương hiệu render lại sau lô xoá', function () {
    $this->get('/thuong-hieu/'.$this->brand->slug)->assertOk();

    $this->brand->update(['name' => 'Tên Mới Của Hãng']);
    ($this->runBatch)();

    $this->get('/thuong-hieu/'.$this->brand->slug)->assertHeader('X-Vani-Cache', 'MISS')->assertSee('Tên Mới Của Hãng');
});

it('đổi chế độ hiện giá xoá ngay toàn bộ, không chờ lô', function () {
    $this->get($this->product)->assertSee('300.000');

    app(Settings::class)->set('core', 'storefront.price_visibility', 'members');

    $this->get($this->product)->assertHeader('X-Vani-Cache', 'MISS')->assertDontSee('300.000');
});

it('không có cron: request thấy lô cuối quá hạn thì tự chạy lô sau khi trả response', function () {
    config(['vanishop.storefront.page_cache.immediate_max_tags' => 0]);
    $sale = P::priceList(['type' => 'sale', 'priority' => 10, 'status' => 'inactive'], [$this->s->id => [250_000]]);
    $this->get($this->product);
    app(PriceListSchedule::class)->schedule($sale->id, null, null, true, 'sale');
    Cache::put(BatchedPageCacheInvalidator::PROCESSED_AT_KEY, now()->getTimestamp() - 600, 3600);

    $this->get($this->product)->assertHeader('X-Vani-Cache', 'HIT');

    $this->get($this->product)->assertHeader('X-Vani-Cache', 'MISS')->assertSee('250.000');
});

it('Admin → Giao diện → Xoá cache trang: cần quyền storefront.manage, xoá ngay mọi trang, có audit', function () {
    $this->get('/thuong-hieu');

    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access'])->create(), 'staff')
        ->post('/admin/storefront/page-cache/clear')->assertForbidden();
    $this->get('/thuong-hieu')->assertHeader('X-Vani-Cache', 'HIT');

    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'storefront.manage'])->create(), 'staff')
        ->post('/admin/storefront/page-cache/clear')->assertRedirect();

    $this->get('/thuong-hieu')->assertHeader('X-Vani-Cache', 'MISS');
    expect(AuditLog::query()->where('action', 'storefront.page_cache_cleared')->exists())->toBeTrue();
});

it('chế độ cdn: header public cho CDN kèm danh sách tag; chế độ off: có phiên, không cache', function () {
    config(['vanishop.storefront.page_cache.mode' => 'cdn']);
    $tags = $this->get($this->product)->assertHeader('X-Vani-Cache', 'MISS')
        ->assertHeader('Cache-Control', 'max-age=0, public, s-maxage=300, stale-while-revalidate=600')->headers->get('Cache-Tag');
    expect(explode(',', (string) $tags))->toContain('product:'.$this->s->product_id, '*');

    config(['vanishop.storefront.page_cache.mode' => 'off']);
    $response = $this->get($this->product)->assertOk()->assertHeaderMissing('X-Vani-Cache');
    expect(collect($response->headers->getCookies())->map->getName()->all())->toContain(config('session.cookie'));
});
