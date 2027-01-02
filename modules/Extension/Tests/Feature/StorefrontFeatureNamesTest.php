<?php

/*
| ADR-065: client thấy tên tính năng (`storefront.feature` trong manifest), không thấy id plugin.
*/

use Illuminate\Support\Facades\Route;
use Modules\Extension\Application\Plugins\PluginLoader;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Application\Plugins\PluginOperationFailed;
use Modules\Extension\Contracts\AccountPages;
use Modules\Extension\Contracts\PluginDirectory;
use Modules\Extension\Domain\Plugin\InvalidManifest;
use Modules\Extension\Domain\Plugin\PluginManifest;
use Modules\Extension\Domain\Plugin\StorefrontDeclaration;
use Modules\Extension\Tests\Fixtures\FixturePlugins;
use Modules\Extension\Tests\Fixtures\StorefrontFeaturePluginProvider;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

require_once __DIR__.'/../Fixtures/FixturePlugins.php';

/** Cài và bật plugin giả `fixture.storefront` với khai báo `storefront` cho trước (null = chưa khai). */
function namedPlugin(?array $storefront): void
{
    FixturePlugins::install(['Storefront' => ['id' => 'fixture.storefront', 'provider' => StorefrontFeaturePluginProvider::class, ...($storefront === null ? [] : ['storefront' => $storefront])]]);
    app(CurrentContext::class)->set(ContextScope::system('test'));
    app(PluginManager::class)->install('fixture.storefront');
    app(PluginManager::class)->enable('fixture.storefront');
    app()->forgetInstance(PluginLoader::class);
    app(PluginLoader::class)->load();
    app(AccountPages::class)->add('fixture.storefront', 'viewed', 'storefront::labels.account_orders', 'storefront.account.orders');
}

it('client thấy tên tính năng đã khai, không thấy id plugin', function () {
    namedPlugin(['feature' => 'recently_seen', 'refreshes' => ['products']]);

    $store = $this->getJson('/api/storefront/v1/store')->assertOk();
    $plugins = app(PluginDirectory::class);
    expect(array_keys($store->json('data.features')))->toBe(['recently_seen'])
        ->and($store->json('data.account_pages.0.feature'))->toBe('recently_seen')
        ->and($store->getContent())->not->toContain('fixture.storefront')
        ->and($plugins->pluginOf('recently_seen'))->toBe('fixture.storefront')
        ->and($plugins->storefrontResources('fixture.storefront'))->toBe(['recently-seen', 'products']);
});

it('plugin chưa khai tên vẫn chạy: khoá là id plugin, webhook làm mới tất cả', function () {
    namedPlugin(null);

    $plugins = app(PluginDirectory::class);
    expect(array_keys($this->getJson('/api/storefront/v1/store')->assertOk()->json('data.features')))->toBe(['fixture.storefront'])
        ->and($plugins->pluginOf('fixture.storefront'))->toBe('fixture.storefront')
        ->and($plugins->storefrontResources('fixture.storefront'))->toBeNull();
});

it('đường dẫn theo tên tính năng, chưa khai thì ở /x/<plugin>; tên route không đổi', function (?array $storefront, string $uri) {
    $root = FixturePlugins::install(['Storefront' => ['id' => 'fixture.storefront', 'provider' => StorefrontFeaturePluginProvider::class, ...($storefront === null ? [] : ['storefront' => $storefront])]]);
    file_put_contents("{$root}/api.php", "<?php\n\nIlluminate\\Support\\Facades\\Route::get('items', fn () => [])->name('items');\n");
    (fn () => $this->storefrontRoutes("{$root}/api.php"))->call(new StorefrontFeaturePluginProvider(app()));

    expect(Route::getRoutes()->getByName('api.storefront.x.fixture-storefront.items')?->uri())->toBe($uri);
})->with([
    'đã khai' => [['feature' => 'recently_seen'], 'api/storefront/v1/recently-seen/items'],
    'chưa khai' => [null, 'api/storefront/v1/x/fixture-storefront/items'],
]);

it('không cho cài plugin trùng tên tính năng với plugin đã cài, kể cả plugin đó đang tắt (route của nó vẫn được đăng ký)', function () {
    FixturePlugins::install([
        'One' => ['id' => 'fixture.one', 'storefront' => ['feature' => 'ratings']],
        'Two' => ['id' => 'fixture.two', 'storefront' => ['feature' => 'ratings']],
    ]);
    app(CurrentContext::class)->set(ContextScope::system('test'));
    app(PluginManager::class)->install('fixture.one');

    app(PluginManager::class)->install('fixture.two');
})->throws(PluginOperationFailed::class, 'feature_conflict');

it('từ chối khai báo storefront sai', function (mixed $storefront, string $reason) {
    expect(fn () => PluginManifest::fromArray(['id' => 'a.b', 'name' => 'a', 'version' => '1.0.0', 'kind' => 'feature', 'provider' => 'X', 'requires' => ['extension_api' => '^1.0'], 'storefront' => $storefront], '/p'))
        ->toThrow(InvalidManifest::class, $reason);
})->with([
    'thiếu tên' => [[], 'storefront.feature'],
    'tên có dấu chấm' => [['feature' => 'acme.reviews'], 'storefront.feature'],
    'trùng đường dẫn Core' => [['feature' => 'products'], 'trùng đường dẫn'],
    'trùng chỗ dành cho plugin chưa khai tên' => [['feature' => 'x'], 'trùng đường dẫn'],
    'tài nguyên làm mới không có' => [['feature' => 'reviews', 'refreshes' => ['home']], 'storefront.refreshes'],
]);

it('danh sách đoạn đường dẫn của Core khớp route thật', function () {
    $segments = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route): bool => str_starts_with($route->uri(), 'api/storefront/v1/') && ! str_starts_with((string) $route->getName(), 'api.storefront.x.'))
        ->map(fn ($route): string => explode('/', $route->uri())[3])->unique()->sort()->values()->all();

    expect($segments)->toBe(StorefrontDeclaration::CORE_RESOURCES);
});
