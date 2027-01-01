<?php

use Illuminate\Support\Facades\Process;

/*
| Hosting nạp pcntl nhưng chặn hàm của nó (bootstrap/signals.php): chạy tiến trình PHP thật với `disable_functions`.
*/
it('worker và lịch chạy được khi hosting chặn hàm pcntl', function (array $command) {
    $blocked = 'pcntl_async_signals,pcntl_signal,pcntl_signal_get_handler,pcntl_alarm';
    $environment = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync'];

    $result = Process::path(base_path())->env($environment)->timeout(60)
        ->run([PHP_BINARY, '-d', "disable_functions={$blocked}", 'artisan', ...$command]);

    expect($result->output().$result->errorOutput())->not->toContain('undefined function')
        ->and($result->exitCode())->toBe(0);
})->with([
    'queue:work' => [['queue:work', 'sync', '--queue=khong-co', '--stop-when-empty', '--max-time=5']],
    'tác vụ withoutOverlapping' => [['schedule:test', '--name=vani:cache:prune-durable']],
])->skip(! extension_loaded('pcntl'), 'Máy không có pcntl.');
