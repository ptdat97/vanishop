<?php

declare(strict_types=1);

namespace Modules\Promotion\Persistence\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Modules\Extension\Contracts\PluginDirectory;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property string|null $managed_by
 * @property string|null $managed_key
 * @property string|null $managed_route
 * @property list<array{days: list<int>, from: string, to: string}>|null $recurrence lịch lặp theo tuần (0.5.116), ghi xuống thành viên
 * @property string $status draft | active | stopped
 * @property Carbon|null $stopped_at
 * @property int $lock_version
 */
final class Campaign extends Model
{
    public const string DRAFT = 'draft';

    public const string ACTIVE = 'active';

    public const string STOPPED = 'stopped';

    protected $fillable = ['code', 'name', 'description', 'starts_at', 'ends_at', 'recurrence', 'status', 'stopped_at', 'lock_version', 'managed_by', 'managed_key', 'managed_route'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'recurrence' => 'array', 'stopped_at' => 'datetime', 'lock_version' => 'integer'];
    }

    /** Do plugin quản lý qua `Campaigns::sync` (0.5.118): Admin chỉ xem. */
    public function isManaged(): bool
    {
        return $this->managed_by !== null;
    }

    /** Màn hình sửa của plugin; plugin tắt (route vẫn đăng ký nhưng trả 404) hoặc không còn route → null. */
    public function managedUrl(): ?string
    {
        return $this->managed_route !== null && $this->managed_key !== null && Route::has($this->managed_route)
            && (app(PluginDirectory::class)->find((string) $this->managed_by)->enabled ?? true)
            ? route($this->managed_route, [$this->managed_key])
            : null;
    }

    /**
     * @return HasMany<Promotion, $this>
     */
    public function promotions(): HasMany
    {
        return $this->hasMany(Promotion::class);
    }

    /**
     * Trạng thái hiển thị: draft | scheduled | running | ended | stopped.
     */
    public function state(?Carbon $now = null): string
    {
        $now ??= now();

        return match (true) {
            $this->status === self::DRAFT => 'draft',
            $this->status === self::STOPPED => 'stopped',
            $now->lt($this->starts_at) => 'scheduled',
            $now->gte($this->ends_at) => 'ended',
            default => 'running',
        };
    }
}
