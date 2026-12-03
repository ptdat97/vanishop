<?php

declare(strict_types=1);

namespace Modules\Shared\Support;

use Illuminate\Support\Str;

/**
 * File PHP ghi lại lúc chạy (cache plugin, route cache) phải được PHP-FPM đọc lại dù opcache bật `validate_timestamps=0`.
 *
 * Ghi trong PHP-FPM (Admin) thì `opcache_invalidate` có hiệu lực ngay cho mọi worker của pool. Ghi từ CLI (`vani:plugin:*`,
 * `route:cache`, `vani:admin-path`) thì không: opcache của CLI là bộ nhớ riêng. Vì vậy mỗi lần ghi còn để lại một dấu
 * (`opcache-stamp.json`: mã lần ghi + các file đã đổi) và một file thăm dò mang mã đó. Đầu mỗi request web, PHP-FPM đọc dấu
 * bằng `file_get_contents` (không qua opcache); file thăm dò chưa có trong opcache của pool → loại các file đã đổi khỏi
 * opcache rồi nạp file thăm dò, các request sau chỉ còn một lần đọc file nhỏ và một lần tra opcache. Mỗi máy/pool tự
 * nhận dấu theo opcache của mình, không cần cache dùng chung.
 */
final class CompiledPhpFiles
{
    private const string STAMP = 'opcache-stamp.json';

    private const string PROBE_PREFIX = 'opcache-probe-';

    /**
     * Gọi sau khi ghi lại file PHP mà request web sẽ `require`.
     */
    public static function changed(string ...$paths): void
    {
        foreach ($paths as $path) {
            self::invalidate($path);
        }

        $directory = self::directory();
        if (! is_dir($directory) && ! @mkdir($directory, 0755, true) && ! is_dir($directory)) {
            return;
        }

        $previous = self::stamp($directory);
        $id = strtolower((string) Str::ulid());
        $probe = self::probePath($directory, $id);
        self::writeAtomically($probe, '<?php return true;'.PHP_EOL);
        self::writeAtomically($directory.'/'.self::STAMP, (string) json_encode([
            'id' => $id,
            'paths' => array_values(array_unique([...($previous['paths'] ?? []), ...$paths])),
        ], JSON_UNESCAPED_SLASHES));

        foreach (glob($directory.'/'.self::PROBE_PREFIX.'*.php') ?: [] as $old) {
            if ($old !== $probe) {
                @unlink($old);
            }
        }
    }

    /**
     * Đầu mỗi request web: nhận các file do tiến trình khác (CLI) ghi lại từ lần trước.
     */
    public static function refresh(): void
    {
        if (PHP_SAPI === 'cli' || ! function_exists('opcache_is_script_cached') || ! filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOL)) {
            return;
        }

        $directory = self::directory();
        $stamp = self::stamp($directory);
        if ($stamp === null) {
            return;
        }

        $probe = self::probePath($directory, $stamp['id']);
        if (opcache_is_script_cached($probe)) {
            return;
        }

        foreach ($stamp['paths'] as $path) {
            self::invalidate($path);
        }
        if (is_file($probe)) {
            @opcache_compile_file($probe);
        }
    }

    private static function invalidate(string $path): void
    {
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($path, true);
        }
    }

    /**
     * @return array{id: string, paths: list<string>}|null
     */
    private static function stamp(string $directory): ?array
    {
        $raw = @file_get_contents($directory.'/'.self::STAMP);
        $stamp = $raw === false ? null : json_decode($raw, true);
        if (! is_array($stamp) || ! is_string($stamp['id'] ?? null) || preg_match('/^[0-9a-z]{26}$/', $stamp['id']) !== 1 || ! is_array($stamp['paths'] ?? null)) {
            return null;
        }

        return ['id' => $stamp['id'], 'paths' => array_values(array_filter($stamp['paths'], 'is_string'))];
    }

    private static function probePath(string $directory, string $id): string
    {
        return $directory.'/'.self::PROBE_PREFIX.$id.'.php';
    }

    private static function directory(): string
    {
        return rtrim((string) config('vanishop.opcache_stamp_path', app()->bootstrapPath('cache')), '/');
    }

    private static function writeAtomically(string $path, string $content): void
    {
        $temporary = $path.'.'.bin2hex(random_bytes(4)).'.tmp';
        if (@file_put_contents($temporary, $content) !== false) {
            @rename($temporary, $path);
        }
    }
}
