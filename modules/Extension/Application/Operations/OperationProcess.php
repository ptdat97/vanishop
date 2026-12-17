<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Operations;

/**
 * Tiến trình chạy một lượt tác vụ vận hành: PID + tên máy chủ ghi cùng trạng thái "đang chạy", để trang Tác vụ vận hành biết
 * lượt đã chết mà không chờ ngưỡng thời gian. Chỉ kiểm tra được trên cùng máy chủ; khác máy hoặc thiếu extension posix thì
 * coi là còn sống (trang dùng ngưỡng thời gian).
 */
final class OperationProcess
{
    /** errno EPERM: tiến trình tồn tại nhưng thuộc user khác (worker chạy bằng user khác PHP-FPM). */
    private const int NOT_PERMITTED = 1;

    /**
     * @return array{pid: int|null, host: string|null}
     */
    public static function current(): array
    {
        $pid = getmypid();
        $host = gethostname();

        return ['pid' => $pid === false ? null : $pid, 'host' => $host === false ? null : $host];
    }

    public static function alive(int $pid, ?string $host): bool
    {
        if ($host !== self::current()['host'] || ! function_exists('posix_kill')) {
            return true;
        }

        return posix_kill($pid, 0) || posix_get_last_error() === self::NOT_PERMITTED;
    }
}
