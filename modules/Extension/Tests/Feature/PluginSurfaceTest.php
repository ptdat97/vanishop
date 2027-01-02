<?php

use Illuminate\Support\Facades\File;
use Modules\Extension\Application\Checkout\CheckoutFieldRegistry;
use Modules\Extension\Application\Hooks\HookRegistry;
use Modules\Extension\Application\Plugins\PluginDoctor;
use Modules\Extension\Application\Plugins\PluginLoader;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Contracts\AccountPages;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Extension\Contracts\Data\HealthStatus;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Contracts\PluginHealthCheck;
use Modules\Extension\Contracts\StorefrontToasts;
use Modules\Extension\Domain\Plugin\InvalidManifest;
use Modules\Extension\Domain\Plugin\PluginManifest;
use Modules\Extension\PluginServiceProvider;
use Modules\Extension\Tests\Fixtures\ContributingPluginProvider;
use Modules\Extension\Tests\Fixtures\FixturePlugins;
use Modules\Extension\Tests\Fixtures\GreetingPluginProvider;
use Modules\Extension\Tests\Fixtures\StorefrontFeaturePluginProvider;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;

require_once __DIR__.'/../Fixtures/FixturePlugins.php';

it('manifest: kind phải thuộc danh sách chuẩn', function () {
    PluginManifest::fromArray(['id' => 'acme.x', 'name' => 'X', 'version' => '1.0.0', 'kind' => 'business', 'provider' => 'X', 'requires' => ['vanishop' => '^0.5']], '/tmp/x');
})->throws(InvalidManifest::class, 'kind [business] không hợp lệ');

it('publishHooks: chỉ nhận hook bắt đầu bằng id plugin', function () {
    $provider = new class(app()) extends PluginServiceProvider
    {
        protected function pluginId(): string
        {
            return 'acme.loyalty';
        }

        public function publish(string $file): void
        {
            $this->publishHooks($file);
        }
    };
    $file = storage_path('framework/testing/hooks-'.uniqid().'.php');
    File::put($file, "<?php return ['acme.loyalty.points.earned' => ['type' => 'filter', 'visibility' => 'public', 'since' => '1.0', 'args' => [], 'description' => 'x']];");
    $provider->publish($file);
    expect(app(HookRegistry::class)->get('acme.loyalty.points.earned'))->not->toBeNull();

    File::put($file, "<?php return ['vani.order.after_create2' => ['type' => 'filter', 'visibility' => 'public', 'since' => '1.0', 'args' => [], 'description' => 'x']];");
    expect(fn () => $provider->publish($file))->toThrow(InvalidArgumentException::class, 'phải bắt đầu bằng "acme.loyalty."');
    File::delete($file);
});

it('doctor: plugin khai loại gắn extension point mà không đóng góp → kind_mismatch; health lỗi/cảnh báo được báo', function () {
    $root = FixturePlugins::install(['Gateway' => ['id' => 'fixture.gateway', 'kind' => 'payment_gateway', 'provider' => ContributingPluginProvider::class]]);
    app(CurrentContext::class)->set(ContextScope::system('test'));
    app(PluginManager::class)->install('fixture.gateway');
    app(PluginManager::class)->enable('fixture.gateway');
    app()->forgetInstance(PluginLoader::class); // loader đọc cache của thư mục plugin giả
    app(PluginLoader::class)->load();

    $check = new class implements PluginHealthCheck
    {
        public function check(): HealthStatus
        {
            return HealthStatus::warning('Token sắp hết hạn');
        }
    };
    app()->instance($check::class, $check);
    app(Extensions::class)->contribute(PluginHealthCheck::TAG, $check::class, 'fixture.gateway');

    $issues = collect(app(PluginDoctor::class)->diagnose())->where('plugin', 'fixture.gateway')->pluck('message', 'code')->all();

    expect($issues)->toHaveKey('kind_mismatch')
        ->and($issues['health_warning'] ?? null)->toBe('Token sắp hết hạn');
    File::deleteDirectory($root);
});

it('doctorCheck: module đăng ký kiểm tra; cảnh báo hiện trong doctor, kiểm tra lỗi → doctor_check_failed', function () {
    $extensions = app(Extensions::class);
    $extensions->doctorCheck('acme_ok', fn (): ?string => null);
    $extensions->doctorCheck('acme_warn', fn (): ?string => 'Thiếu cấu hình X.');
    $extensions->doctorCheck('acme_broken', fn (): ?string => throw new RuntimeException('hỏng'));

    $issues = collect(app(PluginDoctor::class)->diagnose())->where('plugin', 'core')->keyBy('code');
    expect($issues->has('acme_ok'))->toBeFalse()
        ->and($issues['acme_warn'])->toMatchArray(['level' => PluginDoctor::WARNING, 'message' => 'Thiếu cấu hình X.'])
        ->and($issues['doctor_check_failed'])->toMatchArray(['level' => PluginDoctor::ERROR])
        ->and($issues['doctor_check_failed']['message'])->toContain('acme_broken');

    expect(fn () => $extensions->doctorCheck('Sai Mã', fn (): ?string => null))->toThrow(InvalidArgumentException::class);
});

it('G19: GET /store → features chỉ gồm tính năng của plugin đang bật có mặt trên storefront, kèm cài đặt công khai (không bí mật)', function () {
    FixturePlugins::install([
        'Storefront' => ['id' => 'fixture.storefront', 'provider' => StorefrontFeaturePluginProvider::class],
        'Greeting' => ['id' => 'fixture.greeting', 'provider' => GreetingPluginProvider::class],
    ]);
    app(CurrentContext::class)->set(ContextScope::system('test'));
    foreach (['fixture.storefront', 'fixture.greeting'] as $id) {
        app(PluginManager::class)->install($id);
        app(PluginManager::class)->enable($id);
    }
    app()->forgetInstance(PluginLoader::class);
    app(PluginLoader::class)->load();
    app(Settings::class)->set('fixture.storefront', 'token', 'bi-mat');
    app(Settings::class)->set('fixture.storefront', 'limit', 4);

    $plugins = $this->getJson('/api/storefront/v1/store')->assertOk()->json('data.features');
    expect($plugins)->toBe(['fixture.storefront' => ['title' => 'Đã xem', 'limit' => 4]]);

    app(PluginManager::class)->disable('fixture.storefront');
    expect($this->getJson('/api/storefront/v1/store')->json('data.features'))->toBe([]);
});

it('G3: GET /store → account_pages = mục tài khoản của plugin đang bật (nhãn đã dịch, thứ tự, URL trên storefront)', function () {
    FixturePlugins::install(['Storefront' => ['id' => 'fixture.storefront', 'provider' => StorefrontFeaturePluginProvider::class]]);
    app(CurrentContext::class)->set(ContextScope::system('test'));
    app(PluginManager::class)->install('fixture.storefront');
    app(PluginManager::class)->enable('fixture.storefront');
    app(AccountPages::class)->add('fixture.storefront', 'diem', 'storefront::labels.account_orders', 'storefront.account.orders', 10);

    $pages = $this->getJson('/api/storefront/v1/store')->assertOk()->json('data.account_pages');
    expect($pages)->toBe([['feature' => 'fixture.storefront', 'key' => 'diem', 'label' => __('storefront::labels.account_orders'), 'url' => route('storefront.account.orders'), 'order' => 10]]);

    app(PluginManager::class)->disable('fixture.storefront');
    expect($this->getJson('/api/storefront/v1/store')->json('data.account_pages'))->toBe([]);
});

it('storefrontToast(): trang in toast của plugin đang bật, câu đã dịch và giữ :name cho JS; tắt plugin thì hết', function () {
    FixturePlugins::install(['Storefront' => ['id' => 'fixture.storefront', 'provider' => StorefrontFeaturePluginProvider::class]]);
    app(CurrentContext::class)->set(ContextScope::system('test'));
    app(PluginManager::class)->install('fixture.storefront');
    app(PluginManager::class)->enable('fixture.storefront');
    app()->forgetInstance(PluginLoader::class);
    app(PluginLoader::class)->load();

    preg_match('#<script type="application/json" data-vani-toasts>(.*?)</script>#s', (string) $this->get('/')->assertOk()->getContent(), $matches);
    expect(json_decode($matches[1], true))->toBe(['fixture.storefront:viewed' => [
        'message' => __('storefront::messages.voucher_applied'), 'type' => 'info', 'duration' => 5000,
    ]])->and($matches[1])->toContain(':code');

    app(PluginManager::class)->disable('fixture.storefront');
    $this->get('/')->assertOk()->assertDontSee('data-vani-toasts', false);
});

it('contentSources(): CSP của storefront cho phép nguồn của plugin đang bật, Admin thì không; tắt plugin thì hết', function () {
    FixturePlugins::install(['Storefront' => ['id' => 'fixture.storefront', 'provider' => StorefrontFeaturePluginProvider::class]]);
    app(CurrentContext::class)->set(ContextScope::system('test'));
    app(PluginManager::class)->install('fixture.storefront');
    app(PluginManager::class)->enable('fixture.storefront');
    app()->forgetInstance(PluginLoader::class);
    app(PluginLoader::class)->load();
    $policy = fn (string $path): string => (string) $this->get($path)->assertOk()->headers->get('Content-Security-Policy-Report-Only');

    expect($policy('/'))->toContain("script-src 'self' https://*.tags.example.com;")->toContain("connect-src 'self' https://collect.example.com;")
        ->and($policy('/admin/login'))->toContain("script-src 'self';")->toContain("connect-src 'self';");

    app(PluginManager::class)->disable('fixture.storefront');
    expect($policy('/'))->toContain("script-src 'self';")->toContain("connect-src 'self';");
});

it('storefrontToast(): khai báo sai bị từ chối lúc boot', function (array $toast) {
    expect(fn () => app(StorefrontToasts::class)->add('acme.x', ...$toast))->toThrow(InvalidArgumentException::class);
})->with([
    'khoá' => [['Sai Khoá', 'acme::a.b']],
    'loại' => [['ok', 'acme::a.b', 'danger']],
    'thời gian âm' => [['ok', 'acme::a.b', 'info', -1]],
]);

it('G25: registry checkout chỉ nhận FieldDefinition và khoá không trùng; kiểu được nhập do Checkout lọc', function () {
    $registry = new CheckoutFieldRegistry;
    expect(fn () => $registry->register('acme.x', [FieldDefinition::string('a', 'A'), FieldDefinition::bool('a', 'A')]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $registry->register('acme.x', ['not-a-field']))->toThrow(InvalidArgumentException::class)
        // Kiểu không dùng ở checkout (media) không còn bị từ chối ở registry — Checkout lọc khi dùng (CheckoutFieldPolicy).
        ->and(fn () => $registry->register('acme.y', [FieldDefinition::media('logo', 'Logo')]))->not->toThrow(InvalidArgumentException::class);
});
