<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Extension\Application\Plugins\ManifestRepository;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Domain\Plugin\PluginStatus;
use Modules\Extension\Persistence\Models\PluginRecord;
use Modules\Extension\Tests\Fixtures\FixturePlugins;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Identity\Persistence\Models\AuditLog;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Contracts\Data\SettingDefinition;
use Modules\Shared\Contracts\Settings;

require_once __DIR__.'/../Fixtures/FixturePlugins.php';

it('liệt kê plugin tìm thấy trong custom/plugin', function () {
    $staff = StaffUser::factory()->withPermissions(['admin.access', 'extension.plugins.view'])->create();

    $this->actingAs($staff, 'staff')
        ->get('/admin/plugins')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Extension::Plugins/Index')
            ->where('plugins', fn (iterable $plugins): bool => collect($plugins)
                ->contains('id', 'vani.wishlist')
                && collect($plugins)->every(fn (array $plugin): bool => $plugin['status'] === ($plugin['bundled'] ? 'enabled' : 'discovered'))
                && collect($plugins)->where('bundled', true)->pluck('id')->sort()->values()->all() === ['vani.bank-transfer', 'vani.cms', 'vani.cod', 'vani.compliance-vn', 'vani.phone-vn', 'vani.provinces-vn', 'vani.shipping-flat-rate', 'vani.storefront-extras', 'vani.tax-vn-vat', 'vani.tiptap-editor']));
});

it('cần quyền extension.plugins.view', function () {
    $staff = StaffUser::factory()->withPermissions(['admin.access'])->create();

    $this->actingAs($staff, 'staff')->get('/admin/plugins')->assertForbidden();
});

it('trang chi tiết và vani:plugin:hooks cho thấy plugin đóng góp gì ngoài hook: extension point, domain event', function () {
    $staff = StaffUser::factory()->withPermissions(['admin.access', 'extension.plugins.view'])->create();

    $this->actingAs($staff, 'staff')->get('/admin/plugins/vani.cod')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('plugin.contributions.extension_points', fn (iterable $points): bool => collect($points)->contains(fn (array $point): bool => $point === ['tag' => 'vani.payment.gateways', 'implementation' => 'CodGateway']))
            ->where('plugin.contributions.events', fn (iterable $events): bool => collect($events)->contains('OrderPlaced')));

    expect(Artisan::call('vani:plugin:hooks', ['plugin' => 'vani.cod']))->toBe(0)
        ->and(Artisan::output())->toContain('vani.payment.gateways')->toContain('CodGateway')->toContain('OrderPlaced');
});

/*
| Admin → Plugin (plugin-system §5b): danh sách có mô tả/icon, chi tiết, thao tác vòng đời qua PluginManager, cấu hình riêng.
*/
describe('quản lý plugin trên Admin', function () {
    beforeEach(function () {
        $this->root = FixturePlugins::install([
            'Greeting' => ['id' => 'fixture.greeting', 'description' => ['vi' => 'Lời chào cho khách', 'en' => 'Greets customers'], 'author' => 'Owner', 'icon' => 'icon.svg'],
            'Base' => ['id' => 'fixture.base'],
            'Child' => ['id' => 'fixture.child', 'requires' => ['vanishop' => '^0.5', 'plugins' => ['fixture.base' => '^1.0']]],
            'Future' => ['id' => 'fixture.future', 'requires' => ['vanishop' => '^9.0']],
            'BadIcon' => ['id' => 'fixture.bad-icon', 'icon' => '../../.env'],
        ]);
        File::put("{$this->root}/Greeting/icon.svg", '<svg xmlns="http://www.w3.org/2000/svg"/>');
        $this->manager = StaffUser::factory()->withPermissions(['admin.access', 'extension.plugins.view', 'extension.plugins.manage', 'settings.manage'])->create();
        $this->actingAs($this->manager, 'staff');
    });

    afterEach(function () {
        File::deleteDirectory($this->root);
    });

    it('danh sách: mô tả theo ngôn ngữ, tác giả, icon; manifest có icon ra ngoài thư mục plugin bị loại', function () {
        $this->get('/admin/plugins')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('plugins.3.id', 'fixture.greeting')
            ->where('plugins.3.description', 'Lời chào cho khách')
            ->where('plugins.3.author', 'Owner')
            ->where('plugins.3.has_icon', true)
            ->where('plugins.3.status', 'discovered')
            ->where('invalid', fn (mixed $invalid) => str_contains((string) collect($invalid)->first(), 'icon')));

        $this->get('/admin/plugins/fixture.greeting/icon')->assertOk()
            ->assertHeader('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; sandbox");
        $this->get('/admin/plugins/fixture.base/icon')->assertNotFound();
    });

    it('chi tiết: phụ thuộc, plugin phụ thuộc ngược, lý do không cài được, thao tác theo trạng thái', function () {
        $this->get('/admin/plugins/fixture.future')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Extension::Plugins/Show')
            ->where('plugin.actions', ['install'])
            ->where('plugin.problems', fn (mixed $problems) => collect($problems)->contains(fn (string $message): bool => str_contains($message, '^9.0'))));

        app(PluginManager::class)->install('fixture.base');
        app(PluginManager::class)->enable('fixture.base');
        app(PluginManager::class)->install('fixture.child');

        $this->get('/admin/plugins/fixture.base')->assertInertia(fn (Assert $page) => $page
            ->where('plugin.dependents', ['fixture.child'])->where('plugin.actions', ['disable'])->where('canManage', true));
        $this->get('/admin/plugins/fixture.child')->assertInertia(fn (Assert $page) => $page
            ->where('plugin.requires_plugins.0', ['id' => 'fixture.base', 'constraint' => '^1.0', 'name' => 'fixture.base', 'status' => 'enabled'])
            ->where('plugin.actions', ['enable', 'uninstall']));
        $this->get('/admin/plugins/khong.ton-tai')->assertNotFound();
    });

    it('cài → bật → tắt → gỡ từ Admin, cùng audit với CLI', function () {
        $this->post('/admin/plugins/fixture.greeting/install')->assertSessionHas('success');
        $this->post('/admin/plugins/fixture.greeting/enable')->assertSessionHas('success');
        expect(PluginRecord::query()->find('fixture.greeting')->status)->toBe(PluginStatus::Enabled);

        $this->post('/admin/plugins/fixture.greeting/disable', ['mode' => 'normal'])->assertSessionHas('success');
        $this->post('/admin/plugins/fixture.greeting/uninstall', ['purge' => false])->assertRedirect('/admin/plugins');

        expect(PluginRecord::query()->find('fixture.greeting'))->toBeNull()
            ->and(AuditLog::query()->where('subject_id', 'fixture.greeting')->pluck('action')->all())
            ->toBe(['extension.plugin.installed', 'extension.plugin.enabled', 'extension.plugin.disabled', 'extension.plugin.uninstalled']);
    });

    it('cài và kích hoạt phụ thuộc trước, tắt và gỡ theo chiều ngược lại, giữ dữ liệu khi gỡ hàng loạt', function () {
        FixturePlugins::withMigration($this->root, 'Base');
        $ids = ['fixture.child', 'fixture.base'];

        foreach (['install', 'enable', 'disable', 'uninstall'] as $action) {
            $ordered = in_array($action, ['install', 'enable'], true) ? array_reverse($ids) : $ids;
            $this->post('/admin/plugins/bulk', ['action' => $action, 'ids' => $ids, 'purge' => true])
                ->assertRedirect('/admin/plugins')
                ->assertInertiaFlash('pluginBulkResult', ['action' => $action, 'completed' => $ordered, 'skipped' => [], 'failed' => []]);

            if ($action === 'install') {
                DB::table('plg_fixture_items')->insert(['id' => 42]);
            }
        }

        $this->assertDatabaseMissing('plugins', ['id' => 'fixture.child']);
        $this->assertDatabaseMissing('plugins', ['id' => 'fixture.base']);
        $this->assertDatabaseHas('plg_fixture_items', ['id' => 42]);
        expect(AuditLog::query()->where('subject_id', 'fixture.base')->orderBy('id')->pluck('action')->all())
            ->toBe(['extension.plugin.installed', 'extension.plugin.enabled', 'extension.plugin.disabled', 'extension.plugin.uninstalled']);
    });

    it('báo từng plugin lỗi hoặc bị bỏ qua và hoàn thành các plugin còn lại', function () {
        app(PluginManager::class)->install('fixture.greeting');

        $this->post('/admin/plugins/bulk', [
            'action' => 'install', 'ids' => ['fixture.greeting', 'fixture.future', 'fixture.base', 'fixture.unknown'],
        ])->assertRedirect('/admin/plugins')
            ->assertInertiaFlash('pluginBulkResult.completed', ['fixture.base'])
            ->assertInertiaFlash('pluginBulkResult.skipped', ['fixture.greeting'])
            ->assertInertiaFlash('pluginBulkResult.failed.0.id', 'fixture.unknown')
            ->assertInertiaFlash('pluginBulkResult.failed.1.id', 'fixture.future');
        $this->assertDatabaseHas('plugins', ['id' => 'fixture.base', 'status' => 'installed']);
        $this->assertDatabaseMissing('plugins', ['id' => 'fixture.future']);
    });

    it('nâng cấp hàng loạt: phụ thuộc nâng trước, bỏ qua plugin đã mới nhất hoặc chưa cài', function () {
        foreach (['fixture.base', 'fixture.child', 'fixture.greeting'] as $id) {
            app(PluginManager::class)->install($id);
        }
        FixturePlugins::withMigration($this->root, 'Base');
        foreach (['Base' => [], 'Child' => ['requires' => ['vanishop' => '^0.5', 'plugins' => ['fixture.base' => '^1.1']]]] as $directory => $changes) {
            $path = "{$this->root}/{$directory}/vanishop.json";
            File::put($path, json_encode([...json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR), 'version' => '1.1.0', ...$changes], JSON_THROW_ON_ERROR));
        }
        app()->instance(ManifestRepository::class, new ManifestRepository($this->root));

        $this->get('/admin/plugins')->assertInertia(fn (Assert $page) => $page->where('plugins', fn (iterable $plugins): bool => collect($plugins)
            ->filter(fn (array $plugin): bool => in_array('upgrade', $plugin['actions'], true))->pluck('id')->sort()->values()->all() === ['fixture.base', 'fixture.child']));

        $this->post('/admin/plugins/bulk', ['action' => 'upgrade', 'ids' => ['fixture.child', 'fixture.greeting', 'fixture.base', 'fixture.future']])
            ->assertRedirect('/admin/plugins')
            ->assertInertiaFlash('pluginBulkResult', ['action' => 'upgrade', 'completed' => ['fixture.base', 'fixture.child'], 'skipped' => ['fixture.greeting', 'fixture.future'], 'failed' => []]);

        expect(PluginRecord::query()->whereKey(['fixture.base', 'fixture.child', 'fixture.greeting'])->pluck('version', 'id')->all())
            ->toEqual(['fixture.base' => '1.1.0', 'fixture.child' => '1.1.0', 'fixture.greeting' => '1.0.0'])
            ->and(Schema::hasTable('plg_fixture_items'))->toBeTrue()
            ->and(AuditLog::query()->where('action', 'extension.plugin.upgraded')->orderBy('id')->pluck('subject_id')->all())->toBe(['fixture.base', 'fixture.child']);
    });

    it('báo lỗi cho các plugin trong vòng phụ thuộc và vẫn cài plugin độc lập', function () {
        foreach (['Base' => 'fixture.child', 'Child' => 'fixture.base'] as $directory => $dependency) {
            $path = "{$this->root}/{$directory}/vanishop.json";
            $manifest = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);
            $manifest['requires']['plugins'] = [$dependency => '^1.0'];
            File::put($path, json_encode($manifest, JSON_THROW_ON_ERROR));
        }
        app()->instance(ManifestRepository::class, new ManifestRepository($this->root));

        $this->post('/admin/plugins/bulk', ['action' => 'install', 'ids' => ['fixture.child', 'fixture.greeting', 'fixture.base']])
            ->assertRedirect('/admin/plugins')
            ->assertInertiaFlash('pluginBulkResult.completed', ['fixture.greeting'])
            ->assertInertiaFlash('pluginBulkResult.failed.0.id', 'fixture.base')
            ->assertInertiaFlash('pluginBulkResult.failed.1.id', 'fixture.child');
        $this->assertDatabaseMissing('plugins', ['id' => 'fixture.child']);
        $this->assertDatabaseMissing('plugins', ['id' => 'fixture.base']);
    });

    it('kiểm tra thao tác, danh sách id và quyền trước khi xử lý hàng loạt', function () {
        $this->postJson('/admin/plugins/bulk', ['action' => 'purge', 'ids' => ['fixture.base', 'fixture.base', '../fixture']])
            ->assertUnprocessable()->assertJsonValidationErrors(['action', 'ids.0', 'ids.1', 'ids.2']);

        $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'extension.plugins.view'])->create(), 'staff');
        $this->get('/admin/plugins')->assertInertia(fn (Assert $page) => $page->where('canManage', false));
        $this->postJson('/admin/plugins/bulk', ['action' => 'install', 'ids' => ['fixture.base']])->assertForbidden();
        $this->assertDatabaseMissing('plugins', ['id' => 'fixture.base']);
    });

    it('không chạy đồng thời thao tác đơn và hàng loạt từ Admin', function () {
        $lock = Cache::lock('vani:plugins:lifecycle-admin', 60);

        $lock->get(function (): void {
            $this->post('/admin/plugins/fixture.base/install')->assertSessionHasErrors('business');
            $this->post('/admin/plugins/bulk', ['action' => 'install', 'ids' => ['fixture.greeting']])->assertSessionHasErrors('business');
        });

        $this->assertDatabaseMissing('plugins', ['id' => 'fixture.base']);
        $this->assertDatabaseMissing('plugins', ['id' => 'fixture.greeting']);
    });

    it('lỗi của PluginManager hiện thành lỗi nghiệp vụ; không tắt plugin còn plugin khác phụ thuộc khi gỡ', function () {
        $this->post('/admin/plugins/fixture.child/install')->assertSessionHasErrors('business');
        $this->post('/admin/plugins/fixture.future/install')->assertSessionHasErrors('business');
        expect(session('errors')->first('business'))->toContain('^9.0');

        app(PluginManager::class)->install('fixture.base');
        app(PluginManager::class)->install('fixture.child');
        $this->post('/admin/plugins/fixture.base/uninstall')->assertSessionHasErrors('business');
        expect(PluginRecord::query()->find('fixture.base'))->not->toBeNull();
    });

    it('tắt ngay phải tick xác nhận; xoá dữ liệu phải gõ lại id', function () {
        FixturePlugins::withMigration($this->root, 'Greeting');
        $this->post('/admin/plugins/fixture.greeting/install');
        $this->post('/admin/plugins/fixture.greeting/enable');
        expect(Schema::hasTable('plg_fixture_items'))->toBeTrue();

        $this->post('/admin/plugins/fixture.greeting/disable', ['mode' => 'force'])->assertSessionHasErrors('confirm_force');
        $this->post('/admin/plugins/fixture.greeting/disable', ['mode' => 'force', 'confirm_force' => true])->assertSessionHasNoErrors();

        $this->post('/admin/plugins/fixture.greeting/uninstall', ['purge' => true, 'confirm_id' => 'fixture.sai'])->assertSessionHasErrors('confirm_id');
        expect(Schema::hasTable('plg_fixture_items'))->toBeTrue();
        $this->post('/admin/plugins/fixture.greeting/uninstall', ['purge' => true, 'confirm_id' => 'fixture.greeting'])->assertSessionHasNoErrors();
        expect(Schema::hasTable('plg_fixture_items'))->toBeFalse();
    });

    it('nâng cấp khi manifest có version mới hơn', function () {
        app(PluginManager::class)->install('fixture.base');
        $manifest = json_decode(File::get("{$this->root}/Base/vanishop.json"), true);
        File::put("{$this->root}/Base/vanishop.json", json_encode(['version' => '1.1.0'] + $manifest));
        app()->instance(ManifestRepository::class, new ManifestRepository($this->root));

        $this->get('/admin/plugins/fixture.base')->assertInertia(fn (Assert $page) => $page->where('plugin.upgrade_available', true)->where('plugin.actions', ['enable', 'uninstall', 'upgrade']));
        $this->post('/admin/plugins/fixture.base/upgrade')->assertSessionHas('success');
        expect(PluginRecord::query()->find('fixture.base')->version)->toBe('1.1.0');
    });

    it('cùng version nhưng còn migration chưa chạy: hiện nút nâng cấp, nâng ở trang chi tiết và hàng loạt đều chạy migration', function (string $url, array $data) {
        app(PluginManager::class)->install('fixture.greeting');
        $this->get('/admin/plugins/fixture.greeting')->assertInertia(fn (Assert $page) => $page->where('plugin.upgrade_available', false)->where('plugin.pending_migrations', 0));

        FixturePlugins::withMigration($this->root, 'Greeting');
        $this->get('/admin/plugins/fixture.greeting')->assertInertia(fn (Assert $page) => $page
            ->where('plugin.upgrade_available', true)->where('plugin.pending_migrations', 1)->where('plugin.actions', ['enable', 'uninstall', 'upgrade']));

        $this->post($url, $data)->assertRedirect()->assertSessionHasNoErrors();
        expect(Schema::hasTable('plg_fixture_items'))->toBeTrue();
        $this->get('/admin/plugins/fixture.greeting')->assertInertia(fn (Assert $page) => $page->where('plugin.upgrade_available', false)->where('plugin.actions', ['enable', 'uninstall']));
    })->with([
        'trang chi tiết' => ['/admin/plugins/fixture.greeting/upgrade', []],
        'hàng loạt' => ['/admin/plugins/bulk', ['action' => 'upgrade', 'ids' => ['fixture.greeting']]],
    ]);

    it('chỉ có quyền xem: không thấy/không chạy được thao tác', function () {
        $viewer = StaffUser::factory()->withPermissions(['admin.access', 'extension.plugins.view'])->create();

        $this->actingAs($viewer, 'staff')->get('/admin/plugins/fixture.greeting')->assertInertia(fn (Assert $page) => $page->where('canManage', false)->where('canConfigure', false));
        $this->post('/admin/plugins/fixture.greeting/install')->assertForbidden();
        expect(PluginRecord::query()->find('fixture.greeting'))->toBeNull();
    });

    it('trang cấu hình riêng của plugin: hiện và lưu cấu hình theo namespace plugin; plugin không có cấu hình → 404', function () {
        app(Settings::class)->define(new SettingDefinition('fixture.greeting', 'greeting', 'Lời chào', default: 'xin chào'));

        $this->get('/admin/plugins')->assertInertia(fn (Assert $page) => $page->where('plugins.3.has_settings', true));
        // Admin → Cài đặt không lặp lại cấu hình plugin.
        $this->get('/admin/settings')->assertInertia(fn (Assert $page) => $page->missing('plugins'));
        $this->get('/admin/plugins/fixture.greeting/settings')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Extension::Plugins/Settings')->where('fields.0.key', 'greeting')->where('fields.0.effective', 'xin chào'));
        $this->put('/admin/plugins/fixture.greeting/settings', ['values' => ['greeting' => 'chào bạn']])->assertSessionHas('success');

        expect(app(Settings::class)->get('fixture.greeting', 'greeting'))->toBe('chào bạn');
        $this->get('/admin/plugins/fixture.base/settings')->assertNotFound();
    });

    it('chỉ có quyền cấu hình một plugin: thấy menu Plugin, danh sách/chi tiết chỉ gồm plugin đó, không có thao tác', function () {
        app(Settings::class)->define(new SettingDefinition('fixture.greeting', 'greeting', 'Lời chào', default: 'xin chào'));
        app(PermissionRegistry::class)->register('settings.plugin.fixture.greeting', 'extension::texts.permissions.plugin_settings', params: ['plugin' => 'fixture.greeting']);
        $configurer = StaffUser::factory()->withPermissions(['admin.access', 'settings.plugin.fixture.greeting'])->create();
        $this->actingAs($configurer, 'staff');

        expect(collect($this->get('/admin')->viewData('page')['props']['navigation'])->pluck('key')->all())->toContain('plugins');
        $this->get('/admin/plugins')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('plugins', fn (mixed $plugins) => collect($plugins)->pluck('id')->all() === ['fixture.greeting'])
            ->where('invalid', [])
            ->where('canManage', false));
        $this->get('/admin/plugins/fixture.greeting')->assertOk()->assertInertia(fn (Assert $page) => $page->where('canConfigure', true)->where('canManage', false));
        $this->get('/admin/plugins/fixture.greeting/icon')->assertOk();
        $this->get('/admin/plugins/fixture.base')->assertForbidden();
        $this->get('/admin/plugins/fixture.greeting/settings')->assertOk();
        $this->post('/admin/plugins/fixture.greeting/install')->assertForbidden();
    });
});
