<?php

declare(strict_types=1);

namespace Plugin\ZaloZns\Persistence;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Bản sao mẫu tin ở Zalo (Zalo là nơi soạn và duyệt mẫu).
 *
 * @property int $id
 * @property string $template_id
 * @property string|null $name
 * @property string $status
 * @property string|null $tag
 * @property list<string>|null $params
 * @property string|null $reason
 * @property Carbon|null $synced_at
 */
final class Template extends Model
{
    public const string ENABLED = 'ENABLE';

    protected $table = 'plg_zalo_zns_templates';

    protected $fillable = ['template_id', 'name', 'status', 'tag', 'params', 'reason', 'synced_at'];

    protected function casts(): array
    {
        return ['params' => 'array', 'synced_at' => 'datetime'];
    }
}
