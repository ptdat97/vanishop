<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Setup;

use Closure;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Modules\Extension\Application\Plugins\ManifestRepository;
use Modules\Extension\Domain\Plugin\PluginManifest;
use Throwable;

/**
 * Cài cửa hàng: kiểm máy, ghi `.env`, dựng database và plugin, tạo chủ shop. Dùng chung cho trang `/install` và lệnh
 * `vani:setup`. Không cài hay cấu hình máy chủ (Nginx, worker, cron): VPS có `scripts/install.sh`, hosting làm ở cPanel.
 *
 * Ba bước chạy ở ba tiến trình (request) khác nhau: {@see configure()} ghi `.env`, các bước sau cần ứng dụng đã khởi động với
 * `.env` đó.
 */
final class Installer
{
    public const array EXTENSIONS = ['pdo_mysql', 'mbstring', 'intl', 'bcmath', 'zip', 'curl', 'dom', 'gd', 'fileinfo', 'openssl'];

    private readonly EnvFile $env;

    public function __construct(
        private readonly Application $app,
        private readonly ManifestRepository $manifests,
        private readonly Kernel $artisan,
    ) {
        $this->env = new EnvFile($app->environmentFilePath(), $app->basePath('.env.example'));
    }

    /** @return list<string> lý do máy này chưa cài được; rỗng = đạt */
    public function requirements(): array
    {
        $problems = [];
        $missing = array_filter(self::EXTENSIONS, fn (string $extension): bool => ! extension_loaded($extension));
        if ($missing !== []) {
            $problems[] = __('extension::install.missing_extensions', ['list' => implode(', ', $missing)]);
        }
        $env = $this->app->environmentFilePath();
        $paths = [storage_path(), $this->app->bootstrapPath('cache'), is_file($env) ? $env : dirname($env)];
        foreach ($paths as $path) {
            if (! is_writable($path)) {
                $problems[] = __('extension::install.not_writable', ['path' => $path]);
            }
        }
        if (! is_file(public_path('build/manifest.json'))) {
            $problems[] = __('extension::install.missing_build');
        }

        return $problems;
    }

    public function isConfigured(): bool
    {
        return ($this->current()['APP_KEY'] ?? '') !== '';
    }

    /**
     * Người gửi biết đúng database của lượt cài đang dở. Giữa hai bước, trang `/install` vẫn mở cho mọi người; không có phiên
     * đăng nhập nào nên mật khẩu database là bằng chứng đó.
     */
    public function ownsConfiguration(SetupInput $input): bool
    {
        $current = $this->current();

        return ($current['DB_DATABASE'] ?? '') === $input->dbName
            && ($current['DB_USERNAME'] ?? '') === $input->dbUser
            && hash_equals($current['DB_PASSWORD'] ?? '', $input->dbPassword);
    }

    /** @return array<string, string> giá trị trong `.env` hiện có */
    public function current(): array
    {
        return $this->env->exists() ? $this->env->values() : [];
    }

    /** @return list<string> plugin khuyên dùng có mã nguồn trong bản này */
    public function recommendedPlugins(): array
    {
        $available = array_map(
            fn (PluginManifest $manifest): string => $manifest->id,
            array_filter($this->manifests->all(), fn (PluginManifest $manifest): bool => ! $manifest->isSystem()),
        );

        return array_values(array_intersect($this->env->recommendedPlugins(), $available));
    }

    /**
     * Kiểm database rồi ghi `.env`. Chạy lại thì giữ APP_KEY, các khoá đã sinh và hạ tầng đã chọn sau khi cài (Redis, Horizon,
     * Pulse, log): ghi đè về `database` thì Horizon vẫn chạy mà không còn nhận việc.
     *
     * @param  list<string>  $plugins
     * @param  array<string, string>  $extra  biến ghi thêm
     */
    public function configure(SetupInput $input, array $plugins, array $extra = []): void
    {
        $problems = $this->requirements();
        if ($problems !== []) {
            throw new SetupProblem(implode(' ', $problems));
        }
        $current = $this->current();
        $this->checkDatabase($input, resuming: $this->isConfigured());

        $keep = fn (string $key, string $generated): string => ($current[$key] ?? '') !== '' ? $current[$key] : $generated;
        // `.env` chép từ `.env.example` mà chưa cài thì chưa phải lựa chọn của người vận hành.
        $choose = fn (string $key, string $default): string => $this->isConfigured() ? $keep($key, $default) : $default;
        $values = [
            'APP_NAME' => $input->storeName,
            'APP_ENV' => 'production',
            'APP_KEY' => $keep('APP_KEY', 'base64:'.base64_encode(Encrypter::generateKey((string) config('app.cipher')))),
            'APP_DEBUG' => 'false',
            'APP_URL' => $input->url,
            'LOG_STACK' => $choose('LOG_STACK', 'json'),
            'LOG_LEVEL' => $choose('LOG_LEVEL', 'info'),
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => $input->dbHost,
            'DB_PORT' => $input->dbPort,
            'DB_SOCKET' => $input->dbSocket,
            'DB_DATABASE' => $input->dbName,
            'DB_USERNAME' => $input->dbUser,
            'DB_PASSWORD' => $input->dbPassword,
            'SESSION_DRIVER' => $choose('SESSION_DRIVER', 'database'),
            'SESSION_SECURE_COOKIE' => str_starts_with($input->url, 'https://') ? 'true' : 'false',
            'CACHE_STORE' => $choose('CACHE_STORE', 'database'),
            'QUEUE_CONNECTION' => $choose('QUEUE_CONNECTION', 'database'),
            'VANI_INSTALL_PLUGINS' => implode(',', $plugins),
            'VANI_ALERT_EMAILS' => $keep('VANI_ALERT_EMAILS', $input->ownerEmail),
            'VANI_HEALTH_TOKEN' => $keep('VANI_HEALTH_TOKEN', Str::random(48)),
            'BACKUP_ARCHIVE_PASSWORD' => $keep('BACKUP_ARCHIVE_PASSWORD', Str::random(48)),
            // Pulse ghi thẳng MySQL ở mỗi request khi không có Redis (production §2).
            'PULSE_ENABLED' => $choose('PULSE_ENABLED', 'false'),
            ...$extra,
        ];
        $sender = 'no-reply@'.parse_url($input->url, PHP_URL_HOST);
        // Cài thử bằng địa chỉ IP thì giữ người gửi mẫu: địa chỉ sai làm hỏng mọi lệnh có gửi email.
        if (in_array($current['MAIL_FROM_ADDRESS'] ?? '', ['', 'hello@example.com'], true) && filter_var($sender, FILTER_VALIDATE_EMAIL) !== false) {
            $values['MAIL_FROM_ADDRESS'] = $sender;
        }
        // Cấu hình cũ đã cache che mất `.env` mới.
        File::delete([$this->app->getCachedConfigPath(), $this->app->getCachedRoutesPath()]);
        $this->env->write($values);
    }

    /** Migrate, plugin, kho mặc định. Chạy lại an toàn. */
    public function installDatabase(): void
    {
        $this->command('vani:install');
    }

    /** Email đã có thì giữ nguyên tài khoản. */
    public function createOwner(SetupInput $input): void
    {
        $this->command('vani:staff:create-owner', [
            'email' => $input->ownerEmail,
            'name' => $input->ownerName,
            '--password' => $input->ownerPassword,
            '--skip-existing' => true,
        ]);
    }

    /** Đường dẫn Admin khó đoán thay cho "admin" (ADR-020). */
    public function setAdminPath(string $path): void
    {
        $this->command('vani:admin-path', ['path' => $path]);
    }

    public static function suggestAdminPath(): string
    {
        return 'quan-tri-'.strtolower(Str::random(8));
    }

    /** Link `public/storage` cho ảnh tải lên. Hosting có thể chặn symlink(): trả false để báo người cài. */
    public function linkStorage(): bool
    {
        $link = public_path('storage');
        if (file_exists($link)) {
            return true;
        }
        try {
            return @symlink('../storage/app/public', $link) && is_dir($link);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Chạy một bước, mỗi lúc một request: proxy của hosting có thể cắt request dựng database giữa chừng trong khi PHP vẫn
     * chạy tiếp, trình duyệt thử lại thì phải chờ chứ không migrate song song.
     *
     * @template T
     *
     * @param  Closure(): T  $step
     * @return T
     *
     * @throws InstallerBusy
     */
    public function exclusively(Closure $step): mixed
    {
        $lock = fopen(storage_path('framework/vanishop-install.lock'), 'c');
        if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
            throw new InstallerBusy;
        }
        try {
            return $step();
        } finally {
            fclose($lock);
        }
    }

    public function connect(SetupInput $input): void
    {
        config([
            'database.default' => 'mysql',
            'database.connections.mysql' => [
                ...(array) config('database.connections.mysql'),
                'url' => null,
                'host' => $input->dbHost,
                'port' => $input->dbPort,
                'unix_socket' => $input->dbSocket,
                'database' => $input->dbName,
                'username' => $input->dbUser,
                'password' => $input->dbPassword,
            ],
        ]);
        DB::purge('mysql');
    }

    private function checkDatabase(SetupInput $input, bool $resuming): void
    {
        $this->connect($input);
        try {
            $version = (string) DB::connection('mysql')->selectOne('SELECT VERSION() AS version')->version;
            $tables = DB::connection('mysql')->select('SHOW TABLES');
        } catch (Throwable $exception) {
            throw new SetupProblem(__('extension::install.database_unreachable', ['error' => ($exception->getPrevious() ?? $exception)->getMessage()]));
        }
        // Chỉ mục tìm kiếm dùng bộ tách từ `ngram`, MariaDB không có.
        if (str_contains($version, 'MariaDB') || version_compare($version, '8.0.0', '<')) {
            throw new SetupProblem(__('extension::install.database_version', ['version' => $version]));
        }
        if ($tables !== [] && ! $resuming) {
            throw new SetupProblem(__('extension::install.database_not_empty', ['name' => $input->dbName]));
        }
    }

    /**
     * Gọi lệnh ngay trong tiến trình này vì hosting hay chặn `proc_open`. Lệnh của module khác gọi theo tên (ranh giới module);
     * provider đăng ký chúng cho request web khi trang cài đặt đang mở.
     *
     * @param  array<string, string|bool>  $arguments
     */
    private function command(string $name, array $arguments = []): void
    {
        if ($this->artisan->call($name, $arguments) !== 0) {
            throw new SetupProblem(trim($this->artisan->output()));
        }
    }
}
