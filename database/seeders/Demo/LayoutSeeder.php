<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Database\Seeder;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use RuntimeException;

/**
 * Bố cục bán lẻ trên cửa hàng đã có dữ liệu demo, không phải dựng lại từ đầu: bổ sung nội dung mẫu còn thiếu của plugin (lookbook,
 * ưu đãi đang chạy, đánh giá), thêm menu thanh phụ nếu chưa có và **thay trang chủ đang lưu** bằng bố cục demo.
 *
 *     php artisan db:seed --class="Database\Seeders\Demo\LayoutSeeder"
 */
final class LayoutSeeder extends Seeder
{
    public function run(CurrentContext $context): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('LayoutSeeder không chạy ở production.');
        }
        $config = ['queue.default' => config('queue.default'), 'mail.default' => config('mail.default')];
        config(['queue.default' => 'sync', 'mail.default' => 'array']);
        try {
            $context->runAs(ContextScope::system('demo layout seeder'), function (): void {
                if (DemoCatalog::productIds() === []) {
                    $this->command?->warn('Chưa có sản phẩm demo: chạy php artisan db:seed --class=DemoSeeder trước.');

                    return;
                }
                $this->call([ContentSeeder::class, HomeBlocksSeeder::class]);
                $this->call(MenuSeeder::class, false, ['missingOnly' => true]);
            });
        } finally {
            config($config);
        }
    }
}
