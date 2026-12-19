<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** `php artisan db:seed` / `migrate:fresh --seed`: dựng cửa hàng demo. Production không có dữ liệu mẫu nào. */
final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->isProduction()) {
            $this->call(DemoSeeder::class);
        }
    }
}
