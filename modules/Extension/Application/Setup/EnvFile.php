<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Setup;

use Dotenv\Dotenv;
use Illuminate\Support\Facades\File;

/** Đọc và ghi file `.env` cho trình cài đặt (trình duyệt và `vani:setup`): giữ nguyên chú thích, thứ tự dòng và các biến không đổi. */
final class EnvFile
{
    public function __construct(private readonly string $path, private readonly string $template) {}

    public function exists(): bool
    {
        return is_file($this->path);
    }

    /** @return array<string, string> */
    public function values(): array
    {
        return array_map(strval(...), Dotenv::parse($this->contents()));
    }

    /**
     * Danh sách plugin khuyên dùng khi cửa hàng có `custom/plugin`: dòng `# VANI_INSTALL_PLUGINS=` trong `.env.example`.
     *
     * @return list<string>
     */
    public function recommendedPlugins(): array
    {
        preg_match('/^#\s*VANI_INSTALL_PLUGINS=(\S+)$/m', File::get($this->template), $match);

        return array_values(array_filter(explode(',', $match[1] ?? '')));
    }

    /** @param  array<string, string>  $values */
    public function write(array $values): void
    {
        $contents = $this->contents();
        foreach ($values as $key => $value) {
            $line = $key.'='.self::quote($value);
            $pattern = '/^'.preg_quote($key, '/').'=.*$/m';
            $contents = preg_match($pattern, $contents) === 1
                ? (string) preg_replace_callback($pattern, fn (): string => $line, $contents)
                : rtrim($contents)."\n{$line}\n";
        }
        // Ghi thẳng, không đổi tên file tạm: `.env` của release là symlink tới shared/.env (production §3).
        $isNew = ! $this->exists();
        if (@file_put_contents($this->path, $contents, LOCK_EX) === false) {
            throw new SetupProblem(__('extension::install.env_not_writable', ['path' => $this->path]));
        }
        if ($isNew) {
            @chmod($this->path, 0640);
        }
    }

    private function contents(): string
    {
        return $this->exists() && trim(File::get($this->path)) !== '' ? File::get($this->path) : File::get($this->template);
    }

    private static function quote(string $value): string
    {
        return preg_match('#^[A-Za-z0-9_./:@,+=*-]*$#', $value) === 1 ? $value : '"'.addcslashes($value, '\\"$').'"';
    }
}
