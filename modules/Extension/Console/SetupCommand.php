<?php

declare(strict_types=1);

namespace Modules\Extension\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Process;
use Modules\Extension\Application\Setup\Installer;
use Modules\Extension\Application\Setup\SetupInput;
use Modules\Extension\Application\Setup\SetupProblem;
use Modules\Shared\Support\InstallState;

/**
 * Cài cửa hàng mới trên máy đã có PHP và MySQL (production §4.0): hỏi tên miền, database, chủ shop rồi ghi `.env`, dựng
 * database, plugin, tài khoản Owner và cache. Không phải sửa file nào bằng tay. `scripts/install.sh` gọi lệnh này sau khi
 * dựng máy chủ.
 *
 * Mật khẩu nhận qua biến môi trường hoặc câu hỏi ẩn, không qua tham số (tham số hiện trong `ps` và lịch sử shell).
 */
final class SetupCommand extends Command
{
    protected $signature = 'vani:setup
        {--domain= : Tên miền cửa hàng, vd. shop.vn}
        {--name= : Tên cửa hàng}
        {--owner-email= : Email đăng nhập Admin của chủ shop}
        {--owner-name= : Tên chủ shop}
        {--db-host= : Địa chỉ MySQL}
        {--db-port= : Cổng MySQL}
        {--db-socket= : Unix socket của MySQL cùng máy (thay cho địa chỉ)}
        {--db-name= : Tên database}
        {--db-user= : Tài khoản MySQL}
        {--plugins= : Plugin cài thêm, phân tách dấu phẩy (mặc định: danh sách khuyên dùng trong .env.example)}
        {--trusted-proxies= : IP/CIDR của load balancer hoặc CDN đứng trước}
        {--no-summary : Không in phần tổng kết (scripts/install.sh tự in)}
        {--force : Chạy lại trên bản đã có .env; giữ APP_KEY và các khoá đã sinh}';

    protected $description = 'Cài cửa hàng mới: hỏi thông tin, ghi .env, dựng database, tạo chủ shop (mật khẩu: VANI_SETUP_DB_PASSWORD, VANI_SETUP_OWNER_PASSWORD)';

    public function handle(Installer $installer): int
    {
        $current = $installer->current();
        if ($installer->isConfigured() && ! $this->option('force')) {
            $this->error('Bản này đã được cấu hình (.env có APP_KEY). Chạy lại với --force nếu muốn cài tiếp hoặc đổi thông tin.');

            return self::FAILURE;
        }

        try {
            $problems = $installer->requirements();
            if ($problems !== []) {
                throw new SetupProblem(implode(PHP_EOL, $problems));
            }
            $input = $this->setupInput($current);
            $extra = is_string($this->option('trusted-proxies')) ? ['VANI_TRUSTED_PROXIES' => $this->option('trusted-proxies')] : [];
            $installer->configure($input, $this->plugins($installer), $extra);
            $known = array_keys([...$current, ...$installer->current()]);
            $this->info('✓ Đã ghi '.$this->laravel->environmentFilePath());

            if (! $this->artisan($known, ['vani:install'], 'Dựng database và plugin')) {
                return self::FAILURE;
            }
            // Chạy trong tiến trình này để mật khẩu không nằm trên dòng lệnh.
            $installer->connect($input);
            $installer->createOwner($input);
            $this->info("✓ Tài khoản {$input->ownerEmail}");
        } catch (SetupProblem $problem) {
            $this->error($problem->getMessage());

            return self::FAILURE;
        }
        $adminUrl = $this->secureAdminPath($known, $input->adminPath);
        if (! file_exists(public_path('storage')) && ! $this->artisan($known, ['storage:link', '--relative'], 'Liên kết thư mục ảnh')) {
            return self::FAILURE;
        }
        if ($adminUrl === null || ! $this->artisan($known, ['optimize'], 'Dựng cache')) {
            return self::FAILURE;
        }
        InstallState::finish();

        if ($this->option('no-summary')) {
            return self::SUCCESS;
        }
        $this->newLine();
        $this->info('Cài xong.');
        $this->line("  Cửa hàng:  {$input->url}");
        $this->line("  Admin:     {$adminUrl}");
        $this->line("  Đăng nhập: {$input->ownerEmail}");
        $this->newLine();
        $this->line('Cất một bản .env ở nơi an toàn: mất APP_KEY là mất mọi khoá bí mật đã lưu, mất BACKUP_ARCHIVE_PASSWORD là không mở được bản sao lưu.');
        $this->line('Việc còn lại trước khi mở bán (php artisan vani:security:check):');
        $this->output->write($this->process($known, ['vani:security:check'])->output());

        return self::SUCCESS;
    }

    /** @param  array<string, string>  $current */
    private function setupInput(array $current): SetupInput
    {
        $socket = (string) $this->option('db-socket');
        $name = $this->value('name', 'Tên cửa hàng', $current['APP_NAME'] ?? 'VaniShop');

        return SetupInput::from([
            'store_name' => $name,
            'url' => $this->value('domain', 'Tên miền cửa hàng (vd. shop.vn)', $current['APP_URL'] ?? ''),
            'owner_email' => $this->value('owner-email', 'Email đăng nhập Admin của chủ shop'),
            'owner_name' => $this->value('owner-name', 'Tên chủ shop', $name),
            'owner_password' => $this->password('VANI_SETUP_OWNER_PASSWORD', 'Mật khẩu Admin (ít nhất 12 ký tự)'),
            'admin_path' => Installer::suggestAdminPath(),
            'db_socket' => $socket,
            'db_host' => $socket !== '' ? '127.0.0.1' : $this->value('db-host', 'Địa chỉ MySQL', $current['DB_HOST'] ?? '127.0.0.1'),
            'db_port' => $socket !== '' ? '3306' : $this->value('db-port', 'Cổng MySQL', $current['DB_PORT'] ?? '3306'),
            'db_name' => $this->value('db-name', 'Tên database', $current['DB_DATABASE'] ?? 'vanishop'),
            'db_user' => $this->value('db-user', 'Tài khoản MySQL', $current['DB_USERNAME'] ?? 'vanishop'),
            'db_password' => $this->password('VANI_SETUP_DB_PASSWORD', 'Mật khẩu MySQL', $current['DB_PASSWORD'] ?? ''),
        ]);
    }

    /** @return list<string> */
    private function plugins(Installer $installer): array
    {
        $option = $this->option('plugins');
        if (is_string($option)) {
            return array_values(array_filter(array_map(trim(...), explode(',', $option))));
        }
        $plugins = $installer->recommendedPlugins();
        if ($plugins === []) {
            $this->warn(__('extension::install.no_plugins'));
        }

        return $plugins;
    }

    /**
     * Đường dẫn Admin còn là "admin" thì đổi sang chuỗi khó đoán (ADR-020).
     *
     * @param  list<string>  $known
     */
    private function secureAdminPath(array $known, string $path): ?string
    {
        $url = trim($this->process($known, ['vani:admin-path'])->output());
        if (! str_ends_with($url, '/admin')) {
            return $url;
        }
        if (! $this->artisan($known, ['vani:admin-path', $path], 'Đặt đường dẫn Admin')) {
            return null;
        }

        return trim($this->process($known, ['vani:admin-path'])->output());
    }

    /**
     * @param  list<string>  $known
     * @param  list<string>  $command
     */
    private function artisan(array $known, array $command, string $label): bool
    {
        $result = $this->process($known, $command);
        if ($result->successful()) {
            $this->info("✓ {$label}");

            return true;
        }
        $this->output->write($result->output().$result->errorOutput());
        $this->error("✗ {$label} lỗi (php artisan {$command[0]}). Sửa nguyên nhân ở trên rồi chạy lại vani:setup --force.");

        return false;
    }

    /**
     * Tiến trình riêng để đọc `.env` vừa ghi. Bỏ các biến tiến trình này đã nạp từ `.env` cũ, không thì chúng thắng giá trị mới.
     *
     * @param  list<string>  $known
     * @param  list<string>  $command
     */
    private function process(array $known, array $command): ProcessResult
    {
        return Process::path(base_path())->env(array_fill_keys($known, false))->forever()
            ->run([PHP_BINARY, 'artisan', ...$command, '--no-interaction', '--no-ansi']);
    }

    private function value(string $option, string $question, string $default = ''): string
    {
        $value = $this->option($option);
        if (! is_string($value) || trim($value) === '') {
            $value = $this->input->isInteractive() ? $this->ask($question, $default ?: null) : $default;
        }
        if (! is_string($value) || trim($value) === '') {
            throw new SetupProblem("Thiếu --{$option}.");
        }

        return trim($value);
    }

    private function password(string $variable, string $question, string $default = ''): string
    {
        $value = getenv($variable);
        if (is_string($value) && $value !== '') {
            return $value;
        }

        return $this->input->isInteractive() ? (string) ($this->secret($question) ?? $default) : $default;
    }
}
