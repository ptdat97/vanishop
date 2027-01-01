<?php

declare(strict_types=1);

namespace Modules\Pricing\Persistence\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Modules\Extension\Contracts\PluginDirectory;
use Modules\Pricing\Domain\PriceListType;
use Modules\Shared\Domain\Schedule\WeeklySchedule;
use Modules\Shared\Support\StoreClock;
use Modules\Shared\Support\StoreCurrency;

/**
 * @property int $id
 * @property int|null $customer_group_id
 * @property string $code
 * @property string $name
 * @property string $currency_code
 * @property PriceListType $type
 * @property int $priority
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property list<array{days: list<int>, from: string, to: string}>|null $recurrence lịch lặp theo tuần (0.5.116)
 * @property string $status
 * @property int $lock_version
 * @property string|null $managed_by
 * @property string|null $managed_key
 * @property string|null $managed_route
 */
final class PriceList extends Model
{
    protected $fillable = ['code', 'name', 'currency_code', 'type', 'customer_group_id', 'priority', 'starts_at', 'ends_at', 'recurrence', 'status', 'lock_version',
        'managed_by', 'managed_key', 'managed_route'];

    protected function casts(): array
    {
        return ['type' => PriceListType::class, 'priority' => 'integer', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'recurrence' => 'array', 'lock_version' => 'integer'];
    }

    public function schedule(): ?WeeklySchedule
    {
        return WeeklySchedule::fromArray($this->recurrence);
    }

    /** Đang trong khung của lịch lặp (không lặp = luôn trong khung); không xét trạng thái/khoảng thời gian. */
    public function isInWindowAt(int $now): bool
    {
        return $this->schedule()?->isOpenAt($now, StoreClock::zone()) ?? true;
    }

    /** Bảng giá của tiền tệ khác tiền tệ cửa hàng (ADR-061). */
    public function isForeign(): bool
    {
        return $this->currency_code !== StoreCurrency::code();
    }

    /** Bảng giá niêm yết của tiền tệ khác: sửa ngay ở trang bảng giá; bảng niêm yết chính sửa ở sản phẩm. */
    public function isForeignBase(): bool
    {
        return $this->type === PriceListType::Base && $this->isForeign();
    }

    /** Do plugin quản lý qua ManagedPriceLists (0.5.115): Admin chỉ xem. */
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
     * @return HasMany<Price, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(Price::class);
    }
}
