<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Modules\Cart\Application\CartViewBuilder;
use Modules\Catalog\Application\Products\ProductLinkService;
use Modules\Catalog\Application\Products\StorefrontProductQuery;
use Modules\Catalog\Contracts\CatalogLookup;
use Modules\Extension\Application\Plugins\ManifestRepository;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Application\Plugins\PluginAssets;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Domain\Plugin\PluginStatus;
use Modules\Extension\Persistence\Models\PluginRecord;
use Modules\Storefront\Contracts\SharedPageData;
use Tests\Support\SampleMarket\SampleMarket;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        // CI chạy thêm một lượt với cache trên Redis (stabilization R2): Redis không tự reset giữa test như store `array`.
        if (config('cache.default') === 'redis') {
            $this->app['cache']->store()->flush();
        }

        $traits = class_uses_recursive($this);
        if (in_array(RefreshDatabase::class, $traits, true)) {
            $this->enableBundledPlugins();
        } elseif (in_array(DatabaseTruncation::class, $traits, true)) {
            // Concurrency test: tiến trình con boot app mới → cần bản ghi plugin + file cache nạp provider.
            $this->enableBundledPlugins();
            $this->app->make(PluginManager::class)->rebuildCache();
        }
    }

    /**
     * Test bật plugin qua PluginManager ghi file cache plugin (`VANI_PLUGINS_CACHE`); file đó nạp lại provider ở mọi lần boot
     * app sau — test kế tiếp (cùng tiến trình hay lần chạy sau) thấy route/hook của plugin không bật cho nó (§6b L70).
     * Chỉ xoá file trong `storage/framework/testing`, không đụng cache thật.
     */
    protected function tearDown(): void
    {
        $cache = (string) $this->app->make('config')->get('vanishop.plugins.cache');
        $testing = $this->app->storagePath('framework/testing').DIRECTORY_SEPARATOR;
        parent::tearDown();
        if (str_starts_with($cache, $testing) && is_file($cache)) {
            @unlink($cache);
        }
    }

    /**
     * Mỗi request production chạy trong tiến trình PHP-FPM sạch; test gửi nhiều request trong một tiến trình. Bỏ bộ nhớ
     * theo request (giỏ đã dựng, dữ liệu trang dùng chung, sản phẩm và liên kết đã tra) trước mỗi request để request sau
     * không dùng dữ liệu của request trước khi test sửa giá/tồn/giỏ/sản phẩm thẳng trong DB.
     *
     * @param  array<string, mixed>  $parameters
     * @param  array<string, mixed>  $cookies
     * @param  array<string, mixed>  $files
     * @param  array<string, mixed>  $server
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        foreach ([CartViewBuilder::class, SharedPageData::class, StorefrontProductQuery::class, ProductLinkService::class, CatalogLookup::class] as $memo) {
            $this->app->forgetInstance($memo);
        }
        // Route giữ controller đã dựng (cùng các service nó nhận) qua mọi request của một app.
        foreach ($this->app['router']->getRoutes() as $route) {
            $route->flushController();
        }

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    /**
     * Cho test dùng `travel()` để vượt TTL của cache: TTL trên Redis chạy theo đồng hồ thật, không theo thời gian giả
     * của Carbon, nên lượt chạy CI với `CACHE_STORE=redis` phải quay về store `array` ở các test này.
     */
    protected function useArrayCache(): void
    {
        config(['cache.default' => 'array']);
        $this->app->forgetInstance('cache.store');
    }

    /**
     * `migrate:fresh` đầu phiên test chạy cả migration của mọi plugin trong mã nguồn: khi test cài plugin, bảng
     * đã có nên không chạy DDL giữa transaction của test (MySQL tự commit khi gặp DDL → mất savepoint của RefreshDatabase).
     */
    public function createApplication(): Application
    {
        // Test không ghi vào cache plugin / public/plugins / dấu opcache thật. Chạy song song (`--parallel`): mỗi tiến trình một file cache
        // plugin và một thư mục tài nguyên plugin — tiến trình khác xoá/ghi chung giữa lúc tiến trình này `require` file
        // hay publish thư mục sẽ làm test lỗi ngẫu nhiên (§6b L83). Tiến trình con của Concurrency kế thừa biến môi trường.
        $token = getenv('TEST_TOKEN');
        $suffix = is_string($token) && $token !== '' ? "-{$token}" : '';
        $testing = dirname(__DIR__).'/storage/framework/testing';
        if (self::servesPluginAssets()) {
            // Test trình duyệt: server của Pest chỉ phục vụ file trong public/ — tài nguyên plugin publish vào thư mục test
            // riêng dưới public/ (gitignore), không ghi vào public/plugins của môi trường dev.
            self::setTestEnv('VANI_PLUGINS_ASSETS_PATH', dirname(__DIR__)."/public/plugins-testing{$suffix}");
            self::setTestEnv('VANI_PLUGINS_ASSETS_URL', "/plugins-testing{$suffix}");
        } else {
            self::setTestEnv('VANI_PLUGINS_ASSETS_PATH', "{$testing}/plugin-assets{$suffix}");
            self::clearTestEnv('VANI_PLUGINS_ASSETS_URL');
        }
        self::setTestEnv('VANI_OPCACHE_STAMP_PATH', "{$testing}/opcache-stamp{$suffix}");
        if ($suffix !== '') {
            self::setTestEnv('VANI_PLUGINS_CACHE', "storage/framework/testing/vanishop-plugins{$suffix}.php");
        }

        $app = parent::createApplication();
        $migrator = $app->make('migrator');
        foreach ($app->make(ManifestRepository::class)->all() as $manifest) {
            if (is_dir($manifest->path.'/Database/migrations')) {
                $migrator->path($manifest->path.'/Database/migrations');
            }
        }

        return $app;
    }

    /**
     * Như sau `vani:install`: plugin hệ thống (COD, chuyển khoản, phí giao…) đã cài + bật (ADR-029);
     * địa chỉ, thuế, số điện thoại của thị trường lấy từ plugin thị trường nếu có mã, không thì từ `SampleMarket` (ADR-064). Ghi thẳng bản ghi + nạp provider cho nhanh, không qua PluginManager (không audit, không ghi cache file).
     */
    protected function enableBundledPlugins(): void
    {
        foreach ($this->app->make(ManifestRepository::class)->all() as $manifest) {
            $installed = $manifest->isSystem() || SampleMarket::replacedBy($manifest->id);
            if (! $installed || ! in_array($manifest->id, $this->bundledPlugins() ?? [$manifest->id], true)) {
                continue;
            }

            PluginRecord::query()->create([
                'id' => $manifest->id,
                'version' => $manifest->version,
                'status' => PluginStatus::Enabled,
                'installed_at' => now(),
            ]);
            $this->app->register($manifest->provider);
            if (self::servesPluginAssets()) {
                // Trình duyệt tải JS/CSS của plugin hệ thống như sau `vani:install`.
                $this->app->make(PluginAssets::class)->publish($manifest);
            }
        }

        if ($this->bundledPlugins() === null) {
            SampleMarket::register($this->app);
        }
        PluginActivation::forgetCache();
        $this->app->make(PluginActivation::class)->flush();
    }

    /**
     * Plugin hệ thống được cài trong test; null = tất cả. Trait `OnlyShippingAndCodPlugins` thu hẹp danh sách.
     *
     * @return list<string>|null
     */
    protected function bundledPlugins(): ?array
    {
        return null;
    }

    private static function setTestEnv(string $name, string $value): void
    {
        putenv("{$name}={$value}");
        $_ENV[$name] = $_SERVER[$name] = $value;
    }

    private static function clearTestEnv(string $name): void
    {
        putenv($name);
        unset($_ENV[$name], $_SERVER[$name]);
    }

    /** Test trình duyệt thật (tests/Browser, Tests/Browser của plugin): trang tải tài nguyên plugin qua HTTP. */
    private static function servesPluginAssets(): bool
    {
        return preg_match('/^P\\\\(.+\\\\)?tests\\\\Browser\\\\/i', static::class) === 1;
    }
}
