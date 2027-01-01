<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Observability\QueueWait;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;
use Modules\Extension\Application\PendingMigrations;
use Modules\Notification\Application\Mail\MailSettings;
use Modules\Shared\Support\RedisCacheDatabase;
use Modules\Shared\Support\StorefrontOrigin;
use Modules\Storefront\Application\Headless\DeliverCacheInvalidation;
use Throwable;

/**
 * Cổng cấu hình trước go-live / mỗi lần deploy production (docs/18-operations/production.md §5): kiểm tra cấu hình theo
 * chuẩn production. Lỗi → mã thoát 1 (chặn deploy); cảnh báo → vẫn 0. Chạy sau `php artisan optimize`.
 */
final class SecurityCheckCommand extends Command
{
    protected $signature = 'vani:security:check';

    protected $description = 'Kiểm tra cấu hình bảo mật/vận hành theo chuẩn production (mã thoát 1 nếu có lỗi)';

    private const array STOREFRONT_PROBLEMS = [
        'mode_invalid' => 'Chế độ storefront phải là native hoặc headless (Admin → Cài đặt → Giao diện)',
        'url_missing' => 'Chế độ Headless cần VANI_STOREFRONT_URL hoặc URL storefront ngoài trong Admin → Cài đặt → Giao diện',
        'url_unapproved' => 'VANI_STOREFRONT_URL phải là https:// và thuộc origin đã duyệt trong VANI_STOREFRONT_ALLOWED_ORIGINS hoặc cấu hình môi trường hiện có',
        'url_invalid' => 'URL storefront ngoài không phải origin HTTP/HTTPS hợp lệ (Admin → Cài đặt → Giao diện)',
    ];

    public function handle(): int
    {
        $errors = 0;
        foreach ($this->checks() as [$level, $message, $failed]) {
            if (! $failed) {
                continue;
            }
            $errors += $level === 'error' ? 1 : 0;
            $level === 'error' ? $this->error("✗ {$message}") : $this->warn("! {$message}");
        }

        if ($errors === 0) {
            $this->info('Không có lỗi cấu hình (cảnh báo nếu có ở trên).');

            return self::SUCCESS;
        }
        $this->line("{$errors} lỗi — sửa cấu hình trên rồi chạy lại php artisan optimize.");

        return self::FAILURE;
    }

    /**
     * @return list<array{0: 'error'|'warning', 1: string, 2: bool}> mức, mô tả, có vi phạm không
     */
    private function checks(): array
    {
        $https = str_starts_with((string) config('app.url'), 'https://');

        return [
            ['error', 'Còn migration chưa chạy (php artisan migrate) — trang có thể lỗi 500', app(PendingMigrations::class)->names() !== []],
            ['error', 'APP_ENV phải là production', ! app()->isProduction()],
            ['error', 'APP_DEBUG phải tắt (lộ stack trace, biến môi trường)', (bool) config('app.debug')],
            ['error', 'APP_KEY chưa đặt', (string) config('app.key') === ''],
            ['error', 'APP_URL phải là https://', ! $https],
            ['error', 'SESSION_SECURE_COOKIE phải bật (cookie chỉ gửi qua HTTPS)', config('session.secure') !== true],
            ['error', 'Đường dẫn Admin đang là mặc định "admin" — đổi ở Admin → Đường dẫn Admin hoặc php artisan vani:admin-path (ADR-020)', trim((string) config('vanishop.admin.path'), '/') === 'admin'],
            ['error', 'Email không gửi thật: chưa đặt SMTP ở Admin → Cài đặt → Email gửi đi và MAIL_MAILER đang là log/array', app(MailSettings::class)->smtp() === null && in_array((string) config('mail.mailers.vani.fallback'), ['log', 'array'], true)],
            ['error', 'VANI_LIVE_DELIVERY đang tắt — bỏ qua SMTP ở Admin, không gửi tin và mã qua kênh của plugin', ! config('vanishop.live_delivery')],
            ['error', 'VANI_PLUGINS_SAFE_MODE đang bật — không plugin nào được nạp (mất thanh toán/giao hàng)', (bool) config('vanishop.plugins.safe_mode')],
            ['error', 'VANI_OTP_LOG_SENDER đang bật — mã OTP bị ghi ra log', (bool) config('vanishop.customer.otp.log_sender')],
            ['error', 'VANI_LOAD_TEST_IPS phải trống ở production (bỏ qua rate limit cho IP phát tải)', (array) config('vanishop.load_test.bypass_ips') !== []],
            ['warning', 'VANI_ADMIN_IP_ALLOWLIST trống — mọi IP vào được trang đăng nhập Admin', (array) config('vanishop.admin.ip_allowlist') === []],
            ['warning', 'VANI_HEALTH_TOKEN trống — /health không trả chi tiết cho giám sát', (string) config('vanishop.health.token') === ''],
            ['warning', 'VANI_TRUSTED_PROXIES trống — sau LB/CDN, IP khách và HTTPS sẽ sai', trim((string) config('vanishop.trusted_proxies')) === ''],
            ['warning', 'VANI_TRUSTED_PROXIES=* chỉ an toàn khi origin không nhận lưu lượng trực tiếp và proxy ghi đè X-Forwarded-*', trim((string) config('vanishop.trusted_proxies')) === '*'],
            // Storefront ngoài (G35/G36): headless thiếu URL → link trong email/API/thanh toán trỏ về Blade đã tắt.
            ...array_map(fn (string $problem): array => ['error', self::STOREFRONT_PROBLEMS[$problem], true], StorefrontOrigin::problems()),
            ['error', 'Webhook đồng bộ cache storefront cần URL HTTPS hợp lệ và bí mật HMAC riêng từ 32 ký tự',
                (filled(config('vanishop.storefront.revalidate_url')) || filled(config('vanishop.storefront.revalidate_secret'))) && ! DeliverCacheInvalidation::configured()],
            ...$this->storeChecks(),
            ['warning', 'Backup chỉ lưu trên disk local — đặt VANI_BACKUP_DISKS=s3_backup (bucket riêng, khác vùng)', array_diff((array) config('backup.backup.destination.disks'), ['local']) === []],
            ['warning', 'VANI_ALERT_EMAILS trống — cảnh báo tự động chỉ ghi log', (array) config('vanishop.alerts.mail_to') === []],
            ['warning', 'VANI_HOOKS_STRICT đang bật — lỗi kiểu dữ liệu của hook sẽ ném exception thay vì ghi log', (bool) config('vanishop.hooks.strict')],
            ['error', 'QUEUE_CONNECTION='.config('queue.default').' không có trong config/queue.php — request có xếp job (đặt đơn) sẽ lỗi 500; dùng database hoặc redis', config('queue.connections.'.config('queue.default')) === null],
            ...$this->redisChecks(),
        ];
    }

    /**
     * Queue, cache, session theo số web node (ADR-052): một node dùng database/file là đủ, chỉ cảnh báo store không giữ
     * dữ liệu giữa các request; nhiều node cần Redis dùng chung.
     *
     * @return list<array{0: 'error'|'warning', 1: string, 2: bool}>
     */
    private function storeChecks(): array
    {
        $queue = (string) config('queue.default');
        $cache = (string) config('cache.default');
        $session = (string) config('session.driver');

        if ((int) config('vanishop.deployment.web_nodes', 1) > 1) {
            return [
                ['warning', 'QUEUE_CONNECTION nên là redis (Horizon) khi chạy nhiều web node', in_array($queue, ['sync', 'database'], true)],
                ['warning', 'CACHE_STORE nên là redis khi chạy nhiều web node (dùng chung giữa server, khoá scheduler onOneServer)', in_array($cache, ['file', 'array', 'database'], true)],
                ['warning', 'SESSION_DRIVER nên là redis khi chạy nhiều web node', in_array($session, ['file', 'array'], true)],
            ];
        }

        return [
            ['warning', 'QUEUE_CONNECTION=sync chạy job ngay trong request (gửi email, xử lý sau đặt đơn) — dùng database', $queue === 'sync'],
            ['warning', 'CACHE_STORE=array không giữ cache giữa các request (cache trang, giới hạn tần suất, khoá) — dùng database hoặc file', $cache === 'array'],
            ['warning', 'SESSION_DRIVER=array không giữ phiên đăng nhập — dùng database hoặc file', $session === 'array'],
        ];
    }

    /**
     * Redis giữ queue/session phải dùng `maxmemory-policy noeviction`: chính sách xoá khoá khi đầy bộ nhớ (allkeys-lru…)
     * sẽ âm thầm xoá job (đơn không được xử lý tiếp) và phiên đăng nhập. Cache nên ở instance riêng với allkeys-lru.
     *
     * @return list<array{0: 'error'|'warning', 1: string, 2: bool}>
     */
    private function redisChecks(): array
    {
        $queues = app(QueueWait::class);
        $durable = array_filter([
            'queue' => $queues->driver() === 'redis' ? (string) config('queue.connections.'.config('queue.default').'.connection', 'default') : null,
            'session' => config('session.driver') === 'redis' ? (string) (config('session.connection') ?? 'default') : null,
        ]);

        $checks = [];
        foreach (array_unique($durable) as $connection) {
            $users = implode(', ', array_keys($durable, $connection, true));
            $policy = $this->evictionPolicy($connection);
            $checks[] = ['error', "Redis [{$connection}] ({$users}) không kết nối được", $policy === null];
            $checks[] = ['error', "Redis [{$connection}] ({$users}) đang dùng maxmemory-policy {$policy} — đặt noeviction, nếu không job/phiên đăng nhập có thể bị xoá khi đầy bộ nhớ (cache để instance riêng)", $policy !== null && $policy !== 'noeviction'];
        }

        return [...$checks, ...$this->redisCacheChecks()];
    }

    /**
     * Cache trên Redis: DB cache trùng DB của queue/phiên thì "Xoá cache" trong Admin bị chặn (FLUSHDB xoá cả job và phiên).
     *
     * @return list<array{0: 'error'|'warning', 1: string, 2: bool}>
     */
    private function redisCacheChecks(): array
    {
        $store = (array) config('cache.stores.'.config('cache.default'), []);
        if (($store['driver'] ?? null) !== 'redis') {
            return [];
        }
        $connection = (string) ($store['connection'] ?? 'default');

        return [
            ['warning', "Cache Redis [{$connection}] trùng DB với kết nối default (queue/phiên) — đặt REDIS_CACHE_DB khác REDIS_DB để xoá được cache ở Admin", RedisCacheDatabase::sharesWithDefault($connection)],
        ];
    }

    private function evictionPolicy(string $connection): ?string
    {
        try {
            $info = Redis::connection($connection)->command('info', ['memory']);
        } catch (Throwable) {
            return null;
        }

        return is_array($info) ? (string) ($info['maxmemory_policy'] ?? $info['Memory']['maxmemory_policy'] ?? '') : null;
    }
}
