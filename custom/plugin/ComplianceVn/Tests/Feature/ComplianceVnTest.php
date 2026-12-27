<?php

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Persistence\Models\Media;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Testing\DemoContentContract;
use Modules\Extension\Testing\FakeDemoStore;
use Modules\Notification\Application\DeliverySettings;
use Modules\Pricing\Contracts\Data\DiscountCap;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Testing\SettingDefaultsContract;
use Modules\Storefront\Testing\StorefrontEnricherContract;
use Plugin\ComplianceVn\Database\ComplianceDemoContent;
use Plugin\ComplianceVn\Database\Seeders\CopyWebsiteOwnerFromTheme;
use Plugin\ComplianceVn\Infrastructure\MoitBadgeEnricher;
use Plugin\ComplianceVn\Infrastructure\VietnamSettingDefaults;

require_once __DIR__.'/../../../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

SettingDefaultsContract::define('vani.compliance-vn', fn () => app(VietnamSettingDefaults::class));
DemoContentContract::define('vani.compliance-vn', fn () => app(ComplianceDemoContent::class), fn () => new FakeDemoStore);

StorefrontEnricherContract::define('vani.compliance-vn store', fn () => app(MoitBadgeEnricher::class), items: function (): array {
    T::seed(function (): void {
        app(Settings::class)->set('vani.compliance-vn', 'moit_badge', moitBadge()->id);
        app(Settings::class)->set('vani.compliance-vn', 'moit_url', 'https://online.gov.vn/abc');
    });

    return [['id' => 'store']];
});

function moitBadge(): Media
{
    return Media::query()->create(['disk' => 'public', 'path' => 'media/bct.png', 'folder' => '', 'original_name' => 'bct.png', 'mime_type' => 'image/png', 'size_bytes' => 1, 'width' => 300, 'height' => 114, 'checksum' => hash('sha256', 'bct')]);
}

beforeEach(function () {
    C::store();
    $this->save = function (array $values): void {
        T::seed(function () use ($values): void {
            foreach (array_keys(app(Settings::class)->explicit('vani.compliance-vn')) as $key) {
                app(Settings::class)->forget('vani.compliance-vn', $key);
            }
            foreach ($values as $key => $value) {
                app(Settings::class)->set('vani.compliance-vn', $key, $value);
            }
        });
    };
});

it('mặc định 50% và 7–22 giờ khi cửa hàng ở Việt Nam; nước khác thì không giới hạn', function () {
    expect(DiscountCap::basisPoints(app(Settings::class)))->toBe(5_000)
        ->and(app(DeliverySettings::class)->marketingHours())->toBe(['from' => '07:00', 'to' => '22:00']);

    config(['vanishop.locale.country' => 'US']);
    expect(DiscountCap::basisPoints(app(Settings::class)))->toBe(10_000)->and(app(DeliverySettings::class)->marketingHours())->toBeNull();
});

it('chân trang: giấy chứng nhận của doanh nghiệp; hộ kinh doanh chỉ có mã số thuế; chưa nhập hoặc ở trang thanh toán thì không in', function () {
    $this->get('/')->assertOk()->assertDontSee('data-vani-footer-legal', false);

    ($this->save)(['company_name.vi' => 'Công ty TNHH Lan', 'company_name.en' => 'Lan Co., Ltd', 'company_address.vi' => '12 Lê Lợi', 'legal_representative' => 'Trần Thị Lan', 'registration_number' => '0312345678', 'registration_date' => '09/03/2025', 'registration_place.vi' => 'Sở Tài chính Hà Nội', 'moit_url' => 'https://online.gov.vn/abc']);
    $this->get('/')->assertOk()->assertSeeInOrder(['</footer>', 'data-vani-footer-legal', 'Công ty TNHH Lan', 'Địa chỉ trụ sở chính: 12 Lê Lợi', 'Giấy chứng nhận đăng ký doanh nghiệp số 0312345678, cấp ngày 09/03/2025, nơi cấp Sở Tài chính Hà Nội', 'Trần Thị Lan', 'href="https://online.gov.vn/abc"', 'Đã thông báo Bộ Công Thương'], false);
    $this->get('/en')->assertOk()->assertSee('Lan Co., Ltd')->assertSee('12 Lê Lợi');
    $this->getJson('/api/storefront/v1/store')->assertOk();

    ($this->save)(['company_name.vi' => 'Hộ kinh doanh Lan', 'registration_number' => '8012345678']);
    $this->get('/')->assertSee('Mã số thuế: 8012345678')->assertDontSee('Giấy chứng nhận')->assertDontSee('Bộ Công Thương');
});

it('biểu tượng của Bộ Công Thương: chỉ hiện khi có link; ảnh đang dùng không xoá được', function () {
    $media = T::seed(fn () => moitBadge());
    $api = fn (): ?string => $this->getJson('/api/storefront/v1/store')->assertOk()->json('data.extensions')['vani.compliance-vn']['moit_badge'] ?? null;
    $used = fn (): bool => DB::table('mediables')->where('media_id', $media->id)->exists();

    ($this->save)(['company_name.vi' => 'Công ty TNHH Lan', 'moit_badge' => $media->id]);
    $this->get('/')->assertSee('data-vani-footer-legal', false)->assertDontSee('data-vani-moit-badge', false);
    expect($used())->toBeTrue()->and($api())->toBeNull();

    ($this->save)(['moit_badge' => $media->id, 'moit_url' => 'https://online.gov.vn/abc']);
    $this->get('/')->assertSeeInOrder(['href="https://online.gov.vn/abc"', 'data-vani-moit-badge', 'alt="Đã thông báo Bộ Công Thương"'], false)->assertSee($api(), false);
    expect($api())->toContain('http');

    ($this->save)(['moit_url' => 'https://online.gov.vn/abc']);
    $this->get('/')->assertDontSee('data-vani-moit-badge', false)->assertSee('Đã thông báo Bộ Công Thương');
    expect($used())->toBeFalse()->and($api())->toBeNull();
});

it('doctor báo thông tin chủ quản còn thiếu và form mở tài khoản chưa hỏi đồng ý', function () {
    $check = fn (string $code): ?string => app(Extensions::class)->doctorChecks()[$code]();
    expect($check('compliance_vn_owner'))->toContain('địa chỉ trụ sở')->and($check('compliance_vn_terms'))->toBeString();

    ($this->save)(['company_name.vi' => 'Lan', 'company_address.vi' => '12 Lê Lợi', 'registration_number' => '8012345678']);
    expect($check('compliance_vn_owner'))->toBeNull();
});

it('khi cài: chép thông tin đã nhập ở chân trang theme; trụ sở để trống lấy địa chỉ liên hệ; không ghi đè giá trị đã có', function () {
    $settings = app(Settings::class);
    T::seed(function () use ($settings): void {
        $settings->set('core', 'storefront.theme_settings.vani-base', ['footer' => ['company_name' => ['vi' => 'Công ty Lan'], 'contact_address' => ['vi' => '12 Lê Lợi'], 'registration_date' => '2025-03-09', 'registration_number' => '1']]);
        $settings->set('vani.compliance-vn', 'registration_number', '2');
        app()->call([new CopyWebsiteOwnerFromTheme, 'run']);
    });

    expect($settings->explicit('vani.compliance-vn'))->toEqual(['company_name.vi' => 'Công ty Lan', 'company_address.vi' => '12 Lê Lợi', 'registration_date' => '09/03/2025', 'registration_number' => '2']);
});
