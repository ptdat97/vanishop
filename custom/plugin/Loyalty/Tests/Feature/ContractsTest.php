<?php

use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Storefront\Testing\StorefrontEnricherContract;
use Plugin\Loyalty\Infrastructure\LoyaltyProductEnricher;
use Plugin\Loyalty\LoyaltyServiceProvider;

/*
| Implementation contract Core của plugin chạy bộ contract test của Core (R26).
*/

beforeEach(function () {
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        app(PluginManager::class)->install(LoyaltyServiceProvider::ID);
        app(PluginManager::class)->enable(LoyaltyServiceProvider::ID);
    });
    app()->register(LoyaltyServiceProvider::class);
});

StorefrontEnricherContract::define('vani.loyalty product', fn () => app(LoyaltyProductEnricher::class), items: fn (): array => [
    ['id' => 1, 'price' => ['min' => ['amount' => 250_000]]],
    ['id' => 2, 'price' => null],
]);
