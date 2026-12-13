<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Database\Seeder;
use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Contracts\PluginDirectory;

/**
 * Dữ liệu demo của plugin đang bật: mỗi plugin tự khai báo qua tag `vani.demo.content` (`DemoContent`, file
 * `custom/plugin/<Tên>/Database/<Tên>DemoContent.php`) — trang, tin tức, banner, lookbook, bảng size, combo, chiến dịch
 * giá, mã giảm giá… Seeder này không biết plugin nào; chạy sau dữ liệu Core (sản phẩm, khách, nhóm khách).
 */
final class ContentSeeder extends Seeder
{
    public function run(Extensions $extensions, SeededDemoStore $store): void
    {
        foreach ($extensions->tagged(DemoContent::TAG) as $content) {
            if ($content instanceof DemoContent) {
                $content->seed($store);
            }
        }
    }

    public static function enabled(string $pluginId): bool
    {
        return app(PluginDirectory::class)->find($pluginId)?->enabled === true;
    }
}
