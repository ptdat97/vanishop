<?php

declare(strict_types=1);

namespace Modules\Customer\Application;

use Modules\Customer\Contracts\Data\ConsentRequirement;
use Modules\Customer\Contracts\RegistrationConsent;
use Modules\Extension\Contracts\Extensions;

/**
 * Yêu cầu đồng ý khi mở tài khoản, lấy từ các `RegistrationConsent` đang bật.
 */
final class RegistrationConsents
{
    public function __construct(private readonly Extensions $extensions) {}

    public function current(string $locale): ?ConsentRequirement
    {
        foreach ($this->all() as $consent) {
            $requirement = $consent->requirement($locale);
            if ($requirement !== null) {
                return $requirement;
            }
        }

        return null;
    }

    public function versionUrl(string $version): ?string
    {
        foreach ($this->all() as $consent) {
            $url = $consent->versionUrl($version);
            if ($url !== null) {
                return $url;
            }
        }

        return null;
    }

    /**
     * @return array<string, RegistrationConsent>
     */
    private function all(): array
    {
        return $this->extensions->implementations(RegistrationConsent::TAG, RegistrationConsent::class);
    }
}
