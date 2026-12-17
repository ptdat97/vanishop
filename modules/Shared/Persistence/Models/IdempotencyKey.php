<?php

declare(strict_types=1);

namespace Modules\Shared\Persistence\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Idempotency-Key đã lưu (`IdempotencyStore` đọc/ghi bằng query builder). Model chỉ để `model:prune` xoá key hết hạn.
 */
final class IdempotencyKey extends Model
{
    use MassPrunable;

    protected $table = 'idempotency_keys';

    /**
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('expires_at', '<', now());
    }
}
