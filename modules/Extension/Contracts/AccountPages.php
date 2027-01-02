<?php

declare(strict_types=1);

namespace Modules\Extension\Contracts;

/**
 * Service contract: trang tài khoản khách do plugin thêm (menu "Tài khoản" của storefront) — C1.
 */
interface AccountPages
{
    public function add(string $plugin, string $key, string $label, string $route, int $order = 500): void;

    /**
     * Mục của plugin đang bật, theo `order` rồi nhãn. `key` = `<plugin>:<page>`; `label` là khoá dịch như plugin khai báo;
     * `url` theo ngôn ngữ của request, cùng đường dẫn ở Blade và storefront ngoài. `plugin`, `page`, `order` từ 0.5.163 (G3: `GET /store` → `account_pages`).
     *
     * @return list<array{key: string, plugin: string, page: string, label: string, order: int, url: string}>
     */
    public function active(): array;
}
