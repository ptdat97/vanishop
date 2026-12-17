<?php

declare(strict_types=1);

namespace Modules\Shared\Support;

/**
 * Kết nối Redis của cache có trùng host/port/DB với kết nối `default` (queue, phiên, Horizon) không: trùng thì FLUSHDB
 * (nút xoá cache ở Admin) xoá cả job và phiên đăng nhập.
 */
final class RedisCacheDatabase
{
    public static function sharesWithDefault(string $connection): bool
    {
        $database = fn (string $name): string => config("database.redis.{$name}.host").':'.config("database.redis.{$name}.port").'/'.config("database.redis.{$name}.database");

        return $database($connection) === $database('default');
    }
}
