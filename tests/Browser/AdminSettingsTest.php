<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Inventory\Application\LowStockThreshold;
use Modules\Tenancy\Contracts\Settings;

/*
| Admin → Cài đặt trên trình duyệt thật: ô tìm lọc thẻ theo tên mục cấu hình (không dấu); mở nhóm, chuyển nhóm ở cột
| trái — form mang giá trị đã lưu của đúng nhóm đang mở.
*/

beforeEach(function () {
    T::seed(function (): void {
        app(Settings::class)->set('core', LowStockThreshold::SETTING, 7);
        app(Settings::class)->set('core', 'storefront.per_page', 30);
    });
    $this->actingAs(T::staff(['admin.access', 'settings.manage']), 'staff');
});

it('ô tìm lọc thẻ theo tên mục cấu hình (gõ không dấu), mở nhóm rồi chuyển nhóm ở cột trái: form mang giá trị của nhóm mới', function () {
    $value = fn ($page, string $key) => $page->script("document.querySelector('[data-setting=\"{$key}\"] input')?.value ?? null");
    $page = visit('/admin/settings')
        ->assertSee('Cài đặt hệ thống')
        ->assertSee('Cài đặt Plugin')
        ->type('[data-settings-search]', 'sap het hang')
        ->assertPresent('[data-settings-card="system:inventory"]')
        ->assertMissing('[data-settings-card="system:sales"]');

    $page->click('[data-settings-card="system:inventory"]')->assertPresent('[data-setting="inventory.low_stock_threshold"]')->assertDontSee('Cách tính thuế');
    expect($value($page, LowStockThreshold::SETTING))->toBe('7');

    $page->fill('[data-setting="inventory.low_stock_threshold"] input', '9')
        ->click('form button[type="submit"]')
        ->assertSee('Đã lưu cấu hình.');
    expect(T::seed(fn () => app(Settings::class)->get('core', LowStockThreshold::SETTING)))->toEqual(9);

    $page->click('[data-settings-nav] a[href$="/admin/settings/system/store"]')->assertPresent('[data-setting="storefront.per_page"]');
    expect($value($page, 'storefront.per_page'))->toBe('30');
    $page->assertNoJavaScriptErrors();
});

it('nhóm Giao diện hiển thị Blade mặc định và các trường storefront ngoài', function () {
    $page = visit('/admin/settings')
        ->click('[data-settings-card="system:appearance"]')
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
