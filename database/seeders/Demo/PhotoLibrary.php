<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use InvalidArgumentException;

/**
 * Bộ ảnh chụp sản phẩm đi kèm (`photos/`). Dữ liệu sản phẩm gọi ảnh bằng tên khung máy đã chuẩn hoá:
 * `_1773799834VNQ07102 copy_1.jpg`, `vnq07102-copy-1776485158.jpg` → `vnq07102`; ảnh tải lên nhiều lần thì lấy file lớn nhất.
 */
final class PhotoLibrary
{
    private const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    /** @var array<string, string>|null */
    private ?array $files = null;

    public function __construct(private readonly string $directory = __DIR__.'/photos') {}

    /** @return array<string, string> khung máy => đường dẫn file */
    public function all(): array
    {
        if ($this->files !== null) {
            return $this->files;
        }
        $this->files = [];
        foreach (scandir($this->directory) ?: [] as $name) {
            $path = $this->directory.DIRECTORY_SEPARATOR.$name;
            if (! is_file($path) || ! in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::EXTENSIONS, true)) {
                continue;
            }
            $key = self::normalize($name);
            if (! isset($this->files[$key]) || filesize($path) > filesize($this->files[$key])) {
                $this->files[$key] = $path;
            }
        }

        return $this->files;
    }

    public function path(string $frame): string
    {
        return $this->all()[$frame] ?? throw new InvalidArgumentException("Không thấy ảnh demo: {$frame}.");
    }

    public static function normalize(string $fileName): string
    {
        $name = ltrim(strtolower(pathinfo($fileName, PATHINFO_FILENAME)), '_');
        $name = (string) preg_replace('/^\d{9,}_?/', '', $name);      // tiền tố thời điểm tải lên
        $name = (string) preg_replace('/-\d{9,}$/', '', $name);        // hậu tố thời điểm tải lên
        $name = (string) preg_replace('/_1$/', '', $name);
        $name = (string) preg_replace('/[\s-]*copy/', '', $name);

        return (string) preg_replace('/[^a-z0-9]/', '', $name);
    }
}
