<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Persistence\Models\Media;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Contracts\Settings;
use Modules\Storefront\Application\Theme\Themes;
use Modules\Storefront\Application\Theme\ThemeSettings;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

beforeEach(function () {
    C::store();
    $this->url = '/admin/storefront/theme-settings';
    $this->settings = fn (array $overrides = []): array => array_replace_recursive([
        'footer' => [
            'contact_phone' => '0912 345 678', 'contact_email' => 'cskh@shop.test', 'contact_address' => ['vi' => '12 Lê Lợi, Quận 1', 'en' => '12 Le Loi, District 1'],
            'facebook_url' => 'https://facebook.com/shop', 'payment_methods' => "COD\nChuyển khoản", 'copyright' => ['vi' => '© Cửa hàng Lan', 'en' => '© Lan Store'],
        ],
    ], $overrides);
});

it('Admin: form sinh từ schema của theme; lưu được, sai định dạng thì báo lỗi theo trường và ngôn ngữ', function () {
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'storefront.manage'])->create(), 'staff');

    $this->get($this->url)->assertOk()->assertInertia(fn (Assert $page) => $page->component('Storefront::Design/ThemeSettings')
        ->where('sections.0.code', 'footer')
        ->where('sections.0.fields', fn (mixed $fields) => collect($fields)->firstWhere('key', 'facebook_url')['format'] === 'url'
            && collect($fields)->firstWhere('key', 'copyright')['translatable'] === true));

    $this->put($this->url, ['settings' => ($this->settings)(['footer' => ['facebook_url' => 'javascript:alert(1)', 'contact_email' => 'khong-phai-email', 'copyright' => ['en' => str_repeat('x', 201)]]])])
        ->assertSessionHasErrors(['settings.footer.facebook_url', 'settings.footer.contact_email', 'settings.footer.copyright.en']);

    $this->put($this->url, ['settings' => [...($this->settings)(), 'la' => ['x' => 'y']]])->assertSessionHasNoErrors();
    expect(app(ThemeSettings::class)->stored()['footer'])->toMatchArray(['copyright' => ['vi' => '© Cửa hàng Lan', 'en' => '© Lan Store']])
        ->and(app(ThemeSettings::class)->stored())->not->toHaveKey('la');
});

it('cần quyền storefront.manage', function () {
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access'])->create(), 'staff');

    $this->get($this->url)->assertForbidden();
    $this->put($this->url, ['settings' => ($this->settings)()])->assertForbidden();
});

it('storefront: liên hệ, mạng xã hội, thanh toán, bản quyền theo ngôn ngữ trang; trống thì rơi về bản mặc định', function () {
    T::seed(fn () => app(ThemeSettings::class)->save(($this->settings)(['footer' => ['contact_address' => ['en' => '']]])));

    $this->get('/')->assertOk()
        ->assertSee('href="tel:0912345678"', false)->assertSee('12 Lê Lợi, Quận 1')
        ->assertSee('href="https://facebook.com/shop"', false)->assertSee('Chuyển khoản')->assertSee('© Cửa hàng Lan');

    // Bản en: bản quyền có bản dịch; địa chỉ để trống → dùng bản vi.
    $this->get('/en')->assertOk()->assertSee('© Lan Store')->assertSee('12 Lê Lợi, Quận 1');
});

it('storefront: thông tin chủ quản ở chân trang; trụ sở lấy địa chỉ liên hệ khi để trống và không in hai lần; hộ kinh doanh chỉ có mã số thuế', function () {
    $save = fn (array $footer) => T::seed(fn () => app(ThemeSettings::class)->save(($this->settings)(['footer' => $footer])));

    $save(['company_name' => ['vi' => 'Công ty TNHH Lan'], 'legal_representative' => 'Trần Thị Lan', 'registration_number' => '0312345678', 'registration_date' => '2025-03-09', 'registration_place' => ['vi' => 'Sở Tài chính Hà Nội'], 'moit_url' => 'https://online.gov.vn/abc']);
    $html = $this->get('/')->assertOk()
        ->assertSeeInOrder(['data-vani-footer-legal', 'Công ty TNHH Lan', 'Địa chỉ trụ sở chính: 12 Lê Lợi, Quận 1', 'Giấy chứng nhận đăng ký doanh nghiệp số 0312345678, cấp ngày 09/03/2025, nơi cấp Sở Tài chính Hà Nội', 'Trần Thị Lan', 'href="https://online.gov.vn/abc"', 'Đã thông báo Bộ Công Thương'], false)
        ->getContent();
    expect(substr_count($html, '12 Lê Lợi, Quận 1'))->toBe(1);

    $save(['company_name' => ['vi' => 'Hộ kinh doanh Lan'], 'company_address' => ['vi' => '5 Hàng Bài'], 'registration_number' => '8012345678']);
    $this->get('/')->assertOk()->assertSee('12 Lê Lợi, Quận 1')->assertSee('Địa chỉ trụ sở chính: 5 Hàng Bài')->assertSee('Mã số thuế: 8012345678')
        ->assertDontSee('Giấy chứng nhận')->assertDontSee('Bộ Công Thương');
});

it('biểu tượng xác nhận của Bộ Công Thương: ảnh chọn từ Thư viện ảnh, chỉ hiện khi có link; API trả URL; ảnh đang dùng không xoá được', function () {
    $media = T::seed(fn () => Media::query()->create(['disk' => 'public', 'path' => 'media/bct.png', 'folder' => '', 'original_name' => 'bct.png', 'mime_type' => 'image/png', 'size_bytes' => 1, 'width' => 300, 'height' => 114, 'checksum' => hash('sha256', 'bct')]));
    $save = fn (array $footer) => T::seed(fn () => app(ThemeSettings::class)->save(($this->settings)(['footer' => ['company_name' => ['vi' => 'Công ty TNHH Lan'], ...$footer]])));

    $save(['moit_badge' => $media->id]);
    $this->get('/')->assertOk()->assertSee('data-vani-footer-legal', false)->assertDontSee('data-vani-moit-badge', false);

    $save(['moit_badge' => $media->id, 'moit_url' => 'https://online.gov.vn/abc']);
    $url = app(ThemeSettings::class)->values('vi')['footer']['moit_badge'];
    expect($url)->toBeString()->toContain('/cache/media/');
    $this->get('/')->assertSeeInOrder(['href="https://online.gov.vn/abc"', 'data-vani-moit-badge', 'src="'.e($url).'"', 'alt="Đã thông báo Bộ Công Thương"'], false);
    $this->getJson('/api/storefront/v1/store')->assertJsonPath('data.theme.settings.footer.moit_badge', $url);
    $used = fn (): bool => DB::table('mediables')->where('media_id', $media->id)->where('mediable_type', ThemeSettings::MEDIA_OWNER)->exists();
    expect($used())->toBeTrue();

    $save(['moit_url' => 'https://online.gov.vn/abc']);
    expect($used())->toBeFalse();
    $this->get('/')->assertDontSee('data-vani-moit-badge', false)->assertSee('Đã thông báo Bộ Công Thương');
});

it('chưa cấu hình: bản quyền mặc định; theme không còn thanh thông báo riêng (thanh thông báo do plugin vani.store-contents)', function () {
    $this->get('/')->assertOk()->assertDontSee('data-vani-announcement', false)->assertDontSee('data-vani-footer-legal', false)->assertSee('© '.date('Y').' '.config('app.name'));
});

describe('theme con', function () {
    beforeEach(function () {
        $this->themes = storage_path('framework/testing/themes-'.uniqid());
        File::ensureDirectoryExists($this->themes.'/shop');
        File::ensureDirectoryExists($this->themes.'/own');
        File::link(base_path('custom/theme/vani-base'), $this->themes.'/vani-base');
        File::put($this->themes.'/shop/theme.json', json_encode(['label' => 'Shop', 'parent' => 'vani-base']));
        File::put($this->themes.'/own/theme.json', json_encode(['label' => 'Own', 'parent' => 'vani-base', 'settings' => ['footer' => ['label' => 'Chân trang', 'fields' => [
            ['key' => 'hotline', 'label' => 'Hotline', 'type' => 'string'],
            ['key' => 'Sai Khoa', 'label' => 'Khoá sai'],
            ['key' => 'loai_la', 'label' => 'Kiểu lạ', 'type' => 'image'],
        ]]]]));
        config(['vanishop.storefront.themes_path' => $this->themes]);
        app()->forgetInstance(Themes::class);
    });

    afterEach(fn () => File::deleteDirectory($this->themes));

    it('không khai báo thì dùng schema và giá trị của theme cha; tự khai báo thì thay hẳn, trường sai bị bỏ', function () {
        T::seed(fn () => app(ThemeSettings::class)->save(($this->settings)()));

        T::seed(fn () => app(Settings::class)->set('core', 'theme', 'shop'));
        expect(app(ThemeSettings::class)->values('vi')['footer']['copyright'])->toBe('© Cửa hàng Lan');

        T::seed(fn () => app(Settings::class)->set('core', 'theme', 'own'));
        expect(array_keys(app(ThemeSettings::class)->sections()))->toBe(['footer'])
            ->and(array_map(fn (mixed $field) => $field->key, app(ThemeSettings::class)->sections()['footer']->fields))->toBe(['hotline'])
            ->and(app(ThemeSettings::class)->values('vi'))->toBe(['footer' => ['hotline' => null]]);
    });
});
