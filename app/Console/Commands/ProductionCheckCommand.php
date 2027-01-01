<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Observability\HealthCheck;
use App\Observability\QueueWait;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Vite;
use Modules\Extension\Application\Plugins\ManifestRepository;
use Modules\Extension\Application\Plugins\PluginDoctor;
use Modules\Storefront\Application\PageCache\PageCacheMode;
use Modules\Storefront\Application\Seo\StoreShare;
use Throwable;

final class ProductionCheckCommand extends Command
{
    protected $signature = 'vani:production:check
        {--runtime : Kiểm tra thêm scheduler, outbox và queue worker (Horizon hoặc queue:work) sau khi khởi động worker}
        {--json : In kết quả dạng JSON}';

    protected $description = 'Kiểm tra mức sẵn sàng kỹ thuật của bản phát hành production';

    public function handle(PluginDoctor $doctor, HealthCheck $health): int
    {
        $runtime = (bool) $this->option('runtime');
        $checks = [
            'security' => $this->probe(fn (): array => $this->callSilently('vani:security:check') === self::SUCCESS
                ? $this->passed()
                : ['status' => 'fail', 'detail' => 'Chạy vani:security:check để xem lỗi cấu hình.']),
            'plugins' => $this->probe(fn (): array => $this->plugins($doctor)),
            'assets' => $this->probe($this->assets(...)),
            'command_line' => $this->commandLine(),
            'backup_destination' => $this->backupDestination(),
            'page_cache' => $this->probe($this->pageCache(...)),
            'pulse' => $this->probe($this->pulse(...)),
            'search_index' => $this->probe(fn (): array => $this->callSilently('vani:catalog:search-index') === self::SUCCESS
                ? $this->passed()
                : ['status' => 'fail', 'detail' => 'Tìm kiếm trả thiếu sản phẩm. Chạy vani:catalog:search-index --repair.']),
            'link_sharing' => $this->probe($this->linkSharing(...)),
        ];

        foreach ($health->run()['checks'] as $name => $check) {
            if (! $runtime && in_array($name, ['integration_outbox', 'scheduler'], true)) {
                continue;
            }
            $status = match ($check['status']) {
                'ok' => 'ok',
                'degraded' => $name === 'integration_outbox' ? 'warning' : 'fail',
                default => 'fail',
            };
            $checks[$name] = ['status' => $status, 'detail' => $check['detail'] ?? ''];
        }

        if ($runtime) {
            $checks['queue_worker'] = $this->probe($this->queueWorker(...));
        }

        $statuses = array_column($checks, 'status');
        $status = match (true) {
            in_array('fail', $statuses, true) => 'fail',
            in_array('warning', $statuses, true) => 'warning',
            default => 'ok',
        };

        if ($this->option('json')) {
            $this->line(json_encode(['status' => $status, 'checks' => $checks], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        } else {
            $this->table(['Kiểm tra', 'Trạng thái', 'Chi tiết'], collect($checks)
                ->map(fn (array $check, string $name): array => [$name, $check['status'], $check['detail']])->values()->all());
        }

        return $status === 'fail' ? self::FAILURE : self::SUCCESS;
    }

    /**
     * PHP dòng lệnh: hosting hay chặn `proc_open` (lịch chạy và sao lưu cần) hoặc không có pcntl (không ngắt được việc treo).
     *
     * @return array{status: string, detail: string}
     */
    private function commandLine(): array
    {
        $blocked = array_map(trim(...), explode(',', (string) ini_get('disable_functions')));

        return match (true) {
            ! function_exists('proc_open') => ['status' => 'fail', 'detail' => 'PHP dòng lệnh chặn proc_open: tác vụ định kỳ và sao lưu không chạy. Nhờ nhà cung cấp mở.'],
            ! extension_loaded('pcntl') || array_intersect(['pcntl_async_signals', 'pcntl_signal', 'pcntl_alarm'], $blocked) !== [] => ['status' => 'warning', 'detail' => 'PHP dòng lệnh không dùng được pcntl: worker vẫn chạy nhưng không tự ngắt việc bị treo.'],
            default => $this->passed(),
        };
    }

    /** @return array{status: string, detail: string} */
    private function backupDestination(): array
    {
        foreach ((array) config('backup.backup.destination.disks') as $disk) {
            $target = (array) config("filesystems.disks.{$disk}");
            if (($target['driver'] ?? null) === 's3' && trim((string) ($target['bucket'] ?? '')) !== '') {
                return $this->passed();
            }
        }

        return ['status' => 'fail', 'detail' => 'Cần đích backup ngoài VPS. Đặt VANI_BACKUP_DISKS=s3_backup và VANI_BACKUP_S3_BUCKET.'];
    }

    /** @return array{status: string, detail: string} */
    private function plugins(PluginDoctor $doctor): array
    {
        $issues = $doctor->diagnose();
        $blocking = array_filter($issues, fn (array $issue): bool => $issue['level'] === PluginDoctor::ERROR
            || in_array($issue['code'], ['upgrade_pending', 'migrations_pending', 'system_not_installed'], true));
        if ($blocking !== []) {
            $codes = array_map(fn (array $issue): string => "{$issue['plugin']}/{$issue['code']}", $blocking);

            return ['status' => 'fail', 'detail' => implode(', ', $codes).'. Xem vani:plugin:doctor.'];
        }

        return $issues === [] ? $this->passed() : ['status' => 'warning', 'detail' => 'Xem cảnh báo bằng vani:plugin:doctor.'];
    }

    /** @return array{status: string, detail: string} */
    private function assets(): array
    {
        if (Vite::isRunningHot()) {
            return ['status' => 'fail', 'detail' => 'Release có file hot của Vite.'];
        }
        $path = public_path('build/manifest.json');
        if (! File::isFile($path)) {
            return ['status' => 'fail', 'detail' => 'Thiếu public/build/manifest.json của artifact CI.'];
        }
        $manifest = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);
        foreach (['resources/js/admin.ts', 'custom/theme/vani-base/css/app.css', 'custom/theme/vani-base/js/app.js'] as $entry) {
            if (! is_string($manifest[$entry]['file'] ?? null)) {
                return ['status' => 'fail', 'detail' => "Manifest thiếu entry {$entry}."];
            }
        }
        // Bản build dựng ở máy thiếu custom/plugin (ADR-063) vẫn hợp lệ, nhưng trang Admin của plugin không mở được.
        $unbuilt = [];
        foreach (app(ManifestRepository::class)->all() as $id => $plugin) {
            foreach (['Pages', 'AdminEditors'] as $directory) {
                $source = $plugin->path.'/Resources/js/'.$directory;
                foreach (File::isDirectory($source) ? File::allFiles($source) : [] as $file) {
                    $entry = str_replace('\\', '/', substr($file->getPathname(), strlen(base_path()) + 1));
                    if ($file->getExtension() === 'vue' && ! isset($manifest[$entry])) {
                        $unbuilt[$id] = $id;
                    }
                }
            }
        }
        if ($unbuilt !== []) {
            return ['status' => 'fail', 'detail' => 'Bản build thiếu trang của plugin: '.implode(', ', $unbuilt).'. Build lại từ đúng cặp Core và plugin của release.'];
        }
        foreach ($manifest as $chunk) {
            foreach ([$chunk['file'] ?? null, ...($chunk['css'] ?? []), ...($chunk['assets'] ?? [])] as $file) {
                if (! is_string($file) || ! File::isFile(public_path('build/'.$file))) {
                    return ['status' => 'fail', 'detail' => 'Artifact thiếu file được khai báo trong manifest.'];
                }
            }
        }

        return $this->passed();
    }

    /**
     * Cache trang (ADR-051): nhiều server cần store dùng chung — store `file` thì mỗi server một bản cache và lô xoá chỉ đổi
     * phiên bản tag trên server chạy scheduler, server khác phục vụ trang cũ tới hết hạn (1 giờ). Một server (ADR-052) dùng
     * `file` được; `array` không giữ gì giữa các request.
     *
     * @return array{status: string, detail: string}
     */
    private function pageCache(): array
    {
        if (PageCacheMode::current() === PageCacheMode::OFF) {
            return $this->passed();
        }
        $driver = (string) config('cache.stores.'.config('cache.default').'.driver');

        $unshared = (int) config('vanishop.deployment.web_nodes', 1) > 1 ? ['file', 'array'] : ['array'];

        return in_array($driver, $unshared, true)
            ? ['status' => 'warning', 'detail' => "Cache trang dùng store {$driver}: {$driver} không dùng chung giữa server (VANI_WEB_NODES > 1) hoặc không giữ giữa các request (array). Dùng CACHE_STORE=redis hoặc database."]
            : $this->passed();
    }

    /**
     * Pulse ghi thẳng DB (`storage`): mỗi request (cả lượt trúng cache trang) ghi MySQL và chờ khoá dòng `pulse_aggregates`
     * của request khác — thử tải trang chủ trúng cache chỉ còn ~1/6 thông lượng so với ingest qua Redis.
     *
     * @return array{status: string, detail: string}
     */
    private function pulse(): array
    {
        if (! config('pulse.enabled') || config('pulse.ingest.driver') === 'redis') {
            return $this->passed();
        }

        return ['status' => 'warning', 'detail' => 'Pulse ghi thẳng DB ở mỗi request. Đặt PULSE_INGEST_DRIVER=redis (scheduler chạy vani:pulse:digest mỗi phút).'];
    }

    /**
     * Thiếu mô tả hoặc ảnh chung thì link trang chủ, danh mục dán vào mạng xã hội chỉ hiện tên cửa hàng.
     *
     * @return array{status: string, detail: string}
     */
    private function linkSharing(): array
    {
        $share = app(StoreShare::class)->defaults();
        $missing = array_keys(array_filter(['mô tả cửa hàng' => $share['description'] === null, 'ảnh chia sẻ link' => $share['image'] === null]));

        return $missing === []
            ? $this->passed()
            : ['status' => 'warning', 'detail' => 'Chưa nhập '.implode(' và ', $missing).'. Vào Admin → Cài đặt → SEO & tìm kiếm.'];
    }

    /**
     * Queue worker theo số web node (ADR-052): `redis` cần Horizon đang chạy; `database` (một web node, supervisor
     * `queue:work`) không có trạng thái worker để hỏi nên kiểm job sẵn sàng không chờ quá ngưỡng cảnh báo.
     *
     * @return array{status: string, detail: string}
     */
    private function queueWorker(): array
    {
        $queues = app(QueueWait::class);

        return match ($queues->driver()) {
            'redis' => $this->callSilently('horizon:status') === self::SUCCESS
                ? $this->passed()
                : ['status' => 'fail', 'detail' => 'Horizon chưa chạy hoặc đang tạm dừng: job trên Redis không được xử lý. Xem horizon:status.'],
            'database' => $this->databaseWorker($queues),
            default => ['status' => 'fail', 'detail' => 'Cần QUEUE_CONNECTION=database (một web node, queue:work) hoặc redis (Horizon).'],
        };
    }

    /** @return array{status: string, detail: string} */
    private function databaseWorker(QueueWait $queues): array
    {
        $limit = (int) config('vanishop.alerts.queue_wait_seconds');
        $slow = array_filter($queues->seconds(), fn (int $seconds): bool => $seconds > $limit);

        return $slow === []
            ? $this->passed()
            : ['status' => 'fail', 'detail' => 'Job chờ quá '.$limit.'s ('.implode(', ', array_keys($slow)).'): queue:work (supervisor, hoặc cron trên cPanel) chưa chạy hoặc chưa queue:restart sau deploy.'];
    }

    /**
     * @param  Closure(): array{status: string, detail: string}  $check
     * @return array{status: string, detail: string}
     */
    private function probe(Closure $check): array
    {
        try {
            return $check();
        } catch (Throwable $exception) {
            return ['status' => 'fail', 'detail' => 'Không chạy được kiểm tra ('.class_basename($exception).').'];
        }
    }

    /** @return array{status: string, detail: string} */
    private function passed(): array
    {
        return ['status' => 'ok', 'detail' => ''];
    }
}
