<?php

declare(strict_types=1);

namespace Modules\Extension\Contracts;

use Modules\Shared\Contracts\PluginApi;

/**
 * Extension point (tag `vani.demo.content`): dữ liệu demo của plugin, `DemoSeeder` gọi hai lượt: sau khi có catalog
 * (chưa có khách, đơn) và sau khi có khách, đơn, kho — thiếu dữ liệu ở lượt đầu thì bỏ qua, lượt sau làm tiếp. Plugin chỉ đăng ký khi chạy console ngoài production
 * (`runningInConsole() && ! isProduction()`). `seed()` chạy lại được: chỉ thêm phần còn thiếu, không ghi đè nội dung
 * cửa hàng đã tự sửa. Core không có dữ liệu demo nên không tự gọi tag này.
 */
#[PluginApi]
interface DemoContent
{
    public const string TAG = 'vani.demo.content';

    public function seed(DemoStore $store): void;

    /**
     * Liên kết để seed menu và chân trang gắn vào, theo khoá quy ước: `news`, `lookbook`, `about`, `returns`,
     * `size_guide`, `privacy`, `terms`, `payment`, `shipping`, `complaints`.
     *
     * @return array<string, array{type: string, value: string}>
     */
    public function links(): array;

    /**
     * Khối trang chủ demo, chỉ dùng loại khối plugin tự đăng ký (`StorefrontBlock`). `position` xếp chung với khối của các
     * plugin khác (tăng dần; quy ước: 10 banner đầu trang, 20 cam kết, 30 hàng mới về, 40–60 lưới, tab, bán chạy, 70+
     * nội dung). Seed trang chủ dựng lại toàn bộ bố cục từ các khối này.
     *
     * @return list<array{type: string, config: array<string, mixed>, position: int}>
     */
    public function homeBlocks(DemoStore $store): array;
}
