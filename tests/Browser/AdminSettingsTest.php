<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Inventory\Application\LowStockThreshold;
use Modules\Tenancy\Contracts\Settings;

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
        ->click('form button[type="submit"]')
        ->assertSee('Đã lưu cấu hình.')
        ->assertPathIs('/admin/settings/inventory');
    expect(T::seed(fn () => app(Settings::class)->get('core', LowStockThreshold::SETTING)))->toEqual(9);

    $page->click('[data-settings-back]')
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
        ->assertNoJavaScriptErrors();

    expect($page->script("Array.from(document.querySelectorAll('form [data-setting]')).slice(0, 4).map((field) => field.dataset.setting)"))
        ->toBe(['storefront.mode', 'storefront.url', 'storefront_trusted_keys', 'storefront.placeholder_image']);
});

it('chọn nhiều plugin rồi cài, kích hoạt, tắt và gỡ từ cùng một danh sách chọn', function () {
    $this->actingAs(T::staff(['admin.access', 'extension.plugins.view', 'extension.plugins.manage']), 'staff');

    $page = visit('/admin/plugins')
        ->click('input[type="checkbox"][value="vani.wishlist"]')
        ->click('input[type="checkbox"][value="vani.size-chart"]');

    foreach (['install' => 'Cài đặt', 'enable' => 'Kích hoạt', 'disable' => 'Tắt', 'uninstall' => 'Gỡ'] as $action => $label) {
        $page->click("[data-plugin-bulk=\"{$action}\"]")
            ->assertSeeIn('[role="alertdialog"]', '2 plugin được chọn.')
            ->click('[role="alertdialog"] button[type="submit"]')
            ->assertSeeIn('[data-plugin-bulk-result]', "{$label} đã chọn — 2 thành công, 0 bỏ qua, 0 thất bại.");
    }

    $page->assertMissing('[data-bulk-bar]')->assertNoJavaScriptErrors();
    $this->assertDatabaseMissing('plugins', ['id' => 'vani.wishlist']);
    $this->assertDatabaseMissing('plugins', ['id' => 'vani.size-chart']);
});

it('thêm và thu hồi khóa storefront trong Admin mà không hiện lại giá trị', function () {
    $key = bin2hex(random_bytes(32));
    $id = substr(hash('sha256', $key), 0, 24);
    $input = '[data-setting="storefront_trusted_keys"] input[type="password"]';
    $page = visit('/admin/settings/appearance')
        ->fill($input, $key)
        ->click('form button[type="submit"]')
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

    $page->click('form button[type="submit"]')
        ->assertSeeIn('[data-storefront-keys]', substr(hash('sha256', $key), 0, 24))
        ->assertPresent("{$input}[type=password]")
        ->assertDontSee('Sao chép khóa')
        ->assertNoJavaScriptErrors();
    expect($page->script("document.querySelector('{$input}').value"))->toBe('');
});
