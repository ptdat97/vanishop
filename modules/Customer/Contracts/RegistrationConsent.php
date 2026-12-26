<?php

declare(strict_types=1);

namespace Modules\Customer\Contracts;

use Modules\Customer\Contracts\Data\ConsentRequirement;
use Modules\Shared\Contracts\PluginApi;

/**
 * Extension point (tag `vani.customer.registration_consent`, ADR-062): điều khoản và chính sách khách phải đồng ý trước khi mở tài
 * khoản. Core hiện ô tích (không tích sẵn), từ chối khi thiếu (`customer.terms_required`) và ghi mã phiên bản vào lịch sử đồng ý.
 * Không có implementation, hoặc mọi implementation trả null → không hỏi. Nhiều implementation: dùng cái đầu tiên có yêu cầu.
 *
 * Đăng ký: `$this->contribute(RegistrationConsent::TAG, MyConsent::class)` trong PluginServiceProvider.
 */
#[PluginApi]
interface RegistrationConsent
{
    public const string TAG = 'vani.customer.registration_consent';

    /** Mã ổn định (plugin dùng id của mình). */
    public function code(): string;

    /** Yêu cầu đang áp dụng, link theo ngôn ngữ `$locale`; null = hiện không cần hỏi. */
    public function requirement(string $locale): ?ConsentRequirement;

    /** URL Admin mở lại đúng nội dung một phiên bản khách đã đồng ý; null = không có phiên bản đó. */
    public function versionUrl(string $version): ?string;
}
