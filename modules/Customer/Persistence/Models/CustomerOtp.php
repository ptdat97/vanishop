<?php

declare(strict_types=1);

namespace Modules\Customer\Persistence\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Mã OTP đã phát (`OtpService` đọc/ghi bằng query builder). Model chỉ để `model:prune` xoá mã hết hạn, vì mỗi dòng giữ số
 * điện thoại và IP của khách. Giới hạn tần suất nằm ở RateLimiter nên không cần dòng cũ.
 */
final class CustomerOtp extends Model
{
    use MassPrunable;

    protected $table = 'customer_otps';

    /**
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('expires_at', '<', now());
    }
}
