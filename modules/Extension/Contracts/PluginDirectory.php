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
     * Tính năng đang bật trên storefront (plugin có Storefront API, trang, slot `vani.storefront.*`, StorefrontEnricher) và cài
     * đặt công khai của nó (`storefrontSettings()`; không gồm `secret`/`media`), theo tên tính năng (ADR-065).
     *
     * @return array<string, array<string, mixed>> tên tính năng → khoá → giá trị hiện hành
     */
    public function storefrontFeatures(): array;

    /** Tên tính năng của plugin trên Storefront API (manifest `storefront.feature`); chưa khai thì là id plugin. */
    public function featureOf(string $pluginId): string;

    /** Id plugin đang bật cung cấp tính năng; tên lạ trả nguyên. */
    public function pluginOf(string $feature): string;

    /**
     * Dữ liệu lưu theo id plugin → theo tên tính năng, để trả cho client (ADR-065).
     *
     * @param  array<string, mixed>  $byPlugin
     * @return array<string, mixed>
     */
    public function byFeature(array $byPlugin): array;

    /**
     * Chiều ngược của `byFeature()`: dữ liệu client gửi theo tên tính năng → theo id plugin.
     *
     * @template T
     *
     * @param  array<string, T>  $byFeature
     * @return array<string, T>
     */
    public function byPlugin(array $byFeature): array;

    /**
     * Tài nguyên Storefront API (đoạn đầu đường dẫn) hiện dữ liệu của plugin; null = không biết, phải coi là mọi tài nguyên.
     *
     * @return list<string>|null
     */
    public function storefrontResources(string $pluginId): ?array;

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
