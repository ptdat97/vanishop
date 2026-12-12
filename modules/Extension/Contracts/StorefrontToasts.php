<?php

declare(strict_types=1);

namespace Modules\Extension\Contracts;

/**
 * Service contract: toast storefront do plugin khai báo (`PluginServiceProvider::storefrontToast()`). Theme in bảng toast của
 * plugin đang bật vào trang; JS của plugin chỉ phát sự kiện `vani:toast` kèm mã, không tự dựng giao diện hay chữ.
 */
interface StorefrontToasts
{
    public const array TYPES = ['success', 'error', 'warning', 'info'];

    /**
     * @param  string  $message  khoá dịch của plugin
     * @param  ?int  $duration  mili giây; null = theme tự tính theo loại và độ dài câu, 0 = chỉ đóng bằng nút
     */
    public function add(string $plugin, string $key, string $message, string $type = 'success', ?int $duration = null): void;

    /**
     * Toast của plugin đang bật: mã `<plugin>:<key>` → khai báo; `message` là khoá dịch như plugin khai báo.
     *
     * @return array<string, array{message: string, type: string, duration: ?int}>
     */
    public function active(): array;
}
