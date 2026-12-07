<?php

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Http\RateLimits;
use Modules\Shared\Support\StorefrontOrigin;
use Modules\Tenancy\Contracts\Settings;

it('Cài đặt Giao diện mặc định dùng Blade và chỉ dùng URL đã lưu khi chọn Headless', function () {
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'settings.manage'])->create(), 'staff');
    $settings = app(Settings::class);
    $settings->set('core', StorefrontOrigin::URL_SETTING, 'http://localhost:3000');

    $this->get('/admin/settings/appearance')->assertInertia(fn (Assert $page) => $page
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
    $key = bin2hex(random_bytes(32));
    $anotherKey = bin2hex(random_bytes(32));

    $this->put('/admin/settings', [
        'namespace' => 'core',
        'values' => [
            StorefrontOrigin::MODE_SETTING => 'headless',
            StorefrontOrigin::URL_SETTING => 'http://localhost:3000/',
            StorefrontOrigin::KEYS_SETTING => $key,
        ],
    ])->assertSessionHasNoErrors();

    $getKeyField = fn (mixed $fields): array => collect($fields)->firstWhere('key', StorefrontOrigin::KEYS_SETTING);
    $this->get('/admin/settings/appearance')->assertInertia(fn (Assert $page) => $page
        ->where('fields', fn (mixed $fields): bool => $getKeyField($fields)['is_set']
            && $getKeyField($fields)['value'] === null && $getKeyField($fields)['effective'] === null))
        ->assertDontSee($key);
    $this->get('/')->assertNotFound();
    $this->getJson('/api/storefront/v1/store')->assertOk();
    expect(route('storefront.home'))->toBe('http://localhost:3000');

    $this->put('/admin/settings', ['namespace' => 'core', 'values' => [StorefrontOrigin::KEYS_SETTING => $anotherKey]])->assertSessionHasNoErrors();
    foreach ([$key, $anotherKey] as $trustedKey) {
        $this->getJson('/api/storefront/v1/store', [RateLimits::STOREFRONT_KEY_HEADER => $trustedKey])
            ->assertOk()->assertHeader('X-RateLimit-Limit', '3000');
    }
    $id = substr(hash('sha256', $key), 0, 24);
    $this->get('/admin/settings/appearance')->assertInertia(fn (Assert $page) => $page
        ->where('fields', fn (mixed $fields): bool => collect($getKeyField($fields)['storefront_keys'])->contains(fn (array $entry): bool => $entry['id'] === $id && $entry['last_used_at'] !== null)));
    $this->delete("/admin/settings/storefront-keys/{$id}")->assertRedirect();
    $this->getJson('/api/storefront/v1/store', [RateLimits::STOREFRONT_KEY_HEADER => $key])
        ->assertOk()->assertHeader('X-RateLimit-Limit', '240');
    foreach ([$anotherKey, str_repeat('o', 32)] as $remaining) {
        $this->delete('/admin/settings/storefront-keys/'.substr(hash('sha256', $remaining), 0, 24))->assertRedirect();
    }
    $this->getJson('/api/storefront/v1/store', [RateLimits::STOREFRONT_KEY_HEADER => str_repeat('o', 32)])
        ->assertOk()->assertHeader('X-RateLimit-Limit', '240');

    $row = DB::table('settings')->where(['namespace' => 'core', 'key' => StorefrontOrigin::KEYS_SETTING])->first();
    expect($row->encrypted)->toBeTruthy();
    expect(json_decode(Crypt::decryptString($row->value), true))->toBe(['sha256' => []]);
});

it('từ chối Headless khi thiếu URL hoặc URL có đường dẫn, không lưu một phần hay flash khóa', function (?string $url) {
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'settings.manage'])->create(), 'staff');

    $this->put('/admin/settings', [
        'namespace' => 'core',
        'values' => [
            StorefrontOrigin::MODE_SETTING => 'headless',
            StorefrontOrigin::URL_SETTING => $url,
            StorefrontOrigin::KEYS_SETTING => bin2hex(random_bytes(32)),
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
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'settings.appearance', 'settings.store'])->create(), 'staff');

    $this->put('/admin/settings', [
        'namespace' => 'core',
        'values' => [StorefrontOrigin::MODE_SETTING => StorefrontOrigin::NATIVE],
    ])->assertForbidden();

    $this->put('/admin/settings', [
        'namespace' => 'core',
        'values' => [StorefrontOrigin::KEYS_SETTING => str_repeat('k', 32)],
    ])->assertForbidden();
    $this->delete('/admin/settings/storefront-keys/'.str_repeat('a', 24))->assertForbidden();
});

it('chỉ xuất link nhạy cảm đến origin production đã duyệt', function () {
    $this->app->instance('env', 'production');
    config(['vanishop.storefront.allowed_origins' => ['https://shop.example.test'], 'vanishop.storefront.mode' => 'headless']);
    app(Settings::class)->set('core', StorefrontOrigin::URL_SETTING, 'https://other.example.test');

    expect(StorefrontOrigin::url())->toBeNull()->and(StorefrontOrigin::problems())->toContain('url_unapproved');
    app(Settings::class)->set('core', StorefrontOrigin::URL_SETTING, 'https://shop.example.test/');
    expect(StorefrontOrigin::url())->toBe('https://shop.example.test')->and(StorefrontOrigin::problems())->toBe([]);
});

it('chuyển khóa lưu cũ thành hash và giữ khả năng xác thực', function () {
    $key = str_repeat('m', 32);
    app(Settings::class)->set('core', StorefrontOrigin::KEYS_SETTING, $key);
    (require base_path('modules/Tenancy/Persistence/Database/migrations/2026_12_07_000100_hash_storefront_trusted_keys.php'))->up();
    $row = DB::table('settings')->where(['namespace' => 'core', 'key' => StorefrontOrigin::KEYS_SETTING])->sole();
    expect(json_decode(Crypt::decryptString($row->value), true))->toBe(['sha256' => [hash('sha256', $key)]]);
    $this->getJson('/api/storefront/v1/store', [RateLimits::STOREFRONT_KEY_HEADER => $key])->assertOk()->assertHeader('X-RateLimit-Limit', '3000');
});
