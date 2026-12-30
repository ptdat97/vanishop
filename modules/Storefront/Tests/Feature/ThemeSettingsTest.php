<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Application\Media\MediaLibrary;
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

it('lưu logo Admin, logo storefront và ảnh thay thế trong trang Đầu & chân trang', function () {
    Storage::fake('public');
    $image = T::seed(fn () => app(MediaLibrary::class)->store(UploadedFile::fake()->image('branding.png', 600, 180)));
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'storefront.manage'])->create(), 'staff');

    $this->get($this->url)->assertInertia(fn (Assert $page) => $page
        ->where('branding', ['admin_logo' => null, 'storefront_logo' => null, 'placeholder_image' => null]));

    $this->put($this->url, [
        'settings' => ($this->settings)(),
        'branding' => ['admin_logo' => $image->id, 'storefront_logo' => $image->id, 'placeholder_image' => $image->id],
    ])->assertSessionHasNoErrors();

    expect(app(Settings::class)->get('core', 'admin.logo'))->toBe($image->id)
        ->and(app(Settings::class)->get('core', 'storefront.logo'))->toBe($image->id)
        ->and(app(Settings::class)->get('core', 'storefront.placeholder_image'))->toBe($image->id);

    $this->get($this->url)->assertInertia(fn (Assert $page) => $page
        ->where('branding.admin_logo', $image->id)
        ->where('branding.storefront_logo', $image->id)
        ->where('branding.placeholder_image', $image->id));

    $this->put($this->url, [
        'settings' => ($this->settings)(),
        'branding' => ['admin_logo' => 999999, 'storefront_logo' => $image->id, 'placeholder_image' => $image->id],
    ])->assertSessionHasErrors('branding.admin_logo');
    expect(app(Settings::class)->get('core', 'admin.logo'))->toBe($image->id);
});

it('logo và ảnh thay thế đang chọn thì không xoá được khỏi Thư viện ảnh; đổi ảnh thì ảnh cũ xoá được', function (string $field) {
    Storage::fake('public');
    [$old, $new] = T::seed(fn () => array_map(
        fn (string $name) => app(MediaLibrary::class)->store(UploadedFile::fake()->image($name, 600, $name === 'cu.png' ? 180 : 200)),
        ['cu.png', 'moi.png'],
    ));
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'storefront.manage', 'media.view', 'media.manage'])->create(), 'staff');
    $choose = fn (?int $id) => $this->put($this->url, ['settings' => ($this->settings)(), 'branding' => [$field => $id]])->assertSessionHasNoErrors();
    $delete = fn (int $id) => $this->postJson('/admin/media/items/delete', ['ids' => [$id]])->assertOk();

    $choose($old->id);
    $delete($old->id)->assertJsonPath('deleted', 0)->assertJsonPath('in_use', 1);

    $choose($new->id);
    $delete($old->id)->assertJsonPath('deleted', 1);
    $delete($new->id)->assertJsonPath('in_use', 1);

    $choose(null);
    $delete($new->id)->assertJsonPath('deleted', 1);
})->with(['admin_logo', 'storefront_logo', 'placeholder_image']);

it('storefront: liên hệ, mạng xã hội, thanh toán, bản quyền theo ngôn ngữ trang; trống thì rơi về bản mặc định', function () {
    T::seed(fn () => app(ThemeSettings::class)->save(($this->settings)(['footer' => ['contact_address' => ['en' => '']]])));

    $this->get('/')->assertOk()
        ->assertSee('href="tel:0912345678"', false)->assertSee('12 Lê Lợi, Quận 1')
        ->assertSee('href="https://facebook.com/shop"', false)->assertSee('Chuyển khoản')->assertSee('© Cửa hàng Lan');

    // Bản en: bản quyền có bản dịch; địa chỉ để trống → dùng bản vi.
    $this->get('/en')->assertOk()->assertSee('© Lan Store')->assertSee('12 Lê Lợi, Quận 1');
});

it('chưa cấu hình: bản quyền mặc định; theme không còn thanh thông báo riêng (thanh thông báo do plugin vani.store-contents)', function () {
    $this->get('/')->assertOk()->assertDontSee('data-vani-announcement', false)->assertSee('© '.date('Y').' '.config('app.name'));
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
