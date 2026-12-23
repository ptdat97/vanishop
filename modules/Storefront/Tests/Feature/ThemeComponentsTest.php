<?php

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Shared\Contracts\Settings;
use Modules\Storefront\Application\Theme\Themes;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

beforeEach(fn () => C::store());

it('<x-theme::button> lấy component của theme đang dùng', function () {
    $this->get('/tra-cuu-don')->assertOk()
        ->assertSee('<button type="submit" class="vani-button self-end">', false);
});

it('<x-theme::button> chọn kích thước và chiều rộng độc lập, block ưu tiên toàn hàng', function () {
    view()->replaceNamespace('theme', [base_path('custom/theme/vani-base/views')]);

    $buttons = Blade::render(<<<'BLADE'
        <x-theme::button variant="outline" size="xs" width="wide" data-copy>Sao chép</x-theme::button>
        <x-theme::button variant="primary" size="xl" width="responsive" href="/thanh-toan">Đặt hàng</x-theme::button>
        <x-theme::button size="lg" width="wide" block disabled>Tạm khoá</x-theme::button>
        <x-theme::button size="sm" width="full" type="submit">Lưu</x-theme::button>
        BLADE);

    expect($buttons)
        ->toContain('<button type="button" class="vani-button-outline vani-button-xs vani-button-wide" data-copy="data-copy">')
        ->toContain('<a href="/thanh-toan" class="vani-button-primary vani-button-xl w-full md:w-auto">')
        ->toContain('<button type="button" class="vani-button vani-button-lg w-full" disabled="disabled">')
        ->toContain('<button type="submit" class="vani-button vani-button-sm w-full">');
});

it('<x-theme::field>: nhãn, gợi ý, lỗi theo khoá; ô bên trong tự gắn aria-invalid và aria-describedby', function () {
    view()->replaceNamespace('theme', [base_path('custom/theme/vani-base/views')]);
    view()->share('errors', (new ViewErrorBag)->put('default', new MessageBag([
        'shipping_address.province_code' => ['Chọn tỉnh.'],
        'photos.0' => ['Ảnh quá lớn.'],
    ])));

    $field = Blade::render(<<<'BLADE'
        <x-theme::field for="province_code" error="shipping_address.province_code" label="Tỉnh" hint="Theo địa chỉ mới" variant="checkout">
            <x-theme::select id="province_code" name="shipping_address[province_code]"><option value="">—</option></x-theme::select>
        </x-theme::field>
        BLADE);
    expect($field)
        ->toContain('<label for="province_code" class="vani-field-label-checkout">Tỉnh</label>')
        ->toContain('aria-invalid="true" aria-describedby="province_code-hint province_code-error"')
        ->toContain('class="vani-select vani-checkout-input mt-2"')
        ->toContain('<p class="vani-field-hint" id="province_code-hint">Theo địa chỉ mới</p>')
        ->toContain('<p class="vani-field-error" role="alert" id="province_code-error">Chọn tỉnh.</p>');

    $valid = Blade::render('<x-theme::field for="email" label="Email"><x-theme::input id="email" name="email" type="email" /></x-theme::field>');
    expect($valid)->toContain('<input type="email" class="vani-input mt-1" id="email" name="email">')
        ->not->toContain('aria-invalid')->not->toContain('role="alert"');

    expect(Blade::render('<x-theme::field for="photos" label="Ảnh" :error="[\'photos\', \'photos.*\']"><input id="photos" type="file"></x-theme::field>'))
        ->toContain('<p class="vani-field-error" role="alert" id="photos-error">Ảnh quá lớn.</p>');
});

it('<x-theme::alert>: màu theo loại, role mặc định theo loại, truyền role thì giữ', function () {
    view()->replaceNamespace('theme', [base_path('custom/theme/vani-base/views')]);

    expect(trim(Blade::render('<x-theme::alert type="error">Lỗi</x-theme::alert>')))->toBe('<div class="vani-alert vani-alert-error" role="alert">Lỗi</div>')
        ->and(trim(Blade::render('<x-theme::alert type="warning" as="section" role="alert" data-x>Chú ý</x-theme::alert>')))->toBe('<section class="vani-alert vani-alert-warning" role="alert" data-x="data-x">Chú ý</section>')
        ->and(trim(Blade::render('<x-theme::alert type="lạ">Tin</x-theme::alert>')))->toBe('<div class="vani-alert vani-alert-info">Tin</div>');
});

it('trang lỗi dựng bằng <x-theme::error-state>: mã, biểu tượng, nút chính và phụ', function () {
    $this->get('/khong-co-trang-nay-'.uniqid())->assertNotFound()
        ->assertSee('[&>svg]:size-16', false)
        ->assertSeeInOrder(['404', 'vani-button-primary', 'vani-button-secondary'], false);
});

it('lỗi 500: trang tĩnh có lối thử lại và mã lỗi, không phụ thuộc theme, không lộ chi tiết lỗi (app có thể lỗi lúc boot, vd. Redis chết)', function () {
    config(['app.debug' => false]);
    Route::get('/_test-loi-500', fn () => throw new RuntimeException('hỏng'));

    $response = $this->get('/_test-loi-500')->assertStatus(500);
    $response->assertSee('Cửa hàng đang gặp trục trặc')
        ->assertSee($response->headers->get('X-Correlation-Id'))
        ->assertSee('href="'.url('/_test-loi-500').'"', false)
        ->assertDontSee('hỏng')
        ->assertDontSee('vani-', false);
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
