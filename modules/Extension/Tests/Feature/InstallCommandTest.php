<?php

use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Modules\Extension\Application\Hooks\HookRegistry;
use Modules\Extension\Application\Plugins\ManifestRepository;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Application\Plugins\PluginDoctor;
use Modules\Extension\Application\Plugins\PluginLoader;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Application\Plugins\PluginStateCache;
use Modules\Extension\Domain\Hooks\HookDefinition;
use Modules\Extension\Domain\Hooks\HookType;
use Modules\Extension\Domain\Plugin\PluginStatus;
use Modules\Extension\Persistence\Models\PluginRecord;
use Modules\Extension\Tests\Fixtures\FixturePlugins;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

require_once __DIR__.'/../Fixtures/FixturePlugins.php';

const BUNDLED = ['vani.bank-transfer', 'vani.cms', 'vani.cod', 'vani.compliance-vn', 'vani.phone-vn', 'vani.provinces-vn', 'vani.shipping-flat-rate', 'vani.storefront-extras', 'vani.tax-vn-vat', 'vani.tiptap-editor'];

beforeEach(function () {
    app(CurrentContext::class)->set(ContextScope::system('test'));
    // Hệ thống mới: chưa cài plugin nào.
    PluginRecord::query()->delete();
    PluginActivation::forgetCache();
    app(PluginActivation::class)->flush();
});

it('doctor báo extension point bắt buộc thiếu implementation khi chưa cài plugin hệ thống', function () {
    $missing = collect(app(PluginDoctor::class)->diagnose())->where('code', 'required_extension_missing');

    expect($missing->pluck('plugin')->unique()->all())->toBe(['core'])
        ->and($missing->pluck('message')->implode(' '))->toContain('vani.payment.gateways')->toContain('vani.checkout.shipping_providers')
        // Hệ thống đang chạy được nâng Core có plugin hệ thống mới: doctor nhắc chạy vani:install.
        ->and(collect(app(PluginDoctor::class)->diagnose())->where('code', 'bundled_not_installed')->pluck('plugin')->sort()->values()->all())->toBe(BUNDLED);
});

it('vani:install dừng trước khi cài plugin nếu migrate trả lỗi', function () {
    app(Kernel::class)->registerCommand(new class extends Command
    {
        protected $signature = 'migrate {--force}';

        public function handle(): int
        {
            return self::FAILURE;
        }
    });

    $this->artisan('vani:install')->assertFailed();

    expect(PluginRecord::query()->count())->toBe(0);
});

it('vani:install cài + bật plugin hệ thống, chạy lại không đổi gì; plugin đã tắt có chủ đích giữ nguyên', function () {
    $this->artisan('vani:install', ['--no-migrate' => true])
        ->expectsOutputToContain('Đã cài + bật: vani.bank-transfer, vani.cms, vani.cod, vani.compliance-vn, vani.phone-vn, vani.provinces-vn, vani.shipping-flat-rate, vani.storefront-extras, vani.tax-vn-vat, vani.tiptap-editor.')
        ->assertSuccessful();

    expect(PluginRecord::query()->where('status', PluginStatus::Enabled)->orderBy('id')->pluck('id')->all())->toBe(BUNDLED)
        ->and(collect(app(PluginDoctor::class)->diagnose())->where('code', 'required_extension_missing')->all())->toBe([])
        // Kho mặc định để cửa hàng mới bán được ngay (Inventory, gọi theo tên lệnh).
        ->and(DB::table('locations')->pluck('code')->all())->toBe(['KHO-CHINH']);

    PluginRecord::query()->whereKey('vani.tax-vn-vat')->update(['status' => PluginStatus::Disabled]);
    $this->artisan('vani:install', ['--no-migrate' => true])->expectsOutputToContain('đã được cài từ trước')->assertSuccessful();
    expect(PluginRecord::query()->find('vani.tax-vn-vat')->status)->toBe(PluginStatus::Disabled);
});

it('vani:install cài + bật thêm plugin ở VANI_INSTALL_PLUGINS theo thứ tự phụ thuộc; chạy lại không đổi gì; id lạ → báo lỗi', function () {
    $root = FixturePlugins::write(['Base' => ['id' => 'fixture.base'], 'Child' => ['id' => 'fixture.child', 'requires' => ['vanishop' => '^0.5', 'plugins' => ['fixture.base' => '^1.0']]]]);
    $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($root));
    app()->instance(ManifestRepository::class, new ManifestRepository(base_path('custom/plugin-base'), $root));
    app(HookRegistry::class)->declare(new HookDefinition('test.greeting', HookType::Filter, true, '0.1'));
    config(['vanishop.install.plugins' => ['fixture.child', 'fixture.base']]);

    $this->artisan('vani:install', ['--no-migrate' => true])
        ->expectsOutputToContain('vani.tax-vn-vat, vani.tiptap-editor, fixture.base, fixture.child.')
        ->assertSuccessful();
    expect(PluginRecord::query()->whereKey(['fixture.child', 'fixture.base'])->pluck('status')->map->value->all())->toBe(['enabled', 'enabled']);

    $this->artisan('vani:install', ['--no-migrate' => true])->expectsOutputToContain('đã được cài từ trước')->assertSuccessful();

    config(['vanishop.install.plugins' => ['vani.khong-co']]);
    $this->artisan('vani:install', ['--no-migrate' => true])->expectsOutputToContain('Không có plugin trong mã nguồn: vani.khong-co')->assertFailed();
});

it('vani:install ở thư mục release mới: plugin đã bật trong DB nhưng chưa có cache nạp plugin → dựng cache, không báo thiếu extension point', function () {
    $manifests = app(ManifestRepository::class);
    foreach (BUNDLED as $id) {
        PluginRecord::query()->create(['id' => $id, 'version' => $manifests->find($id)?->version, 'status' => PluginStatus::Enabled, 'installed_at' => now()]);
    }
    $path = sys_get_temp_dir().'/vani-release-'.bin2hex(random_bytes(6)).'.php';
    app()->instance(PluginStateCache::class, new PluginStateCache(new Filesystem, $path));
    app()->forgetInstance(PluginLoader::class);
    $this->beforeApplicationDestroyed(fn () => File::delete($path));

    $this->artisan('vani:install', ['--no-migrate' => true])->doesntExpectOutputToContain('required_extension_missing')->assertSuccessful();

    // Lệnh chạy sau ở tiến trình khác (vani:plugin:doctor) nạp plugin từ file này.
    expect(array_column(app(PluginStateCache::class)->read(), 'id'))->toEqualCanonicalizing(BUNDLED);
});

it('vani:install dừng trước migrate khi release thiếu mã của plugin đang bật (ADR-063); plugin đã tắt không chặn', function () {
    $this->artisan('vani:install', ['--no-migrate' => true])->assertSuccessful();
    PluginRecord::query()->create(['id' => 'fixture.gone', 'version' => '1.0.0', 'status' => PluginStatus::Enabled, 'installed_at' => now()]);
    $migrated = false;
    Event::listen(MigrationsStarted::class, function () use (&$migrated): void {
        $migrated = true;
    });

    $this->artisan('vani:install')->expectsOutputToContain('thiếu mã nguồn: fixture.gone.')->assertFailed();
    expect($migrated)->toBeFalse();

    // Tắt được dù không còn mã nguồn; sau đó doctor vẫn báo nhưng không còn dừng trước migrate.
    $this->artisan('vani:plugin:disable', ['plugin' => 'fixture.gone'])->assertSuccessful();
    expect(app(PluginManager::class)->runningWithoutSource())->toBe([]);
});
