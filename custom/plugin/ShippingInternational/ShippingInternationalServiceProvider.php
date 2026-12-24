<?php

declare(strict_types=1);

namespace Plugin\ShippingInternational;

use Modules\Checkout\Contracts\ShippingRateProvider;
use Modules\Extension\PluginServiceProvider;
use Modules\Identity\Contracts\PermissionRegistry;
use Plugin\ShippingInternational\Infrastructure\InternationalShipping;

/**
 * Phí giao ra nước ngoài theo nước và khối lượng (ADR-061 đợt 4).
 */
final class ShippingInternationalServiceProvider extends PluginServiceProvider
{
    public const string ID = 'vani.shipping-international';

    protected function pluginId(): string
    {
        return self::ID;
    }

    public function boot(): void
    {
        $this->translations($this->pluginPath('Resources/lang'), 'vani-shipping-international');
        $this->permissions(['shipping_international.view' => 'vani-shipping-international::texts.permission_view'], [PermissionRegistry::PRESET_ORDER_OPS]);
        // Sửa phí ảnh hưởng tiền khách trả: không gán sẵn cho vai trò mẫu nào.
        $this->permissions(['shipping_international.manage' => 'vani-shipping-international::texts.permission_manage']);
        $this->contribute(ShippingRateProvider::TAG, InternationalShipping::class);

        $this->adminMenu('shipping-international', 'vani-shipping-international::texts.menu', 'admin.plugins.vani-shipping-international.index', 'shipping_international.view', 65, group: 'sales');
        $this->adminRoutes($this->pluginPath('Http/routes/admin.php'));
        $this->adminPages('ShippingInternational', $this->pluginPath('Resources/js/Pages'));
    }
}
