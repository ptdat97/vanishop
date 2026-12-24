<?php

declare(strict_types=1);

namespace Modules\Shared\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Dòng cấu hình thị trường (ADR-061). Thị trường mặc định để trống `currency_code`, `default_locale`: lấy theo cửa hàng.
 *
 * @property int $id
 * @property string $code
 * @property string|null $currency_code
 * @property string|null $default_locale
 * @property bool $is_default
 * @property bool $is_active
 * @property int $sort_order
 */
final class MarketRecord extends Model
{
    protected $table = 'markets';

    protected $fillable = ['code', 'currency_code', 'default_locale', 'is_default', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }
}
