<?php

declare(strict_types=1);

namespace Modules\Storefront\Contracts;

use Modules\Shared\Contracts\PluginApi;

/**
 * Interface tuỳ chọn của {@see StorefrontBlock} (0.5.184): khối tự kiểm tra và chuẩn hoá cấu hình ngoài luật của `fields()`
 * — vd. giới hạn số chữ hiển thị của nội dung định dạng, chuyển định dạng lưu cũ. Core gọi khi lưu (sau khi validate theo
 * `fields()`, trước khi làm sạch từng trường) và khi nạp cấu hình đã lưu vào trình biên tập.
 */
#[PluginApi(PluginApi::EXPERIMENTAL)]
interface StorefrontBlockConfig
{
    /**
     * Lỗi theo khoá trường của khối (vd. `['body' => 'Nội dung quá dài']`); rỗng = hợp lệ.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, string>
     */
    public function validateConfig(array $config): array;

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function normalizeConfig(array $config): array;
}
