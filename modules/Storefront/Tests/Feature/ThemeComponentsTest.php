<?php

use Illuminate\Support\Facades\File;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Storefront\Application\Theme\Themes;
use Modules\Tenancy\Contracts\Settings;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

beforeEach(fn () => C::store());

it('<x-theme::button> lấy component của theme đang dùng', function () {
    $this->get('/tra-cuu-don')->assertOk()
        ->assertSee('<button type="submit" class="vani-button self-end">', false);
});

describe('theme con', function () {
    beforeEach(function () {
        $this->themes = storage_path('framework/testing/themes-'.uniqid());
        File::ensureDirectoryExists($this->themes.'/shop/views/components');
        File::link(base_path('custom/theme/vani-base'), $this->themes.'/vani-base');
        File::put($this->themes.'/shop/theme.json', json_encode(['label' => 'Shop', 'parent' => 'vani-base']));
        File::put($this->themes.'/shop/views/components/button.blade.php', '<button data-shop-button {{ $attributes }}>{{ $slot }}</button>');
        config(['vanishop.storefront.themes_path' => $this->themes]);
        app()->forgetInstance(Themes::class);
        T::seed(fn () => app(Settings::class)->set('core', 'theme', 'shop'));
    });

    afterEach(fn () => File::deleteDirectory($this->themes));

    it('override được từng component, trang của theme cha vẫn dùng bản của theme con', function () {
        $this->get('/tra-cuu-don')->assertOk()
            ->assertSee('<button data-shop-button type="submit" class="self-end">', false)
            ->assertDontSee('vani-button self-end', false);
    });
});
