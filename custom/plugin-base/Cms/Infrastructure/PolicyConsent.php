<?php

declare(strict_types=1);

namespace Plugin\Cms\Infrastructure;

use Modules\Customer\Contracts\Data\ConsentRequirement;
use Modules\Customer\Contracts\RegistrationConsent;
use Plugin\Cms\Application\PolicyVersions;
use Plugin\Cms\CmsServiceProvider;

/**
 * Khách mở tài khoản phải đồng ý các trang được đánh dấu "Khách phải đồng ý khi mở tài khoản". Mã phiên bản là số đã công bố.
 */
final class PolicyConsent implements RegistrationConsent
{
    public function __construct(private readonly PolicyVersions $policies) {}

    public function code(): string
    {
        return CmsServiceProvider::ID;
    }

    public function requirement(string $locale): ?ConsentRequirement
    {
        $links = $this->policies->links($locale);
        if ($links === []) {
            return null;
        }
        $number = $this->policies->currentNumber();

        return new ConsentRequirement($links, $number === null ? null : (string) $number);
    }

    public function versionUrl(string $version): ?string
    {
        return ctype_digit($version) && $this->policies->exists((int) $version) ? route('admin.plugins.vani-cms.policies.show', (int) $version) : null;
    }
}
