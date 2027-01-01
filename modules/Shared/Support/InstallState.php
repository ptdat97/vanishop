<?php

declare(strict_types=1);

namespace Modules\Shared\Support;

use Illuminate\Support\Facades\File;

/**
 * Trang cài đặt `/install` có đang mở không.
 *
 * Mở khi chưa có APP_KEY, hoặc khi lượt cài trên trình duyệt đã ghi `.env` mà chưa xong (file `installing`). Dấu `installed`
 * nằm trong storage dùng chung giữa các release và thắng cả hai: cửa hàng đang chạy mà mất `.env` thì báo lỗi như thường,
 * không mở trang cài đặt cho người lạ trỏ tên miền sang database của họ.
 */
final class InstallState
{
    public static function isOpen(): bool
    {
        if ((string) config('app.key') !== '' && ! is_file(self::installingPath())) {
            return false;
        }

        return ! is_file(self::installedPath());
    }

    public static function begin(): void
    {
        File::put(self::installingPath(), now()->toIso8601String());
    }

    public static function finish(): void
    {
        File::put(self::installedPath(), now()->toIso8601String());
        File::delete(self::installingPath());
    }

    private static function installingPath(): string
    {
        return storage_path('framework/vanishop-installing');
    }

    private static function installedPath(): string
    {
        return storage_path('app/vanishop-installed');
    }
}
