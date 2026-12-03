<?php

declare(strict_types=1);

namespace Modules\Shared\Support;

/**
 * Cầu dao Redis của store cache theo từng node (ADR-053): file đánh dấu trong `storage/framework/cache`, một file cho
 * mỗi kết nối Redis. Có file = Redis lỗi, mọi request của node đi thẳng store dự phòng thay vì chờ kết nối lỗi (mỗi lần
 * thử mất tới `REDIS_TIMEOUT`). File cũ quá `retry_after` giây thì một request thử lại Redis.
 *
 * File (không phải biến tĩnh) vì PHP-FPM không giữ trạng thái giữa các request; không phải cache vì chính cache đang lỗi.
 */
final class RedisCacheBreaker
{
    private const string PREFIX = 'redis-down-';

    public function __construct(private readonly string $connection, private readonly int $retryAfter) {}

    /**
     * Unix timestamp lúc cầu dao mở (lần thử Redis gần nhất thất bại), null = đang đóng.
     */
    public function openedAt(): ?int
    {
        $path = $this->path();
        clearstatcache(true, $path);
        $time = @filemtime($path);

        return $time === false ? null : $time;
    }

    /**
     * Đang mở và chưa tới lúc thử lại.
     */
    public function isOpen(): bool
    {
        $openedAt = $this->openedAt();

        return $openedAt !== null && time() - $openedAt < $this->retryAfter;
    }

    /**
     * Mở cầu dao. Trả true khi chính lần gọi này mở (để chỉ một tiến trình dọn store dự phòng và ghi log).
     */
    public function trip(): bool
    {
        $path = $this->path();
        $directory = dirname($path);
        if (! is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }
        $handle = @fopen($path, 'x');
        if ($handle === false) {
            @touch($path);

            return false;
        }
        fclose($handle);

        return true;
    }

    /**
     * Đóng cầu dao sau khi Redis trả lời lại. Trả true khi chính lần gọi này đóng (để chỉ một tiến trình xoá dữ liệu cũ).
     */
    public function close(): bool
    {
        return @unlink($this->path());
    }

    /**
     * @return array<string, int> kết nối Redis → lúc mở, của mọi cầu dao đang mở trên node này
     */
    public static function opened(): array
    {
        $opened = [];
        foreach (glob(self::directory().'/'.self::PREFIX.'*') ?: [] as $path) {
            $time = @filemtime($path);
            if ($time !== false) {
                $opened[substr(basename($path), strlen(self::PREFIX))] = $time;
            }
        }

        return $opened;
    }

    private function path(): string
    {
        return self::directory().'/'.self::PREFIX.preg_replace('/[^A-Za-z0-9_-]/', '_', $this->connection);
    }

    private static function directory(): string
    {
        return storage_path('framework/cache');
    }
}
