<?php

declare(strict_types=1);

namespace Modules\Customer\Application;

use Modules\Identity\Contracts\Authorizer;
use Modules\Shared\Contracts\Settings;

/**
 * Cài đặt "Mọi nhân viên xem được khách hàng" (mặc định tắt): cửa hàng ít người cho mọi nhân viên vào được Admin có thêm
 * `customers.view` mà không sửa từng vai trò. Chỉ thêm quyền xem; liên hệ khách vẫn che khi thiếu `customers.pii`.
 */
final class SharedCustomerViewAuthorizer implements Authorizer
{
    public const string SETTING = 'customer.staff_view_all';

    public const string PERMISSION = 'customers.view';

    public function __construct(
        private readonly Authorizer $roles,
        private readonly Settings $settings,
    ) {}

    public function allows(int $staffUserId, string $permission): bool
    {
        return $this->roles->allows($staffUserId, $permission)
            || ($permission === self::PERMISSION
                && (bool) $this->settings->get('core', self::SETTING, false)
                && $this->roles->allows($staffUserId, 'admin.access'));
    }

    public function isSuperAdmin(int $staffUserId): bool
    {
        return $this->roles->isSuperAdmin($staffUserId);
    }
}
