<?php

declare(strict_types=1);

namespace Plugin\ComplianceVn\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Modules\Shared\Contracts\Settings;
use Plugin\ComplianceVn\ComplianceVnServiceProvider;

/**
 * Thông tin chủ quản website trước đây nhập ở chân trang của theme (ADR-062): chép sang cài đặt của plugin khi cài, chỉ ô còn trống.
 */
final class CopyWebsiteOwnerFromTheme extends Seeder
{
    public function run(Settings $settings): void
    {
        $footer = (array) ($settings->get('core', 'storefront.theme_settings.vani-base', [])['footer'] ?? []);
        // Địa chỉ trụ sở để trống từng được hiểu là trùng địa chỉ liên hệ.
        if (array_filter((array) ($footer['company_name'] ?? [])) !== [] && array_filter((array) ($footer['company_address'] ?? [])) === []) {
            $footer['company_address'] = $footer['contact_address'] ?? null;
        }
        if (is_string($footer['registration_date'] ?? null) && $footer['registration_date'] !== '') {
            $footer['registration_date'] = Carbon::parse($footer['registration_date'])->format('d/m/Y');
        }
        $values = [];
        foreach (['company_name', 'company_address', 'registration_place'] as $key) {
            foreach (array_filter((array) ($footer[$key] ?? []), is_string(...)) as $locale => $text) {
                $values["{$key}.{$locale}"] = $text;
            }
        }
        foreach (['legal_representative', 'registration_number', 'registration_date', 'moit_url', 'moit_badge'] as $key) {
            $values[$key] = $footer[$key] ?? null;
        }
        $current = $settings->explicit(ComplianceVnServiceProvider::ID);
        foreach ($values as $key => $value) {
            if ($value !== null && $value !== '' && ! array_key_exists($key, $current)) {
                $settings->set(ComplianceVnServiceProvider::ID, $key, $value);
            }
        }
    }
}
