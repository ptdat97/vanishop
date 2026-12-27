<?php

declare(strict_types=1);

namespace Plugin\ComplianceVn\Application;

use Modules\Customer\Contracts\RegistrationConsent;
use Modules\Extension\Contracts\Extensions;
use Modules\Shared\Support\StoreLocale;

/**
 * Phần còn thiếu, hiện ở Admin → Plugin và `vani:plugin:doctor`; null = đủ.
 */
final class ComplianceChecks
{
    public function __construct(private readonly WebsiteOwner $owner, private readonly Extensions $extensions) {}

    public function owner(): ?string
    {
        $locale = StoreLocale::default();
        $missing = array_keys(array_filter([
            'company_name' => $this->owner->text('company_name', $locale) === null,
            'company_address' => $this->owner->text('company_address', $locale) === null,
            'registration_number' => $this->owner->value('registration_number') === null,
        ]));

        return $missing === [] ? null : __('vani-compliance-vn::texts.checks.owner', [
            'fields' => implode(', ', array_map(fn (string $key): string => match ($key) {
                'company_name' => __('vani-compliance-vn::texts.checks.company_name'),
                'company_address' => __('vani-compliance-vn::texts.checks.company_address'),
                default => __('vani-compliance-vn::texts.checks.registration_number'),
            }, $missing)),
        ]);
    }

    public function terms(): ?string
    {
        foreach ($this->extensions->tagged(RegistrationConsent::TAG) as $consent) {
            if ($consent instanceof RegistrationConsent && $consent->requirement(StoreLocale::default()) !== null) {
                return null;
            }
        }

        return __('vani-compliance-vn::texts.checks.terms');
    }
}
