<?php

declare(strict_types=1);

namespace Modules\Cart\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Cart\Contracts\Data\CartSettings;
use Modules\Cart\Domain\CartStatus;
use Modules\Shared\Contracts\Settings;

/**
 * Giỏ của cửa hàng; chứa sản phẩm của mọi brand.
 *
 * @property int $id
 * @property string $public_id
 * @property string $token_hash
 * @property int|null $customer_id
 * @property string $currency_code
 * @property CartStatus $status
 * @property list<string>|null $voucher_codes
 * @property int $lock_version
 * @property CarbonImmutable $last_activity_at
 */
final class Cart extends Model
{
    use MassPrunable;

    /** Giỏ vừa tạo cũng có phiên bản để so lúc đặt hàng. */
    protected $attributes = ['lock_version' => 0];

    protected $fillable = ['public_id', 'token_hash', 'customer_id', 'currency_code', 'status', 'voucher_codes', 'meta', 'lock_version', 'last_activity_at'];

    protected function casts(): array
    {
        return [
            'status' => CartStatus::class,
            'customer_id' => 'integer',
            'meta' => 'array',
            'voucher_codes' => 'array',
            'lock_version' => 'integer',
            'last_activity_at' => 'immutable_datetime',
            'abandoned_notified_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<CartLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(CartLine::class)->orderBy('id');
    }

    /**
     * Giỏ nhắc khách được: của khách có tài khoản, đang mở và còn hàng.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function remindable(Builder $query): void
    {
        $query->where('status', CartStatus::Active)->whereNotNull('customer_id')->whereHas('lines');
    }

    /**
     * Giỏ bỏ quên (`model:prune`): đang mở hoặc đã gộp, không hoạt động quá `CartSettings::TTL_DAYS` ngày (mặc định 30).
     * Giỏ đã đặt hàng được giữ để truy vết.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        $days = (int) app(Settings::class)->get('core', CartSettings::TTL_DAYS);

        return self::query()->whereIn('status', [CartStatus::Active, CartStatus::Merged])->where('last_activity_at', '<', now()->subDays($days));
    }
}
