<?php

declare(strict_types=1);

namespace Plugin\ComplianceVn;

use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\PluginServiceProvider;
use Modules\Shared\Contracts\SettingDefaults;
use Modules\Shared\Support\StoreLocale;
use Modules\Storefront\Contracts\Data\SlotView;
use Modules\Storefront\Contracts\StorefrontEnricher;
use Plugin\ComplianceVn\Application\ComplianceChecks;
use Plugin\ComplianceVn\Application\WebsiteOwner;
use Plugin\ComplianceVn\Database\ComplianceDemoContent;
use Plugin\ComplianceVn\Infrastructure\MoitBadgeEnricher;
use Plugin\ComplianceVn\Infrastructure\VietnamSettingDefaults;

/**
 * Plugin hệ thống (ADR-062): quy định của pháp luật Việt Nam với website bán hàng. Căn cứ từng phần ở README.
 */
final class ComplianceVnServiceProvider extends PluginServiceProvider
{
    public const string ID = 'vani.compliance-vn';

    protected function pluginId(): string
    {
        return self::ID;
    }

    public function boot(): void
    {
        $this->translations($this->pluginPath('Resources/lang'), 'vani-compliance-vn');
        $this->storefrontViews($this->pluginPath('Resources/views'), 'vani-compliance-vn');
        $settings = $this->definitions();
        $this->settings($settings);
        $this->storefrontSettings(array_values(array_diff(array_column($settings, 'key'), [WebsiteOwner::BADGE])));

        $this->contribute(SettingDefaults::TAG, VietnamSettingDefaults::class);
        $this->contribute(StorefrontEnricher::TAG, MoitBadgeEnricher::class);
        $this->onSlot('vani.storefront.layout.footer.after', $this->footer(...));

        $extensions = $this->app->make(Extensions::class);
        $extensions->doctorCheck('compliance_vn_owner', fn (): ?string => $this->app->make(ComplianceChecks::class)->owner());
        $extensions->doctorCheck('compliance_vn_terms', fn (): ?string => $this->app->make(ComplianceChecks::class)->terms());
        if ($this->app->runningInConsole() && ! $this->app->isProduction()) {
            $this->contribute(DemoContent::TAG, ComplianceDemoContent::class);
        }
    }

    /** Trang thanh toán có chân trang tối giản riêng nên không in. */
    private function footer(): ?SlotView
    {
        if (request()->routeIs('storefront.checkout*', 'storefront.*.checkout*')) {
            return null;
        }
        $owner = $this->app->make(WebsiteOwner::class)->footer($this->app->getLocale());

        return $owner === null ? null : new SlotView('vani-compliance-vn::footer', ['owner' => $owner]);
    }

    /**
     * @return list<array{key: string, label: string, type?: string, help?: string, rules?: list<mixed>}>
     */
    private function definitions(): array
    {
        $perLocale = fn (string $key, string $type, int $max): array => array_map(fn (string $locale): array => [
            'key' => "{$key}.{$locale}", 'label' => "vani-compliance-vn::texts.settings.{$key}", 'type' => $type,
            'help' => "vani-compliance-vn::texts.settings.{$key}_help", 'rules' => ["max:{$max}"],
        ], StoreLocale::supported());

        return [
            ...$perLocale('company_name', 'string', 200),
            ...$perLocale('company_address', 'text', 500),
            ['key' => 'legal_representative', 'label' => 'vani-compliance-vn::texts.settings.legal_representative', 'help' => 'vani-compliance-vn::texts.settings.legal_representative_help', 'rules' => ['max:120']],
            ['key' => 'registration_number', 'label' => 'vani-compliance-vn::texts.settings.registration_number', 'help' => 'vani-compliance-vn::texts.settings.registration_number_help', 'rules' => ['max:40']],
            ['key' => 'registration_date', 'label' => 'vani-compliance-vn::texts.settings.registration_date', 'help' => 'vani-compliance-vn::texts.settings.registration_date_help', 'rules' => ['date_format:d/m/Y']],
            ...$perLocale('registration_place', 'string', 200),
            ['key' => 'moit_url', 'label' => 'vani-compliance-vn::texts.settings.moit_url', 'help' => 'vani-compliance-vn::texts.settings.moit_url_help', 'rules' => ['url:https,http', 'max:500']],
            ['key' => WebsiteOwner::BADGE, 'label' => 'vani-compliance-vn::texts.settings.moit_badge', 'type' => 'media', 'help' => 'vani-compliance-vn::texts.settings.moit_badge_help'],
        ];
    }
}
