<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Plugins;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Modules\Extension\Domain\Plugin\PluginStatus;
use Modules\Extension\Persistence\Models\PluginRecord;
use Modules\Shared\Support\VersionedCache;

/**
 * Plugin có đang bật không. Plugin bật/tắt cho cả cửa hàng (ADR-028) — không có phạm vi brand/kênh.
 */
final class PluginActivation
{
    private const string CACHE_KEY = 'vani:plugins:state';

    private const int TTL_SECONDS = 86400;

    /** @var array<string, string>|null plugin id => trạng thái (enabled | draining) */
    private ?array $enabled = null;

    private int $version = 0;

    /** Đang bật hoặc đang ngừng (draining) — implementation vẫn tham gia flow. */
    public function isActive(string $pluginId): bool
    {
        return isset($this->enabledIds()[$pluginId]);
    }

    /** Đang ngừng: không nhận giao dịch mới (Extensions::acceptsNewTransactions). */
    public function isDraining(string $pluginId): bool
    {
        return ($this->enabledIds()[$pluginId] ?? null) === PluginStatus::Draining->value;
    }

    /**
     * @return list<string> plugin đang bật hoặc đang ngừng
     */
    public function ids(): array
    {
        return array_keys($this->enabledIds());
    }

    public function flush(): void
    {
        $this->enabled = null;
        $this->version++;
    }

    /**
     * Gọi khi trạng thái plugin đổi (PluginManager): bỏ cache dùng chung. Đổi trạng thái không chạy trong transaction (có migration).
     */
    public static function forgetCache(): void
    {
        VersionedCache::rotate(Cache::store(), self::CACHE_KEY);
    }

    /** Tăng mỗi lần flush — ScopedExtensions dùng để biết kết quả `tagged()` đã ghi nhớ có còn đúng. */
    public function version(): int
    {
        return $this->version;
    }

    /**
     * Plugin đang bật — lưu trong cache dùng chung (redis/database ở production) để request/job không truy vấn DB.
     *
     * @return array<string, string>
     */
    private function enabledIds(): array
    {
        if ($this->enabled !== null) {
            return $this->enabled;
        }

        try {
            // Hạn 1 ngày làm lưới an toàn: sót một chỗ forgetCache() thì tối đa một ngày sau tự đọc lại DB (§6b L61).
            $ids = VersionedCache::remember(Cache::store(), self::CACHE_KEY, self::TTL_SECONDS, fn (): array => PluginRecord::query()
                ->whereIn('status', [PluginStatus::Enabled, PluginStatus::Draining])
                ->get(['id', 'status'])
                ->mapWithKeys(fn (PluginRecord $record): array => [(string) $record->id => $record->status->value])
                ->all());
        } catch (QueryException) {
            // Bảng chưa có (đang cài/migrate) → coi như không plugin nào bật, không cache.
            $ids = [];
        }

        return $this->enabled = array_map('strval', $ids);
    }
}
