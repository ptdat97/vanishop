<?php

declare(strict_types=1);

namespace Modules\Extension\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Modules\Extension\Application\Storefront\StorefrontApiDocument;

final class ApiSpecCommand extends Command
{
    protected $signature = 'vani:api:spec {file : File ghi ra, đường dẫn từ gốc dự án} {--check : Chỉ so với file hiện có, không ghi}';

    protected $description = 'Ghép OpenAPI của Core và mọi plugin trong mã nguồn thành một tài liệu Storefront API (ADR-065)';

    public function handle(): int
    {
        $directories = array_merge([], ...array_map(
            fn (string $root): array => array_map(dirname(...), File::glob("{$root}/*/vanishop.json")),
            array_values((array) config('vanishop.plugins.paths')),
        ));
        $json = StorefrontApiDocument::json(base_path(), $directories);
        $name = (string) $this->argument('file');
        $file = str_starts_with($name, '/') ? $name : base_path($name);

        if ($this->option('check')) {
            if (! is_file($file) || File::get($file) !== $json) {
                $this->error("{$name} không khớp mã nguồn. Chạy `php artisan vani:api:spec {$name}` rồi commit.");

                return self::FAILURE;
            }
            $this->info("{$name} khớp mã nguồn.");

            return self::SUCCESS;
        }

        File::ensureDirectoryExists(dirname($file));
        File::put($file, $json);
        $this->info("Đã ghi {$name}.");

        return self::SUCCESS;
    }
}
