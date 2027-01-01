<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Modules\Extension\Application\Setup\EnvFile;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Support\InstallState;

beforeEach(function (): void {
    $this->connection = config('database.default');
    $this->mysql = config('database.connections.mysql');
    $this->sandbox = sys_get_temp_dir().'/vanishop-install-'.bin2hex(random_bytes(6));
    foreach (['storage/framework', 'storage/app', 'storage/logs', 'public/build'] as $directory) {
        File::ensureDirectoryExists("{$this->sandbox}/{$directory}");
    }
    File::put("{$this->sandbox}/public/build/manifest.json", '{"modules/Extension/resources/js/install.js":{"file":"assets/install.js"}}');
    $this->app->useStoragePath("{$this->sandbox}/storage");
    $this->app->usePublicPath("{$this->sandbox}/public");
    $this->app->useEnvironmentPath($this->sandbox);
    $this->env = "{$this->sandbox}/.env";
    $this->form = [
        'step' => 'configure', 'store_name' => 'Tiệm Áo', 'url' => 'shop.example.com', 'admin_path' => 'quan-tri-thu',
        'db_host' => '127.0.0.1', 'db_port' => '1', 'db_name' => 'shop', 'db_user' => 'shop', 'db_password' => 'dung-mat-khau',
        'owner_name' => 'Chủ shop', 'owner_email' => 'chu@example.com', 'owner_password' => 'MatKhau#2027xyz',
    ];
});

afterEach(function (): void {
    // Bước kiểm database đổi kết nối mặc định và cấu hình `mysql` sang máy chủ người cài nhập. Bộ test chạy trên MySQL dùng
    // chính kết nối đó: không trả lại thì bước dọn sau test nối vào máy chủ không có thật.
    if (config('database.connections.mysql') !== $this->mysql) {
        config(['database.connections.mysql' => $this->mysql]);
        DB::purge('mysql');
    }
    config(['database.default' => $this->connection]);
    File::deleteDirectory($this->sandbox);
});

it('đóng trang cài đặt khi cửa hàng đã có APP_KEY', function (): void {
    expect(InstallState::isOpen())->toBeFalse();
    $this->get('/install')->assertNotFound();
    $this->postJson('/install', $this->form)->assertNotFound();
    expect($this->env)->not->toBeFile();
});

it('dẫn mọi trang về trang cài đặt khi chưa có APP_KEY', function (): void {
    $this->withVite();
    config(['app.key' => '', 'app.url' => 'https://dia-chi-cu.example']);

    expect($this->get('/san-pham')->assertRedirect()->headers->get('Location'))->toBe('/install');
    $this->getJson('/api/storefront/v1/menu')->assertServiceUnavailable();
    $this->get('/install')->assertOk()->assertSee('name="db_name"', false)->assertSee('src="/build/assets/install.js"', false)->assertHeader('Cache-Control', 'no-store, private');
});

it('không mở lại trang cài đặt khi cửa hàng đã cài mà mất .env', function (): void {
    InstallState::finish();
    config(['app.key' => '']);

    $this->postJson('/install', $this->form)->assertNotFound();
});

it('chặn cài khi tên miền trỏ vào thư mục mã nguồn', function (): void {
    config(['app.key' => '']);

    $this->call('GET', '/public/install', server: ['SCRIPT_NAME' => '/public/index.php', 'SCRIPT_FILENAME' => base_path('public/index.php')])
        ->assertOk()->assertSee($this->sandbox.'/public')->assertDontSee('name="db_name"', false);
});

it('không ghi .env khi thông tin sai hoặc không kết nối được MySQL', function (array $change, string $message): void {
    config(['app.key' => '']);

    $this->postJson('/install', [...$this->form, ...$change])->assertUnprocessable()->assertSee($message);
    expect($this->env)->not->toBeFile();
})->with([
    'mật khẩu ngắn' => [['owner_password' => 'ngan'], '12'],
    'đường dẫn dành riêng' => [['admin_path' => 'gio-hang'], 'message'],
    'MySQL không trả lời' => [[], 'MySQL'],
]);

it('chỉ người biết mật khẩu database mới cài tiếp được lượt đang dở', function (): void {
    InstallState::begin();
    File::put($this->env, "APP_KEY=base64:abc\nDB_DATABASE=shop\nDB_USERNAME=shop\nDB_PASSWORD=dung-mat-khau\n");
    $before = File::get($this->env);

    foreach (['configure', 'database', 'finish'] as $step) {
        $this->postJson('/install', [...$this->form, 'step' => $step, 'db_password' => 'doan-mo'])
            ->assertUnprocessable()->assertJsonPath('message', __('extension::install.other_database'));
    }
    expect(File::get($this->env))->toBe($before)->and(StaffUser::query()->count())->toBe(0);
});

it('trả 423 khi một bước khác đang chạy', function (): void {
    config(['app.key' => '']);
    $lock = fopen("{$this->sandbox}/storage/framework/vanishop-install.lock", 'c');
    flock($lock, LOCK_EX);

    $this->postJson('/install', $this->form)->assertStatus(423);
    fclose($lock);
});

it('ghi .env giữ chú thích và đọc lại đúng ký tự đặc biệt', function (): void {
    File::put($this->env, "# Ghi chú\nAPP_NAME=Cũ\nKHAC=giu\n");
    $env = new EnvFile($this->env, base_path('.env.example'));
    $values = ['APP_NAME' => 'Áo "Đẹp" \\ $5 #1', 'DB_PASSWORD' => 'a b\'c=${APP_NAME}'];
    $env->write($values);

    expect($env->values())->toMatchArray([...$values, 'KHAC' => 'giu'])
        ->and(File::get($this->env))->toStartWith("# Ghi chú\n");
});
