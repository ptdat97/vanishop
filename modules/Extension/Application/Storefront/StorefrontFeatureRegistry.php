<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Storefront;

/**
 * Plugin có mặt trên storefront (G19, 0.5.156): đã đăng ký Storefront API, trang storefront, slot `vani.storefront.*`
 * StorefrontEnricher hoặc StorefrontDisplay, kèm khoá cài đặt mà plugin cho công khai (`storefrontSettings()`). Storefront ngoài (headless)
 * đọc qua `GET /store` → `features` để biết tính năng nào đang bật — Blade biết nhờ slot rỗng khi plugin tắt.
 */
final class StorefrontFeatureRegistry
{
    /** Tag của `StorefrontEnricher`, `StorefrontDisplay` (Modules\Storefront\Contracts; Extension không phụ thuộc Storefront). */
    public const array DATA_TAGS = ['vani.storefront.enrichers', 'vani.storefront.display'];

    public const string SLOT_PREFIX = 'vani.storefront.';

    /** @var array<string, list<string>> plugin id → khoá cài đặt công khai */
    private array $plugins = [];

    public function mark(string $pluginId): void
    {
        $this->plugins[$pluginId] ??= [];
    }

    /**
     * @param  list<string>  $keys
     */
    public function publish(string $pluginId, array $keys): void
    {
        $this->plugins[$pluginId] = array_values(array_unique([...($this->plugins[$pluginId] ?? []), ...$keys]));
    }

    /**
     * @return array<string, list<string>>
     */
    public function all(): array
    {
        return $this->plugins;
    }
}
