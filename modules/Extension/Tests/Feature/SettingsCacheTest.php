<?php

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Settings\CacheGroupRegistry;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Domain\Plugin\PluginStatus;
use Modules\Extension\Persistence\Models\PluginRecord;
use Modules\Identity\Persistence\Models\AuditLog;
use Modules\Shared\Application\PageCache\BatchedPageCacheInvalidator;
use Modules\Shared\Contracts\CacheGroups;
use Modules\Shared\Contracts\Data\CacheGroup;
use Modules\Shared\Contracts\PageCacheInvalidator;
use Modules\Shared\Contracts\Settings;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Admin → Cài đặt → Bộ nhớ đệm: nhân viên làm mới một trang, từng phần, áp dụng thay đổi đang chờ.
*/

beforeEach(function () {
    config(['vanishop.storefront.page_cache.mode' => 'app', 'cache.durable_store' => 'durable']);
    ['s' => $this->s] = C::store();
    $this->product = '/san-pham/'.$this->s->product->slug;
    $this->url = '/admin/settings/cache';
    $this->artisan('vani:page-cache:invalidate')->assertSuccessful();
    $this->as = fn (array $permissions) => $this->actingAs(T::staff(['admin.access', ...$permissions]), 'staff');
    $this->view = function (string $path): TestResponse {
        app()->forgetScopedInstances();

        return $this->get($path)->assertOk();
    };
    $this->warm = function (string ...$paths): void {
        foreach ($paths as $path) {
            ($this->view)($path);
            ($this->view)($path)->assertHeader('X-Vani-Cache', 'HIT');
        }
    };
});

it('xem và làm mới từng phần cần settings.cache, xoá toàn bộ cần settings.manage', function () {
    ($this->as)(['system.monitor', 'settings.seo']);
    $this->get($this->url)->assertForbidden();
    $this->post("{$this->url}/parts", ['keys' => ['pages.all']])->assertForbidden();
    $this->post("{$this->url}/page", ['url' => '/'])->assertForbidden();
    $this->post("{$this->url}/pending")->assertForbidden();

    ($this->as)(['settings.cache']);
    $this->get($this->url)->assertInertia(fn (Assert $page) => $page->component('Extension::Settings/Cache')
        ->where('clearAllUrl', null)->where('status.healthy', true)->where('status.late', false)
        ->where('groups', fn (mixed $groups): bool => collect($groups)->pluck('key')->all() === ['pages.all', 'pages.home', 'pages.product', 'pages.listing', 'pages.content', 'pages.api', 'pages.sitemap', 'settings', 'plugins', 'catalog.listing']));
    $this->post("{$this->url}/clear")->assertForbidden();

    ($this->as)(['settings.manage']);
    $this->get($this->url)->assertInertia(fn (Assert $page) => $page->where('clearAllUrl', route('admin.settings.cache.clear')));
    $this->post("{$this->url}/parts", ['keys' => ['pages.all']])->assertSessionHas('success');
});

it('trang Cài đặt có thẻ Bộ nhớ đệm theo quyền; chỉ có quyền này vẫn mở được Cài đặt', function () {
    $codes = fn (Closure $check): Closure => fn (Assert $page) => $page->where('system', fn (mixed $system): bool => $check(collect($system)->pluck('code')));
    ($this->as)(['settings.cache']);
    $this->get('/admin/settings')->assertInertia($codes(fn (Collection $codes): bool => $codes->all() === ['cache']));

    ($this->as)(['settings.seo']);
    $this->get('/admin/settings')->assertInertia($codes(fn (Collection $codes): bool => $codes->doesntContain('cache')));

    ($this->as)(['settings.manage']);
    $this->get('/admin/settings')->assertInertia($codes(fn (Collection $codes): bool => $codes->contains('cache')));
});

it('làm mới một trang: mọi biến thể của trang đó dựng lại, trang khác giữ nguyên', function (Closure $url) {
    ($this->warm)($this->product, $this->product.'?sku=1', '/thuong-hieu');
    ($this->as)(['settings.cache']);

    $this->post("{$this->url}/page", ['url' => $url->call($this)])->assertSessionHasNoErrors()->assertSessionHas('success');

    ($this->view)($this->product)->assertHeader('X-Vani-Cache', 'MISS');
    ($this->view)($this->product.'?sku=1')->assertHeader('X-Vani-Cache', 'MISS');
    ($this->view)('/thuong-hieu')->assertHeader('X-Vani-Cache', 'HIT');
    expect(AuditLog::query()->where('action', 'settings.cache_page_cleared')->sole()->changes['path'])->toBe($this->product);
})->with([
    'địa chỉ đầy đủ kèm tham số theo dõi' => [fn () => url($this->product).'/?utm_source=zalo#anh'],
    'chỉ đường dẫn' => [fn () => $this->product],
]);

it('từ chối địa chỉ ngoài cửa hàng, trang không có cache, trang không tồn tại', function (string $url, string $message) {
    ($this->as)(['settings.cache']);

    $this->post("{$this->url}/page", ['url' => $url])->assertSessionHasErrors(['url' => __("extension::messages.{$message}")]);
    expect(AuditLog::query()->where('action', 'settings.cache_page_cleared')->exists())->toBeFalse();
})->with([
    ['https://cua-hang-khac.example/san-pham/ao', 'cache_page_other_site'],
    ['/gio-hang', 'cache_page_not_public'],
    ['/admin/operations', 'cache_page_not_public'],
    ['/khong/co/trang/nay', 'cache_page_not_public'],
    ['http://', 'cache_page_invalid'],
]);

it('làm mới một loại trang: chỉ loại đó dựng lại', function (string $group, string $changed) {
    $pages = ['home' => '/', 'product' => $this->product, 'listing' => '/tim-kiem', 'api' => '/api/storefront/v1/products/'.$this->s->product->slug];
    ($this->warm)(...array_values($pages));
    ($this->as)(['settings.cache']);

    $this->post("{$this->url}/parts", ['keys' => [$group]])->assertSessionHasNoErrors()->assertSessionHas('success');

    auth('staff')->logout();
    $this->flushSession();
    foreach ($pages as $kind => $path) {
        expect([$kind, ($this->view)($path)->headers->get('X-Vani-Cache')])->toBe([$kind, $kind === $changed ? 'MISS' : 'HIT']);
    }
    expect(AuditLog::query()->where('action', 'settings.cache_parts_cleared')->sole()->changes['cache_groups'])->toBe([$group]);
})->with([['pages.home', 'home'], ['pages.product', 'product'], ['pages.api', 'api']]);

it('làm mới dữ liệu đã nhớ: đọc lại từ database và dựng lại trang', function () {
    app(Settings::class)->set('core', 'store.name', 'Tên cũ');
    PluginRecord::query()->create(['id' => 'vani.wishlist', 'version' => '1.0.0', 'status' => PluginStatus::Disabled, 'installed_at' => now()]);
    PluginActivation::forgetCache();
    ($this->warm)($this->product);
    app()->forgetScopedInstances();
    expect(app(Settings::class)->get('core', 'store.name'))->toBe('Tên cũ')->and(app(PluginActivation::class)->isActive('vani.wishlist'))->toBeFalse();
    // Sửa thẳng database (khôi phục bản sao lưu, sửa tay): cache không tự biết.
    DB::table('settings')->where('key', 'store.name')->update(['value' => json_encode('Tên mới')]);
    DB::table('plugins')->where('id', 'vani.wishlist')->update(['status' => 'enabled']);
    ($this->as)(['settings.cache']);

    $this->post("{$this->url}/parts", ['keys' => ['settings', 'plugins', 'catalog.listing']])->assertSessionHas('success');

    app()->forgetScopedInstances();
    expect(app(Settings::class)->get('core', 'store.name'))->toBe('Tên mới')->and(app(PluginActivation::class)->isActive('vani.wishlist'))->toBeTrue();
    ($this->view)($this->product)->assertHeader('X-Vani-Cache', 'MISS');
});

it('một phần lỗi không chặn phần khác và không báo là đã xong', function () {
    app(CacheGroups::class)->define(new CacheGroup('test.broken', 'Phần hỏng', 'x', CacheGroup::DATA, fn () => throw new RuntimeException('hỏng')));
    ($this->warm)($this->product);
    ($this->as)(['settings.cache']);

    $this->post("{$this->url}/parts", ['keys' => ['test.broken', 'pages.all']])->assertSessionHas('error', __('extension::messages.cache_groups_failed', ['groups' => 'Phần hỏng']));

    ($this->view)($this->product)->assertHeader('X-Vani-Cache', 'MISS');
    expect(AuditLog::query()->where('action', 'settings.cache_parts_cleared')->sole()->changes['cache_groups'])->toBe(['pages.all']);
    $this->post("{$this->url}/parts", ['keys' => ['khong.co']])->assertSessionHasErrors('keys');
});

it('lịch máy chủ dừng: thấy cảnh báo và số thay đổi đang chờ, áp dụng ngay được', function () {
    ($this->warm)($this->product);
    app(PageCacheInvalidator::class)->invalidate('product:'.$this->s->product_id);
    app(BatchedPageCacheInvalidator::class)->flushBuffer();
    Cache::put(BatchedPageCacheInvalidator::PROCESSED_AT_KEY, now()->subMinutes(10)->getTimestamp(), 3600);
    ($this->as)(['settings.cache']);

    $this->get($this->url)->assertInertia(fn (Assert $page) => $page->where('status.pending', 1)->where('status.late', true));
    $this->post("{$this->url}/pending")->assertSessionHas('success', __('extension::messages.cache_pending_applied', ['count' => 1]));
    $this->get($this->url)->assertInertia(fn (Assert $page) => $page->where('status.pending', 0)->where('status.late', false));

    ($this->view)($this->product)->assertHeader('X-Vani-Cache', 'MISS');
});

it('kho cache hỏng: trang vẫn mở và báo hỏng, thao tác báo lỗi thay vì báo đã xong', function () {
    ($this->as)(['settings.cache']);
    config(['cache.stores.hong' => ['driver' => 'database', 'table' => 'bang_khong_co', 'connection' => null], 'cache.default' => 'hong']);

    $this->get($this->url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('status.healthy', false)->where('status.store', 'hong'));
    $this->post("{$this->url}/parts", ['keys' => ['pages.all']])->assertSessionHasErrors('business');
    $this->post("{$this->url}/page", ['url' => $this->product])->assertSessionHasErrors('business');
});

it('mỗi phần có tên và mô tả ở cả hai ngôn ngữ; mã trùng bị từ chối', function () {
    foreach (app(CacheGroupRegistry::class)->all() as $group) {
        foreach (['vi', 'en'] as $locale) {
            expect(__($group->label, [], $locale))->not->toBe($group->label)->and(__($group->description, [], $locale))->not->toBe($group->description);
        }
    }
    app(CacheGroups::class)->define(new CacheGroup('pages.all', 'x', 'x', CacheGroup::PAGES, fn () => null));
})->throws(LogicException::class);
