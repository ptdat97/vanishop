<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Modules\Extension\Application\Setup\CommandLinePhp;
use Modules\Extension\Application\Setup\EnvFile;
use Modules\Extension\Application\Setup\Installer;
use Modules\Extension\Application\Setup\SetupInput;
use Modules\Extension\Application\Setup\SetupProblem;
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

it('chạy lại trình cài giữ Redis và Horizon đã chọn; lần đầu thì dùng database dù .env.example ghi khác', function (): void {
    config(['app.key' => '']);
    $mysql = ['db_host' => $this->mysql['host'], 'db_port' => (string) $this->mysql['port'], 'db_name' => $this->mysql['database'], 'db_user' => $this->mysql['username'], 'db_password' => (string) $this->mysql['password']];
    File::put($this->env, "APP_KEY=\nDB_DATABASE={$mysql['db_name']}\nQUEUE_CONNECTION=sync\nPULSE_ENABLED=true\n");
    $write = fn () => $this->app->make(Installer::class)->configure(SetupInput::from([...$this->form, ...$mysql]), []);
    $read = fn (): array => (new EnvFile($this->env, base_path('.env.example')))->values();

    // Database test có sẵn bảng: lần đầu bị từ chối, `.env` giữ nguyên.
    expect($write)->toThrow(SetupProblem::class)->and($read()['QUEUE_CONNECTION'])->toBe('sync');

    File::put($this->env, "APP_KEY=base64:abc\nQUEUE_CONNECTION=redis\nCACHE_STORE=redis\nPULSE_ENABLED=true\n");
    $write();

    expect($read())->toMatchArray(['QUEUE_CONNECTION' => 'redis', 'CACHE_STORE' => 'redis', 'PULSE_ENABLED' => 'true', 'SESSION_DRIVER' => 'database', 'APP_KEY' => 'base64:abc']);
})->skip(fn (): bool => config('database.default') !== 'mysql', 'Cần MySQL thật.');

it('trang cài đặt báo PHP dòng lệnh sai phiên bản, thiếu extension hoặc chặn proc_open', function (string $answer, ?string $message): void {
    Process::fake(['*' => Process::result($answer)]);

    $problem = $this->app->make(CommandLinePhp::class)->problem('/opt/php/bin/php');

    $message === null ? expect($problem)->toBeNull() : expect($problem)->toContain($message);
})->with([
    'đạt' => [fn (): string => json_encode(['version' => PHP_VERSION, 'extensions' => get_loaded_extensions(), 'processes' => true]), null],
    'phiên bản cũ' => ['{"version":"8.1.2","extensions":[],"processes":true}', '8.1.2'],
    'thiếu extension' => [fn (): string => json_encode(['version' => PHP_VERSION, 'extensions' => ['zip'], 'processes' => true]), 'intl'],
    'chặn proc_open' => [fn (): string => json_encode(['version' => PHP_VERSION, 'extensions' => get_loaded_extensions(), 'processes' => false]), 'proc_open'],
    'không trả lời' => ['lỗi lạ', '/opt/php/bin/php'],
]);
