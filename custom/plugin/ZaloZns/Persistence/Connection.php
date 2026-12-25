<?php

declare(strict_types=1);

namespace Plugin\ZaloZns\Persistence;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Kết nối với một ứng dụng Zalo. Token mã hoá bằng APP_KEY; refresh token chỉ dùng được một lần nên bản mới nhất phải nằm ở DB,
 * không ở cache.
 *
 * @property int $id
 * @property string $app_id
 * @property string|null $oa_id
 * @property string|null $access_token
 * @property string|null $refresh_token
 * @property Carbon|null $access_expires_at
 * @property Carbon|null $refresh_expires_at
 * @property int|null $daily_quota
 * @property int|null $remaining_quota
 * @property Carbon|null $synced_at
 * @property string|null $last_error
 */
final class Connection extends Model
{
    protected $table = 'plg_zalo_zns_connections';

    protected $fillable = [
        'app_id', 'oa_id', 'access_token', 'refresh_token', 'access_expires_at', 'refresh_expires_at', 'daily_quota', 'remaining_quota',
        'synced_at', 'last_error',
    ];

    protected $hidden = ['access_token', 'refresh_token'];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted', 'refresh_token' => 'encrypted', 'access_expires_at' => 'datetime', 'refresh_expires_at' => 'datetime',
            'daily_quota' => 'integer', 'remaining_quota' => 'integer', 'synced_at' => 'datetime',
        ];
    }
}
