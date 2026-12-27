<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Database\Seeder;
use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\Contracts\Extensions;

/**
 * Dữ liệu demo của plugin đang bật: mỗi plugin tự khai báo qua tag `vani.demo.content` (`DemoContent`, file
 * `<thư mục plugin>/<Tên>/Database/<Tên>DemoContent.php`) — trang, tin tức, banner, lookbook, bảng size, combo, chiến dịch
 * giá, mã giảm giá… Seeder này không biết plugin nào. DemoSeeder gọi hai lượt: trước đơn (giá vốn, combo, luật) và sau khi có
 * khách, đơn; `DemoContent::seed()` chạy lại được nên lượt hai chỉ bổ sung phần còn thiếu.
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
}
