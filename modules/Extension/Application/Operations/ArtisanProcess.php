<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Operations;

use Illuminate\Console\Application as Artisan;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\ProcessUtils;
use Modules\Shared\Contracts\Data\OperationTask;

/**
 * Chạy lệnh Artisan của tác vụ vận hành trong tiến trình `php artisan …` riêng: chạy chờ xong (`run`, tác vụ `RUN_NOW` bấm
 * trong Admin — request web không có lệnh console của module, chúng chỉ đăng ký khi chạy dòng lệnh) hoặc tách rời không giới
 * hạn thời gian (`start`, tác vụ `RUN_BACKGROUND`, như `runInBackground` của scheduler). Tiến trình con nhận "lượt chạy tay
 * của ai" qua Laravel Context (`__LARAVEL_CONTEXT`) và tự ghi nhận lượt chạy (OperationRunRecorder); đầu ra ghi vào file log
 * riêng của tác vụ. Binary PHP tìm như Artisan (biến môi trường `PHP_BINARY` để chỉ định khi PHP-FPM không thấy `php`).
 */
final class ArtisanProcess
{
    /** Khoá Context ẩn mang lượt chạy tay sang tiến trình con. */
    public const string CONTEXT_KEY = 'vani.operation_run';

    public static function logPath(OperationTask $task): string
    {
        return storage_path("logs/operations/{$task->key}.log");
    }

    /** Chạy và chờ xong; quá `$timeoutSeconds` thì tiến trình bị dừng (ProcessTimedOutException). */
    public function run(OperationTask $task, ?int $staffId, int $timeoutSeconds): ProcessResult
    {
        return $this->pending($task, $staffId, detached: false)->timeout($timeoutSeconds)->run($this->commandLine($task));
    }

    /** Mở tiến trình tách rời rồi trả về ngay. */
    public function start(OperationTask $task, ?int $staffId): void
    {
        $this->pending($task, $staffId, detached: true)->forever()->run($this->commandLine($task).' &');
    }

    private function pending(OperationTask $task, ?int $staffId, bool $detached): PendingProcess
    {
        $log = self::logPath($task);
        File::ensureDirectoryExists(dirname($log));
        $context = Context::scope(
            fn (): string => (string) json_encode(Context::dehydrate()),
            hidden: [self::CONTEXT_KEY => ['task' => $task->key, 'staff' => $staffId, 'output' => $log, 'detached' => $detached]],
        );

        return Process::path(base_path())->env(['__LARAVEL_CONTEXT' => $context]);
    }

    private function commandLine(OperationTask $task): string
    {
        return Artisan::formatCommandString($task->manualCommand).' > '.ProcessUtils::escapeArgument(self::logPath($task)).' 2>&1';
    }
}
