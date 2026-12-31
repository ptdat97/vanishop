<?php

declare(strict_types=1);

namespace Modules\Notification\Contracts;

/**
 * Khung HTML của email theo giao diện cửa hàng, Storefront cung cấp. Email thật được thêm khung lúc gửi; contract này để màn
 * xem trước mẫu tin dựng đúng khung đó mà không gửi.
 */
interface MailLayout
{
    /**
     * Theo ngôn ngữ đang đặt của ứng dụng.
     *
     * @param  array<string, mixed>  $itemImages  dòng danh sách trong `$text` (không có `- `) => URL ảnh món
     */
    public function html(string $subject, string $text, array $itemImages = []): string;
}
