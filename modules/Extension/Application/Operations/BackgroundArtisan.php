<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Operations;

use Illuminate\Console\Application as Artisan;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\ProcessUtils;
use Modules\Shared\Contracts\Data\OperationTask;

/**
 * Mở lệnh Artisan của tác vụ chạy nền thành tiến trình tách rời (như `runInBackground` của scheduler): job trên queue trả về
 * ngay, tiến trình chạy tới khi xong, không bị timeout của queue. Tiến trình con nhận "lượt chạy tay của ai" qua Laravel
 * Context (`__LARAVEL_CONTEXT`) và tự ghi nhận lượt chạy (OperationRunRecorder); đầu ra ghi vào file log riêng của tác vụ.
 */
final class BackgroundArtisan
{
    /** Khoá Context ẩn mang lượt chạy tay sang tiến trình nền. */
    public const string CONTEXT_KEY = 'vani.operation_run';

    public static function logPath(OperationTask $task): string
    {
        return storage_path("logs/operations/{$task->key}.log");
    }

    public function start(OperationTask $task, ?int $staffId): void
    {
        $log = self::logPath($task);
        File::ensureDirectoryExists(dirname($log));
        $context = Context::scope(
            fn (): string => (string) json_encode(Context::dehydrate()),
            hidden: [self::CONTEXT_KEY => ['task' => $task->key, 'staff' => $staffId, 'output' => $log]],
        );

        Process::path(base_path())
            ->env(['__LARAVEL_CONTEXT' => $context])
            ->forever()
            ->run(Artisan::formatCommandString($task->manualCommand).' > '.ProcessUtils::escapeArgument($log).' 2>&1 &');
    }
}
