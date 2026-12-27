<?php

declare(strict_types=1);

namespace Plugin\ComplianceVn\Database;

use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\Contracts\DemoStore;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\StoreLocale;
use Plugin\ComplianceVn\ComplianceVnServiceProvider;

/**
 * Số liệu minh hoạ của cửa hàng demo; không phải doanh nghiệp hay giấy chứng nhận thật.
 */
final class ComplianceDemoContent implements DemoContent
{
    public function __construct(private readonly Settings $settings) {}

    public function seed(DemoStore $store): void
    {
        // Cửa hàng đã nhập thông tin của mình thì không đụng tới.
        if (array_filter($this->settings->explicit(ComplianceVnServiceProvider::ID)) !== []) {
            return;
        }
        $locale = StoreLocale::default();
        foreach ([
            "company_name.{$locale}" => 'Công ty TNHH Vani Studio (demo)', "company_address.{$locale}" => '12 Lê Lợi, Phường Bến Thành, TP. Hồ Chí Minh',
            'legal_representative' => 'Nguyễn Văn Demo', 'registration_number' => '0100000000', 'registration_date' => '15/01/2024',
            "registration_place.{$locale}" => 'Sở Tài chính TP. Hồ Chí Minh', 'moit_url' => 'https://online.gov.vn',
        ] as $key => $value) {
            $this->settings->set(ComplianceVnServiceProvider::ID, $key, $value);
        }
    }

    public function links(): array
    {
        return [];
    }

    public function homeBlocks(DemoStore $store): array
    {
        return [];
    }
}
