<?php

declare(strict_types=1);

namespace App\Observability;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Extension\Application\PendingMigrations;
use Modules\Extension\Application\Plugins\RequiredExtensions;
use Modules\Extension\Domain\Plugin\PluginStatus;
use Modules\Extension\Persistence\Models\PluginRecord;
use Modules\Shared\Support\RedisCacheBreaker;
use Modules\Shared\Support\StorefrontOrigin;
use Throwable;

/**
 * Health check tổng hợp (GET /health, Phase 6): ok | degraded | fail theo từng thành phần. `fail` → HTTP 503 (LB rút
 * node); `degraded` → 200 nhưng giám sát cảnh báo.
 */
final class HealthCheck
{
    public const string HEARTBEAT_KEY = 'vani:heartbeat:scheduler';

    private const int OUTBOX_BACKLOG_DEGRADED = 1_000;

    private const int SCHEDULER_STALE_SECONDS = 300;

    public function __construct(private readonly RequiredExtensions $required, private readonly PendingMigrations $migrations) {}

    /**
     * @return array{status: string, checks: array<string, array{status: string, detail?: string}>}
     */
    public function run(): array
    {
        $checks = [
            'database' => $this->check(function (): array {
                DB::select('select 1');

                return ['status' => 'ok'];
            }),
            // Deploy quên `php artisan migrate`: trang có thể lỗi 500 (thiếu bảng/cột).
            'migrations' => $this->check(function (): array {
                $pending = $this->migrations->names();

                return $pending === [] ? ['status' => 'ok'] : ['status' => 'degraded', 'detail' => count($pending).' migration chưa chạy'];
            }),
            'cache' => $this->check(function (): array {
                // Chuỗi (không phải số): Redis trả số nguyên về dạng chuỗi, so sánh `=== 1` luôn sai trên production.
                $probe = bin2hex(random_bytes(8));
                $key = 'vani:health:probe:'.$probe;
                Cache::put($key, $probe, 10);
                if (Cache::get($key) !== $probe) {
                    return ['status' => 'fail', 'detail' => 'không đọc lại được giá trị'];
                }
                $store = (array) config('cache.stores.'.config('cache.default'), []);
                $redisDown = ($store['driver'] ?? null) === 'redis' && (string) ($store['fallback'] ?? '') !== ''
                    && new RedisCacheBreaker((string) ($store['connection'] ?? 'default'), 1)->openedAt() !== null;

                // Redis lỗi, cache đang chạy trên store dự phòng (ADR-053): vẫn phục vụ được nhưng chậm hơn, cần xử lý.
                return $redisDown
                    ? ['status' => 'degraded', 'detail' => 'Redis lỗi, đang dùng store dự phòng '.$store['fallback']]
                    : ['status' => 'ok'];
            }),
            'required_extensions' => $this->check(function (): array {
                $enabled = PluginRecord::query()->where('status', PluginStatus::Enabled)->pluck('id')->all();
                $missing = $this->required->missing($enabled);

                return $missing === [] ? ['status' => 'ok'] : ['status' => 'fail', 'detail' => 'thiếu: '.implode(', ', $missing)];
            }),
            'integration_outbox' => $this->check(function (): array {
                $backlog = DB::table('integration_outbox')->whereIn('status', ['pending', 'processing'])->count();
                $failed = DB::table('integration_outbox')->whereIn('status', ['failed', 'dead'])->count();

                return [
                    'status' => $backlog > self::OUTBOX_BACKLOG_DEGRADED || $failed > 0 ? 'degraded' : 'ok',
                    'detail' => "tồn {$backlog}, lỗi/dead {$failed}",
                ];
            }),
            // Storefront ngoài (G35/G36): cấu hình sai thì link gửi khách hỏng, API vẫn chạy → degraded.
            'storefront' => $this->check(function (): array {
                $problems = StorefrontOrigin::problems();

                return $problems === [] ? ['status' => 'ok', 'detail' => StorefrontOrigin::mode()] : ['status' => 'degraded', 'detail' => implode('; ', $problems)];
            }),
            'scheduler' => $this->check(function (): array {
                $beat = Cache::get(self::HEARTBEAT_KEY);
                if (! is_numeric($beat)) { // Redis trả timestamp về dạng chuỗi
                    return ['status' => 'degraded', 'detail' => 'chưa có nhịp (schedule:run chưa chạy?)'];
                }
                $age = time() - (int) $beat;

                return $age > self::SCHEDULER_STALE_SECONDS ? ['status' => 'degraded', 'detail' => "nhịp cuối {$age}s trước"] : ['status' => 'ok'];
            }),
        ];

        $statuses = array_column($checks, 'status');

        return [
            'status' => in_array('fail', $statuses, true) ? 'fail' : (in_array('degraded', $statuses, true) ? 'degraded' : 'ok'),
            'checks' => $checks,
        ];
    }

    /**
     * @param  callable(): array{status: string, detail?: string}  $probe
     * @return array{status: string, detail?: string}
     */
    private function check(callable $probe): array
    {
        try {
            return $probe();
        } catch (Throwable $exception) {
            return ['status' => 'fail', 'detail' => class_basename($exception)];
        }
    }
}
