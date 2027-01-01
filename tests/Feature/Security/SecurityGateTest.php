<?php

use Illuminate\Cache\ArrayStore;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Modules\Notification\Application\Mail\MailSettings;
use Modules\Shared\Contracts\Settings;

/*
| Go-live gate (bảo mật): header bảo mật trên mọi response; vani:security:check chặn cấu hình production sai.
*/

it('header bảo mật: nosniff, chống nhúng iframe (Admin DENY), Referrer-Policy, Permissions-Policy; HSTS chỉ khi HTTPS + production', function () {
    $storefront = $this->get('/')->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    expect($storefront->headers->get('Permissions-Policy'))->toContain('camera=()')
        ->and($storefront->headers->has('Strict-Transport-Security'))->toBeFalse();

    $this->get('/admin/login')->assertHeader('X-Frame-Options', 'DENY');
    $this->getJson('/api/storefront/v1/brands')->assertHeader('X-Content-Type-Options', 'nosniff');

    app()->detectEnvironment(fn () => 'production');
    $this->get('https://vanishop.test/')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
});

it('vani:security:check: cấu hình production chuẩn → qua; mỗi lỗi nghiêm trọng → mã thoát 1', function (array $bad, string $message) {
    app()->detectEnvironment(fn () => 'production');
    config([
        'app.debug' => false, 'app.key' => 'base64:'.base64_encode(random_bytes(32)), 'app.url' => 'https://shop.vn', 'session.secure' => true,
        'vanishop.admin.path' => 'quan-tri-x9', 'mail.mailers.vani.fallback' => 'smtp', 'vanishop.plugins.safe_mode' => false, 'vanishop.customer.otp.log_sender' => false,
    ]);
    $this->artisan('vani:security:check')->expectsOutputToContain('Không có lỗi cấu hình')->assertSuccessful();

    config($bad);
    $this->artisan('vani:security:check')->expectsOutputToContain($message)->assertFailed();
})->with([
    'debug' => [['app.debug' => true], 'APP_DEBUG'],
    'http' => [['app.url' => 'http://shop.vn'], 'APP_URL'],
    'cookie' => [['session.secure' => null], 'SESSION_SECURE_COOKIE'],
    'admin path' => [['vanishop.admin.path' => 'admin'], 'vani:admin-path'],
    'mail log' => [['mail.mailers.vani.fallback' => 'log'], 'Email không gửi thật'],
    'không gửi tin thật' => [['vanishop.live_delivery' => false], 'VANI_LIVE_DELIVERY'],
    'safe mode' => [['vanishop.plugins.safe_mode' => true], 'SAFE_MODE'],
    'load test ips' => [['vanishop.load_test.bypass_ips' => ['10.0.0.9']], 'VANI_LOAD_TEST_IPS'],
    'headless thiếu URL storefront (G35)' => [['vanishop.storefront.mode' => 'headless'], 'cần VANI_STOREFRONT_URL'],
    'URL storefront không https (G36)' => [['vanishop.storefront.url' => 'http://shop.vn'], 'VANI_STOREFRONT_URL phải là https://'],
]);

it('vani:security:check: MAIL_MAILER=log nhưng đã đặt SMTP ở Admin → Cài đặt → Email gửi đi → không báo lỗi email', function () {
    app()->detectEnvironment(fn () => 'production');
    config([
        'app.debug' => false, 'app.key' => 'base64:'.base64_encode(random_bytes(32)), 'app.url' => 'https://shop.vn', 'session.secure' => true,
        'vanishop.admin.path' => 'quan-tri-x9', 'mail.mailers.vani.fallback' => 'log', 'vanishop.plugins.safe_mode' => false, 'vanishop.customer.otp.log_sender' => false,
    ]);
    app(Settings::class)->set('core', MailSettings::TRANSPORT, MailSettings::SMTP);
    app(Settings::class)->set('core', MailSettings::HOST, 'smtp.zoho.com');

    $this->artisan('vani:security:check')->doesntExpectOutputToContain('Email không gửi thật')->assertSuccessful();
});

it('vani:security:check: một web node (ADR-052) không khuyên Redis cho queue/cache/session database; nhiều node thì khuyên', function () {
    app()->detectEnvironment(fn () => 'production');
    config([
        'app.debug' => false, 'app.key' => 'base64:'.base64_encode(random_bytes(32)), 'app.url' => 'https://shop.vn', 'session.secure' => true,
        'vanishop.admin.path' => 'quan-tri-x9', 'mail.mailers.vani.fallback' => 'smtp', 'vanishop.plugins.safe_mode' => false, 'vanishop.customer.otp.log_sender' => false,
        'queue.default' => 'database', 'cache.default' => 'database', 'session.driver' => 'database', 'vanishop.deployment.web_nodes' => 1,
    ]);
    $this->artisan('vani:security:check')->doesntExpectOutputToContain('redis')->assertSuccessful();

    config(['queue.default' => 'sync', 'cache.default' => 'array', 'session.driver' => 'array']);
    $this->artisan('vani:security:check')
        ->expectsOutputToContain('QUEUE_CONNECTION=sync')
        ->expectsOutputToContain('CACHE_STORE=array')
        ->expectsOutputToContain('SESSION_DRIVER=array')
        ->assertSuccessful();

    config(['queue.default' => 'database', 'cache.default' => 'database', 'session.driver' => 'file', 'vanishop.deployment.web_nodes' => 2]);
    $this->artisan('vani:security:check')
        ->expectsOutputToContain('QUEUE_CONNECTION nên là redis (Horizon) khi chạy nhiều web node')
        ->expectsOutputToContain('CACHE_STORE nên là redis khi chạy nhiều web node')
        ->expectsOutputToContain('SESSION_DRIVER nên là redis khi chạy nhiều web node')
        ->assertSuccessful();
});

it('vani:security:check: QUEUE_CONNECTION trỏ tới kết nối không khai báo → lỗi', function () {
    config(['queue.default' => 'file']);
    $this->artisan('vani:security:check')->expectsOutputToContain('QUEUE_CONNECTION=file không có trong config/queue.php')->assertFailed();

    config(['queue.default' => 'database']);
    $this->artisan('vani:security:check')->doesntExpectOutputToContain('không có trong config/queue.php');
});

it('IP máy load test bỏ qua rate limit storefront ngoài production; ở production vẫn bị giới hạn', function () {
    config(['vanishop.load_test.bypass_ips' => ['10.0.0.9']]);
    $track = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])->getJson('/api/storefront/v1/orders/track?number=X&phone=0912345678');

    foreach (range(1, 11) as $attempt) {
        expect($track('10.0.0.9')->status())->not->toBe(429);
    }
    foreach (range(1, 10) as $attempt) {
        $track('10.0.0.1');
    }
    expect($track('10.0.0.1')->status())->toBe(429);

    app()->detectEnvironment(fn () => 'production');
    foreach (range(1, 10) as $attempt) {
        $track('10.0.0.9');
    }
    expect($track('10.0.0.9')->status())->toBe(429);
});

it('vani:security:check: Redis giữ queue/session phải noeviction; không kết nối được → lỗi', function (string|Throwable $info, ?string $message) {
    app()->detectEnvironment(fn () => 'production');
    config([
        'app.debug' => false, 'app.key' => 'base64:'.base64_encode(random_bytes(32)), 'app.url' => 'https://shop.vn', 'session.secure' => true,
        'vanishop.admin.path' => 'quan-tri-x9', 'mail.mailers.vani.fallback' => 'smtp', 'vanishop.plugins.safe_mode' => false, 'vanishop.customer.otp.log_sender' => false,
        'queue.default' => 'redis', 'session.driver' => 'redis', 'session.connection' => null,
    ]);
    $connection = Mockery::mock();
    $info instanceof Throwable
        ? $connection->shouldReceive('command')->with('info', ['memory'])->andThrow($info)
        : $connection->shouldReceive('command')->with('info', ['memory'])->andReturn(['maxmemory_policy' => $info]);
    Redis::shouldReceive('connection')->with('default')->andReturn($connection);

    $command = $this->artisan('vani:security:check');
    $message === null ? $command->expectsOutputToContain('Không có lỗi cấu hình')->assertSuccessful() : $command->expectsOutputToContain($message)->assertFailed();
})->with([
    'noeviction' => ['noeviction', null],
    'allkeys-lru' => ['allkeys-lru', 'maxmemory-policy allkeys-lru'],
    'không kết nối' => [new RuntimeException('Connection refused'), 'không kết nối được'],
]);

it('vani:security:check: cache Redis trùng DB với queue/phiên → cảnh báo (xoá cache ở Admin bị chặn)', function () {
    app()->detectEnvironment(fn () => 'production');
    config([
        'app.debug' => false, 'app.key' => 'base64:'.base64_encode(random_bytes(32)), 'app.url' => 'https://shop.vn', 'session.secure' => true,
        'vanishop.admin.path' => 'quan-tri-x9', 'mail.mailers.vani.fallback' => 'smtp', 'vanishop.plugins.safe_mode' => false, 'vanishop.customer.otp.log_sender' => false,
        'queue.default' => 'database', 'session.driver' => 'database', 'cache.default' => 'redis',
        'database.redis.default.database' => '0', 'database.redis.cache.database' => '1',
    ]);
    // Kiểm cấu hình, không cần máy chủ Redis: store `redis` ghi vào bộ nhớ.
    Cache::extend('redis', fn () => Cache::repository(new ArrayStore));
    $this->artisan('vani:security:check')->doesntExpectOutputToContain('Cache Redis')->assertSuccessful();

    config(['database.redis.cache.database' => '0']);
    $this->artisan('vani:security:check')
        ->expectsOutputToContain('Cache Redis [cache] trùng DB với kết nối default')
        ->assertSuccessful();
});

it('áp mã giảm giá bị giới hạn riêng theo IP (chống dò mã): API và form Blade dùng chung lượt', function () {
    config(['vanishop.rate_limits.voucher' => 3]);
    $cart = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $apply = fn (string $code) => $this->putJson("/api/storefront/v1/carts/{$cart->json('data.id')}/vouchers", ['voucher_codes' => [$code]], ['X-Vani-Cart-Token' => $cart->json('meta.token')]);

    $apply('THU1')->assertOk();
    $apply('THU2')->assertOk();
    $this->post('/gio-hang/ma-giam-gia', ['voucher_code' => 'THU3'])->assertRedirect();
    $apply('THU4')->assertStatus(429)->assertJsonPath('error.code', 'http.429');
});
