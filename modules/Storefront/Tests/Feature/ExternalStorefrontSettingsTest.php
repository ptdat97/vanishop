<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Http\RateLimits;
use Modules\Shared\Support\StorefrontOrigin;
use Modules\Tenancy\Contracts\Settings;

it('Cài đặt Giao diện mặc định dùng Blade và chỉ dùng URL đã lưu khi chọn Headless', function () {
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'settings.appearance', 'settings.store'])->create(), 'staff');
    $settings = app(Settings::class);
    $settings->set('core', StorefrontOrigin::URL_SETTING, 'http://localhost:3000');

    $this->get('/admin/settings/system/appearance')->assertInertia(fn (Assert $page) => $page
        ->where('fields', function (mixed $fields): bool {
            $mode = collect($fields)->firstWhere('key', StorefrontOrigin::MODE_SETTING);

            return ! $mode['is_set'] && $mode['effective'] === StorefrontOrigin::NATIVE;
        }));
    $this->get('/tai-khoan/dang-nhap')->assertOk();
    expect(route('storefront.home'))->toBe(url('/'));

    $this->put('/admin/settings', [
        'namespace' => 'core',
        'values' => [StorefrontOrigin::MODE_SETTING => StorefrontOrigin::HEADLESS],
    ])->assertSessionHasNoErrors();
    expect(route('storefront.home'))->toBe('http://localhost:3000');

    $this->put('/admin/settings', [
        'namespace' => 'core',
        'values' => [StorefrontOrigin::MODE_SETTING => StorefrontOrigin::NATIVE],
    ])->assertSessionHasNoErrors();
    expect(route('storefront.home'))->toBe(url('/'));
    expect($settings->get('core', StorefrontOrigin::URL_SETTING))->toBe('http://localhost:3000');
});

it('Admin lưu storefront ngoài, áp dụng URL và chế độ, dùng khóa mã hóa cho hạn mức API', function () {
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'settings.manage'])->create(), 'staff');
    config(['vanishop.storefront.url' => 'https://old.example.test', 'vanishop.storefront.trusted_keys' => [str_repeat('o', 32)]]);
    $key = str_repeat('k', 32);
    $anotherKey = str_repeat('s', 32);

    $this->put('/admin/settings', [
        'namespace' => 'core',
        'values' => [
            StorefrontOrigin::MODE_SETTING => 'headless',
            StorefrontOrigin::URL_SETTING => 'http://localhost:3000/',
            StorefrontOrigin::KEYS_SETTING => "{$key}, {$anotherKey}",
        ],
    ])->assertSessionHasNoErrors();

    $getKeyField = fn (mixed $fields): array => collect($fields)->firstWhere('key', StorefrontOrigin::KEYS_SETTING);
    $this->get('/admin/settings/system/appearance')->assertInertia(fn (Assert $page) => $page
        ->where('fields', fn (mixed $fields): bool => $getKeyField($fields)['is_set']
            && $getKeyField($fields)['value'] === null && $getKeyField($fields)['effective'] === null))
        ->assertDontSee($key);
    $this->get('/')->assertNotFound();
    $this->getJson('/api/storefront/v1/store')->assertOk();
    expect(route('storefront.home'))->toBe('http://localhost:3000');

    $request = Request::create('/');
    foreach ([$key, $anotherKey] as $trustedKey) {
        $request->headers->set(RateLimits::STOREFRONT_KEY_HEADER, $trustedKey);
        expect(RateLimits::trustedStorefrontKey($request))->toBe($trustedKey);
    }
    $request->headers->set(RateLimits::STOREFRONT_KEY_HEADER, str_repeat('o', 32));
    expect(RateLimits::trustedStorefrontKey($request))->toBeNull();

    $row = DB::table('settings')->where(['namespace' => 'core', 'key' => StorefrontOrigin::KEYS_SETTING])->first();
    expect($row->encrypted)->toBeTruthy();
    expect($row->value)->not->toContain($key);
});

it('từ chối Headless khi thiếu URL hoặc URL có đường dẫn, không lưu một phần hay flash khóa', function (?string $url) {
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'settings.manage'])->create(), 'staff');

    $this->put('/admin/settings', [
        'namespace' => 'core',
        'values' => [
            StorefrontOrigin::MODE_SETTING => 'headless',
            StorefrontOrigin::URL_SETTING => $url,
            StorefrontOrigin::KEYS_SETTING => str_repeat('k', 32),
        ],
    ])->assertSessionHasErrors('values.'.StorefrontOrigin::URL_SETTING)
        ->assertSessionMissingInput('values.'.StorefrontOrigin::KEYS_SETTING);

    $saved = app(Settings::class)->explicit('core');
    expect($saved)
        ->not->toHaveKey(StorefrontOrigin::MODE_SETTING)
        ->not->toHaveKey(StorefrontOrigin::URL_SETTING)
        ->not->toHaveKey(StorefrontOrigin::KEYS_SETTING);
})->with([null, 'https://shop.example.test/path']);

it('quyền Giao diện không cho phép đổi chế độ storefront hoặc khóa máy chủ', function () {
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'settings.appearance'])->create(), 'staff');

    $this->put('/admin/settings', [
        'namespace' => 'core',
        'values' => [StorefrontOrigin::MODE_SETTING => StorefrontOrigin::NATIVE],
    ])->assertForbidden();

    $this->put('/admin/settings', [
        'namespace' => 'core',
        'values' => [StorefrontOrigin::KEYS_SETTING => str_repeat('k', 32)],
    ])->assertForbidden();
});
