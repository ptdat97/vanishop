<?php

declare(strict_types=1);

namespace Modules\Identity\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Bộ lọc một nhân viên tự lưu cho một danh sách Admin.
 *
 * @property int $id
 * @property int $staff_user_id
 * @property string $screen tên route của danh sách
 * @property string $name
 * @property string $query query string, không có "?" và số trang
 */
final class StaffSavedFilter extends Model
{
    protected $fillable = ['staff_user_id', 'screen', 'name', 'query'];
}
