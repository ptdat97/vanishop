<?php

use Modules\Catalog\Testing\VariantUsageContract;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Testing\DemoContentContract;
use Modules\Extension\Testing\FakeDemoStore;
use Modules\Inventory\Testing\StockPageLinkContract;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Plugin\Warehouse\Database\WarehouseDemoContent;
use Plugin\Warehouse\Infrastructure\LocationsLink;
use Plugin\Warehouse\Infrastructure\TransferredVariants;
use Plugin\Warehouse\WarehouseServiceProvider;

require_once __DIR__.'/../../../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Củng cố kiến trúc K3 (P4, R26): implementation tham chiếu của plugin chạy bộ contract test của Core.
*/

beforeEach(function () {
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        app(PluginManager::class)->install(WarehouseServiceProvider::ID);
        app(PluginManager::class)->enable(WarehouseServiceProvider::ID);
    });
    app()->register(WarehouseServiceProvider::class);
});

StockPageLinkContract::define('vani.warehouse locations', fn () => app(LocationsLink::class));
VariantUsageContract::define('vani.warehouse transferred', fn () => app(TransferredVariants::class), function (): array {
    ['s' => $s, 'm' => $m] = C::store();

    return [$s->id, $m->id];
});

DemoContentContract::define('vani.warehouse', fn () => app(WarehouseDemoContent::class), function (): FakeDemoStore {
    ['s' => $s] = C::store();
    I::location(['code' => 'CH-DEMO', 'type' => 'store', 'ships_online_orders' => false]);

    return new FakeDemoStore(products: ['VS-A02' => $s->product_id]);
});
