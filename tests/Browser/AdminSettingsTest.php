<?php

use Illuminate\Support\Facades\File;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Extension\Application\Plugins\ManifestRepository;
use Modules\Extension\Tests\Fixtures\FixturePlugins;
use Modules\Extension\Tests\Fixtures\SchedulingPluginProvider;
use Modules\Inventory\Application\LowStockThreshold;
use Modules\Shared\Contracts\Settings;

require_once __DIR__.'/../../modules/Extension/Tests/Fixtures/FixturePlugins.php';

beforeEach(function () {
    T::seed(function (): void {
        app(Settings::class)->set('core', LowStockThreshold::SETTING, 7);
        app(Settings::class)->set('core', 'storefront.per_page', 30);
    });
    $this->actingAs(T::staff(['admin.access', 'settings.manage']), 'staff');
});

it('thẻ cài đặt mở biểu mẫu trên URL ngắn và quay lại được danh sách', function () {
    $value = fn ($page, string $key) => $page->script("document.querySelector('[data-setting=\"{$key}\"] input')?.value ?? null");
    $page = visit('/admin/settings')
        ->assertSee('Cài đặt hệ thống')
        ->assertPresent('[data-settings-card="system:appearance"]')
        ->type('[data-settings-search]', 'sap het hang')
        ->assertPresent('[data-settings-card="system:inventory"]')
        ->assertMissing('[data-settings-card="system:sales"]');

    $page->click('[data-settings-card="system:inventory"]')
        ->assertPathIs('/admin/settings/inventory')
        ->assertPresent('[data-setting="inventory.low_stock_threshold"]')
        ->assertDontSee('Cách tính thuế')
        ->assertNotPresent('[data-settings-nav]');
    expect($value($page, LowStockThreshold::SETTING))->toBe('7');

    $page->fill('[data-setting="inventory.low_stock_threshold"] input', '9')
        ->click('[data-form-save]')
        ->assertSee('Đã lưu cấu hình.')
        ->assertPathIs('/admin/settings/inventory');
    expect(T::seed(fn () => app(Settings::class)->get('core', LowStockThreshold::SETTING)))->toEqual(9);

    $page->click('[data-page-back]')
        ->assertPathIs('/admin/settings')
        ->click('[data-settings-card="system:store"]')
        ->assertPathIs('/admin/settings/store')
        ->assertPresent('[data-setting="storefront.per_page"]');
    expect($value($page, 'storefront.per_page'))->toBe('30');
    $page->assertNoJavaScriptErrors();
});

it('nhóm Giao diện hiển thị Blade mặc định và các trường storefront ngoài', function () {
    $page = visit('/admin/settings')
        ->click('[data-settings-card="system:appearance"]')
        ->assertPathIs('/admin/settings/appearance')
        ->assertSeeIn('[data-setting="storefront.mode"]', 'Blade (mặc định)')
        ->assertPresent('[data-setting="storefront.url"] input')
        ->assertPresent('[data-setting="storefront_trusted_keys"] input[type="password"]')
        ->assertMissing('[data-setting="storefront.placeholder_image"]')
        ->assertMissing('[data-setting="admin.logo"]')
        ->assertMissing('[data-setting="storefront.logo"]')
        ->assertNoJavaScriptErrors();

    expect($page->script("Array.from(document.querySelectorAll('form [data-setting]')).slice(0, 4).map((field) => field.dataset.setting)"))
        ->toBe(['storefront.mode', 'storefront.url', 'storefront_trusted_keys', 'theme']);
});

it('chọn nhiều plugin rồi cài, kích hoạt, tắt và gỡ từ cùng một danh sách chọn', function () {
    $this->actingAs(T::staff(['admin.access', 'extension.plugins.view', 'extension.plugins.manage']), 'staff');

    // Plugin giả đứng cạnh plugin hệ thống: Core không dựa vào plugin tuỳ chọn (ADR-063).
    $root = FixturePlugins::write([
        'First' => ['id' => 'fixture.first', 'provider' => SchedulingPluginProvider::class],
        'Second' => ['id' => 'fixture.second', 'provider' => SchedulingPluginProvider::class],
    ]);
    $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($root));
    app()->instance(ManifestRepository::class, new ManifestRepository(base_path('custom/plugin-base'), $root));

    $page = visit('/admin/plugins')
        ->click('input[type="checkbox"][value="fixture.first"]')
        ->click('input[type="checkbox"][value="fixture.second"]');

    foreach (['install' => 'Cài đặt', 'enable' => 'Kích hoạt', 'disable' => 'Tắt', 'uninstall' => 'Gỡ'] as $action => $label) {
        $page->click("[data-plugin-bulk=\"{$action}\"]")
            ->assertSeeIn('[role="alertdialog"]', '2 plugin được chọn.')
            ->click('[role="alertdialog"] button[type="submit"]')
            ->assertSeeIn('[data-plugin-bulk-result]', "{$label} đã chọn — 2 thành công, 0 bỏ qua, 0 thất bại.");
    }

    $page->assertMissing('[data-bulk-bar]')->assertNoJavaScriptErrors();
    $this->assertDatabaseMissing('plugins', ['id' => 'fixture.first']);
    $this->assertDatabaseMissing('plugins', ['id' => 'fixture.second']);
});

it('lọc plugin hệ thống và plugin bổ sung', function () {
    $this->actingAs(T::staff(['admin.access', 'extension.plugins.view']), 'staff');
    $root = FixturePlugins::write(['First' => ['id' => 'fixture.first', 'provider' => SchedulingPluginProvider::class]]);
    $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($root));
    app()->instance(ManifestRepository::class, new ManifestRepository(base_path('custom/plugin-base'), $root));

    visit('/admin/plugins')
        ->assertSee('vani.cod')->assertSee('fixture.first')
        ->click('#plugin-origin')->click('[role="option"]:has-text("Bổ sung")')
        ->assertSee('fixture.first')->assertDontSee('vani.cod')
        ->click('#plugin-origin')->click('[role="option"]:has-text("Hệ thống")')
        ->assertSee('vani.cod')->assertDontSee('fixture.first')
        ->assertNoJavaScriptErrors();
});

it('thêm và thu hồi khóa storefront trong Admin mà không hiện lại giá trị', function () {
    $key = bin2hex(random_bytes(32));
    $id = substr(hash('sha256', $key), 0, 24);
    $input = '[data-setting="storefront_trusted_keys"] input[type="password"]';
    $page = visit('/admin/settings/appearance')
        ->fill($input, $key)
        ->click('[data-form-save]')
        ->assertSeeIn('[data-storefront-keys]', $id)
        ->assertDontSee($key);

    expect($page->script("document.querySelector('{$input}').value"))->toBe('');

    $page->click('[data-storefront-keys] button')
        ->assertSeeIn('[role="alertdialog"]', $id)
        ->click('[role="alertdialog"] button[type="submit"]')
        ->assertMissing('[data-storefront-keys]')
        ->assertNoJavaScriptErrors();
});

it('tạo khóa storefront trong trình duyệt, sao chép và lưu cùng một giá trị', function () {
    $field = '[data-setting="storefront_trusted_keys"]';
    $input = "{$field} input";
    $page = visit('/admin/settings/appearance')
        ->assertPresent("{$input}[type=password]")
        ->click('Tạo khóa')
        ->assertPresent("{$input}[type=text]")
        ->assertMissing('[data-storefront-keys]');
    $key = $page->script("document.querySelector('{$input}').value");
    expect($key)->toMatch('/\A[0-9a-f]{64}\z/');

    $page->script('Object.defineProperty(navigator, "clipboard", { value: undefined, configurable: true })');
    $page->click('Sao chép khóa');
    expect($page->script("document.querySelector('{$input}').selectionEnd"))->toBe(64);

    $page->click('[data-form-save]')
        ->assertSeeIn('[data-storefront-keys]', substr(hash('sha256', $key), 0, 24))
        ->assertPresent("{$input}[type=password]")
        ->assertDontSee('Sao chép khóa')
        ->assertNoJavaScriptErrors();
    expect($page->script("document.querySelector('{$input}').value"))->toBe('');
});

it('thẻ Bộ nhớ đệm: làm mới một trang, làm mới phần đã chọn, địa chỉ sai báo ngay tại ô', function () {
    visit('/admin/settings')
        ->click('[data-settings-card="cache"]')
        ->assertPathIs('/admin/settings/cache')
        ->assertSee('Kho cache hoạt động')
        ->fill('input[name="url"]', 'https://cua-hang-khac.example/')->click('[data-cache-page]')
        ->assertSee('Địa chỉ này không thuộc cửa hàng.')
        ->fill('input[name="url"]', '/')->click('[data-cache-page]')
        ->assertSee('Đã làm mới trang /.')
        ->click('input[aria-label="Chọn Trang sản phẩm"]')
        ->click('[data-cache-refresh]')
        ->assertSeeIn('[data-confirm-details]', 'Trang sản phẩm')
        ->click('[role="alertdialog"] button[type="submit"]')
        ->assertSee('Đã làm mới: Trang sản phẩm.')
        ->assertNoJavaScriptErrors();
});
