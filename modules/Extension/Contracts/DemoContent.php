<?php

declare(strict_types=1);

namespace Modules\Extension\Contracts;

use Modules\Shared\Contracts\PluginApi;

/**
 * Extension point (tag `vani.demo.content`): dữ liệu demo của plugin, chạy trong `DemoSeeder` sau khi dữ liệu demo của
 * Core (catalog, khách, đơn, kho) đã có. Plugin chỉ đăng ký khi chạy console ngoài production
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
     * `size_guide`, `privacy`.
     *
     * @return array<string, array{type: string, value: string}>
     */
    public function links(): array;
}
