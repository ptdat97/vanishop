<?php

declare(strict_types=1);

namespace Modules\Extension\Contracts;

use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Extension\Contracts\Data\PluginInfo;
use Modules\Shared\Contracts\PluginApi;

/**
 * Service contract chỉ đọc (0.3.69, ADR-037): plugin khác, theme, view hỏi thông tin plugin và URL tài nguyên tĩnh của
 * plugin (trong provider: `PluginServiceProvider::asset()`).
 */
#[PluginApi]
interface PluginDirectory
{
    /**
     * null khi không có plugin (manifest) này.
     */
    public function find(string $pluginId): ?PluginInfo;

    /**
     * URL tài nguyên tĩnh đã publish của plugin (tên file có hash, cache dài hạn); null khi plugin không khai báo
     * `assets`, file không có, hoặc chưa publish (`php artisan vani:plugin:assets`).
     *
     * @param  string  $path  đường dẫn trong thư mục `assets` của plugin, vd. `css/widget.css`
     */
    public function asset(string $pluginId, string $path): ?string;

    /**
     * Plugin đang bật có mặt trên storefront (Storefront API, trang, slot `vani.storefront.*`, StorefrontEnricher) và
     * cài đặt công khai của nó (`storefrontSettings()`; không gồm `secret`/`media`), theo id plugin (G19, 0.5.156).
     *
     * @return array<string, array<string, mixed>> plugin id → khoá → giá trị hiện hành
     */
    public function storefrontFeatures(): array;

    /**
     * Trường checkout do plugin đang bật khai báo (`PluginServiceProvider::checkoutFields()`, G25, 0.5.159). `context`
     * (0.5.203): ngữ cảnh của lần checkout — `Modules\Checkout\Contracts\Data\CheckoutFieldContext` — truyền cho trường
     * khai báo bằng closure; plugin lỗi khi tính trường thì bỏ trường của plugin đó. Plugin không còn trường nào thì không
     * có khoá.
     *
     * @return array<string, list<FieldDefinition>> plugin id → trường, theo thứ tự khai báo
     */
    public function checkoutFields(?object $context = null): array;
}
