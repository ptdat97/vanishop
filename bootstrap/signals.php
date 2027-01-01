<?php

declare(strict_types=1);

/*
| Nhiều hosting nạp extension `pcntl` nhưng chặn các hàm của nó bằng `disable_functions`. Laravel chỉ hỏi
| `extension_loaded('pcntl')` rồi gọi thẳng, nên `queue:work` và `schedule:run` chết ngay khi mở. PHP 8 bỏ hẳn hàm bị chặn
| khỏi bảng hàm, nên khai lại được ở đây: không làm gì, giống máy không có pcntl (worker chạy, không ngắt được việc treo).
*/
if (extension_loaded('pcntl')) {
    if (! function_exists('pcntl_async_signals')) {
        function pcntl_async_signals(?bool $enable = null): bool
        {
            return false;
        }
    }
    if (! function_exists('pcntl_signal')) {
        function pcntl_signal(int $signal, mixed $handler, bool $restart_syscalls = true): bool
        {
            return false;
        }
    }
    if (! function_exists('pcntl_signal_get_handler')) {
        function pcntl_signal_get_handler(int $signal): mixed
        {
            return SIG_DFL;
        }
    }
    if (! function_exists('pcntl_alarm')) {
        function pcntl_alarm(int $seconds): int
        {
            return 0;
        }
    }
}
