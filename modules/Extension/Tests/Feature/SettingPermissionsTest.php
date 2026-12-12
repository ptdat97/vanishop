<?php

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Extension\Application\Settings\SettingsAdmin;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Notification\Application\Mail\MailSettings;
use Modules\Tenancy\Contracts\Data\SettingDefinition;
use Modules\Tenancy\Contracts\Settings;

/*
| Quyền Admin → Cài đặt: `settings.manage` = toàn bộ; `settings.<nhóm>` chỉ nhóm đó; `settings.plugin.<id>` chỉ plugin
| đó; ô bí mật chỉ `settings.manage` sửa.
*/

beforeEach(function () {
    app(Settings::class)->define(new SettingDefinition('test.plugin', 'pixel_id', 'Pixel'));
    app(Settings::class)->define(new SettingDefinition('test.plugin', 'api_key', 'Khoá', 'secret'));
    app(PermissionRegistry::class)->register('settings.plugin.test.plugin', 'extension::texts.permissions.plugin_settings', params: ['plugin' => 'test.plugin']);
    $this->as = fn (array $permissions) => $this->actingAs(T::staff(['admin.access', ...$permissions]), 'staff');
});

it('chỉ settings.seo: thấy và sửa đúng nhóm SEO; nhóm khác, plugin, menu theo quyền', function () {
    ($this->as)(['settings.seo']);

    $this->get('/admin/settings')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('system', fn (mixed $groups) => collect($groups)->pluck('code')->all() === ['system:seo'])->missing('plugins'));
    $this->get('/admin/settings/seo')->assertOk()->assertInertia(fn (Assert $page) => $page->missing('nav'));
    $this->get('/admin/settings/sales')->assertForbidden();
    $this->get('/admin/settings/system/sales')->assertForbidden();

    $this->put('/admin/settings', ['namespace' => 'core', 'values' => ['storefront.popular_searches' => "đầm\náo"]])->assertSessionHasNoErrors();
    // Gửi kèm một khoá của nhóm khác → cả lượt bị từ chối, không lưu gì.
    $this->put('/admin/settings', ['namespace' => 'core', 'values' => ['storefront.popular_searches' => 'váy', 'tax.calculator' => 'zero_tax']])->assertForbidden();
    expect(app(Settings::class)->explicit('core'))->not->toHaveKey('tax.calculator');

    $menu = fn (): array => collect($this->get('/admin')->viewData('page')['props']['navigation'])->pluck('key')->all();
    expect($menu())->toContain('settings');

    ($this->as)([]);
    $this->get('/admin/settings')->assertForbidden();
    expect($menu())->not->toContain('settings')->and($menu())->not->toBeEmpty();
});

it('quyền cài đặt của plugin: sửa ô thường được; ô bí mật chỉ settings.manage (giao diện khoá ô)', function () {
    ($this->as)(['settings.plugin.test.plugin']);

    // Cấu hình plugin chỉ ở trang riêng của plugin: không có nhóm hệ thống nào → không mở được Admin → Cài đặt.
    $this->get('/admin/settings')->assertForbidden();
    $fields = collect(app(SettingsAdmin::class)->form('test.plugin'));
    expect($fields->firstWhere('key', 'api_key')['editable'])->toBeFalse()->and($fields->firstWhere('key', 'pixel_id')['editable'])->toBeTrue();
    $this->put('/admin/settings', ['namespace' => 'test.plugin', 'values' => ['pixel_id' => '123']])->assertSessionHasNoErrors();
    $this->put('/admin/settings', ['namespace' => 'test.plugin', 'values' => ['api_key' => 'bi-mat']])->assertForbidden();
    // Ô bí mật để trống = giữ nguyên: form gửi cả ô khoá vẫn lưu được ô thường.
    $this->put('/admin/settings', ['namespace' => 'test.plugin', 'values' => ['pixel_id' => '456', 'api_key' => '']])->assertSessionHasNoErrors();
    expect(app(Settings::class)->get('test.plugin', 'pixel_id'))->toBe('456')->and(app(Settings::class)->get('test.plugin', 'api_key'))->toBeNull();

    ($this->as)(['settings.manage']);
    $this->put('/admin/settings', ['namespace' => 'test.plugin', 'values' => ['api_key' => 'bi-mat']])->assertSessionHasNoErrors();
    expect(app(Settings::class)->get('test.plugin', 'api_key'))->toBe('bi-mat');
    $apiKey = collect(app(SettingsAdmin::class)->form('test.plugin'))->firstWhere('key', 'api_key');
    expect($apiKey['value'])->toBeNull()->and($apiKey['is_set'])->toBeTrue(); // secret không gửi xuống form
});

it('Email gửi đi: settings.mail sửa máy chủ và gửi thử được, mật khẩu SMTP chỉ settings.manage; settings.manage làm được hết', function () {
    ($this->as)(['settings.mail']);
    $this->put('/admin/settings', ['namespace' => 'core', 'values' => [MailSettings::HOST => 'smtp.zoho.com']])->assertSessionHasNoErrors();
    $this->put('/admin/settings', ['namespace' => 'core', 'values' => [MailSettings::PASSWORD => 'x']])->assertForbidden();
    $this->post('/admin/notifications/mail/test')->assertRedirect();

    ($this->as)(['settings.seo']);
    $this->post('/admin/notifications/mail/test')->assertForbidden();

    ($this->as)(['settings.manage']);
    $this->put('/admin/settings', ['namespace' => 'core', 'values' => [MailSettings::PASSWORD => 'x', 'tax.calculator' => null]])->assertSessionHasNoErrors();
});

it('ô số trong Cài đặt kiểm khoảng theo giá trị, không theo số chữ số', function () {
    $this->actingAs(T::staff(['admin.access', 'settings.manage']), 'staff');
    $save = fn (string $key, int $value) => $this->put('/admin/settings', ['namespace' => 'core', 'values' => [$key => $value]]);

    // min:1, max:100
    $save('pricing.max_discount_percent', 0)->assertSessionHasErrors('values.pricing.max_discount_percent');
    $save('pricing.max_discount_percent', 101)->assertSessionHasErrors('values.pricing.max_discount_percent');
    $save('pricing.max_discount_percent', 100)->assertSessionHasNoErrors();
    // min:7 — 90 ngày hợp lệ
    $save('returns.attachments_retention_days', 90)->assertSessionHasNoErrors();
    $save('returns.attachments_retention_days', 6)->assertSessionHasErrors('values.returns.attachments_retention_days');

    expect(app(Settings::class)->get('core', 'pricing.max_discount_percent'))->toBe(100)
        ->and(app(Settings::class)->get('core', 'returns.attachments_retention_days'))->toBe(90);
});
