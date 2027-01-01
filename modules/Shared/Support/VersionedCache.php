<?php

declare(strict_types=1);

namespace Modules\Shared\Support;

use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Nhớ một giá trị kèm phiên bản. `Cache::remember()` + `Cache::forget()` để lọt bản cũ: request đọc DB trước khi dữ liệu đổi
 * nhưng ghi cache sau `forget()` thì giá trị cũ ở lại tới hết hạn. Ở đây bản ghi mang phiên bản đọc **trước** khi tính, nên
 * bản tính từ dữ liệu cũ không còn khớp sau `rotate()`.
 */
final class VersionedCache
{
    private const string VERSION_SUFFIX = ':version';

    /**
     * @template T
     *
     * @param  Closure(): T  $compute
     * @return T
     */
    public static function remember(Repository $cache, string $key, int $ttl, Closure $compute): mixed
    {
        $versionKey = $key.self::VERSION_SUFFIX;
        // Một lượt đọc: nơi gọi chạy ở mọi request.
        $cached = $cache->many([$versionKey, $key]);
        [$version, $entry] = [$cached[$versionKey] ?? null, $cached[$key] ?? null];
        if (is_string($version) && is_array($entry) && ($entry['version'] ?? null) === $version && array_key_exists('value', $entry)) {
            return $entry['value'];
        }
        if (! is_string($version)) {
            $version = self::version($cache, $versionKey);
        }

        $value = $compute();
        $cache->put($key, ['version' => $version, 'value' => $value], $ttl);

        return $value;
    }

    /** Dữ liệu của `remember($key)` đã đổi. Gọi sau commit. */
    public static function rotate(Repository $cache, string $key): void
    {
        self::rotateVersion($cache, $key.self::VERSION_SUFFIX);
    }

    /** Phiên bản đang dùng ở `$versionKey`; chưa có thì tạo, hai request cùng tạo nhận chung một phiên bản. */
    public static function version(Repository $cache, string $versionKey): string
    {
        $version = $cache->get($versionKey);
        if (! is_string($version)) {
            $cache->add($versionKey, Str::random(16));
            $version = (string) $cache->get($versionKey);
        }

        return $version;
    }

    /**
     * Thay phiên bản. Store lỗi không làm hỏng thao tác đã lưu vào DB, nhưng bản cũ có thể còn được đọc tới hết hạn nên
     * phải để lại dấu vết cho người vận hành.
     */
    public static function rotateVersion(Repository $cache, string $versionKey): void
    {
        try {
            $cache->forever($versionKey, Str::random(16));
        } catch (Throwable $exception) {
            Log::error('Không làm mới được cache: dữ liệu cũ có thể còn được dùng tối đa một ngày. Khi cache hoạt động lại, chạy `php artisan cache:clear`.', ['key' => $versionKey, 'error' => $exception->getMessage()]);
        }
    }
}
