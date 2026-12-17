<?php

declare(strict_types=1);

namespace Modules\Customer\Persistence\Models;

use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * @property Carbon|null $expires_at
 * @property Carbon|null $last_used_at
 *
 * Token phiên khách (Sanctum personal access token, ADR-057). Guard của Sanctum ghi `last_used_at` mỗi request; model
 * này bỏ lần ghi chỉ đổi `last_used_at` khi lần trước chưa quá 5 phút, để request đăng nhập không thành một lần UPDATE.
 */
final class CustomerAccessToken extends PersonalAccessToken
{
    protected $table = 'personal_access_tokens';

    private const int LAST_USED_RESOLUTION_MINUTES = 5;

    protected static function booted(): void
    {
        self::updating(function (self $token): ?bool {
            $previous = $token->getOriginal('last_used_at');

            return array_keys($token->getDirty()) === ['last_used_at'] && $previous !== null && $previous->gt(now()->subMinutes(self::LAST_USED_RESOLUTION_MINUTES))
                ? false
                : null;
        });
    }

    /** Còn hạn và thuộc khách đang hoạt động — điều kiện chung của guard `sanctum` và `AuthService::authenticate()`. */
    public function isUsableByCustomer(): bool
    {
        return ($this->expires_at === null || ! $this->expires_at->isPast())
            && $this->tokenable instanceof Customer
            && $this->tokenable->isActive();
    }
}
