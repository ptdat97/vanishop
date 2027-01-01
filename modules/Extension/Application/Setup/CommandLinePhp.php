<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Setup;

use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * PHP dòng lệnh chạy cron trên hosting thường khác PHP của web: phiên bản, extension và hàm bị chặn riêng. Trang `/install`
 * hỏi thẳng nó để người cài biết trước, thay vì cron chết mà không ai thấy.
 */
final class CommandLinePhp
{
    private const string PROBE = 'echo json_encode(["version" => PHP_VERSION, "extensions" => get_loaded_extensions(), "processes" => function_exists("proc_open")]);';

    /** @return string|null điều cần sửa; null = đạt */
    public function problem(string $php): ?string
    {
        if (! function_exists('proc_open')) {
            return __('extension::install.no_processes');
        }
        try {
            $result = Process::timeout(10)->run([$php, '-r', self::PROBE]);
            $answer = $result->successful() ? json_decode($result->output(), true) : null;
        } catch (Throwable) {
            $answer = null;
        }
        if (! is_array($answer) || ! is_string($answer['version'] ?? null)) {
            return __('extension::install.cli_unknown', ['php' => $php]);
        }
        $required = PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;
        if (! str_starts_with($answer['version'], $required.'.')) {
            return __('extension::install.cli_version', ['php' => $php, 'version' => $answer['version'], 'required' => $required]);
        }
        $missing = array_udiff(Installer::EXTENSIONS, (array) ($answer['extensions'] ?? []), strcasecmp(...));
        if ($missing !== []) {
            return __('extension::install.cli_extensions', ['php' => $php, 'list' => implode(', ', $missing)]);
        }

        return ($answer['processes'] ?? false) === true ? null : __('extension::install.cli_no_processes');
    }
}
