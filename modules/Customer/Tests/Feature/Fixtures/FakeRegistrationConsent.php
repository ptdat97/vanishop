<?php

declare(strict_types=1);

namespace Modules\Customer\Tests\Feature\Fixtures;

use Modules\Customer\Contracts\Data\ConsentRequirement;
use Modules\Customer\Contracts\RegistrationConsent;

/** Điều khoản giả của plugin; `$version` là phiên bản đang áp dụng, `$required` = false thì không hỏi. */
final class FakeRegistrationConsent implements RegistrationConsent
{
    public static bool $required = false;

    public static ?string $version = null;

    public function code(): string
    {
        return 'fake_terms';
    }

    public function requirement(string $locale): ?ConsentRequirement
    {
        return self::$required ? new ConsentRequirement([['label' => 'Chính sách bảo mật', 'url' => 'https://shop.test/chinh-sach-bao-mat']], self::$version) : null;
    }

    public function versionUrl(string $version): ?string
    {
        return $version === self::$version ? "https://shop.test/admin/terms/{$version}" : null;
    }
}
