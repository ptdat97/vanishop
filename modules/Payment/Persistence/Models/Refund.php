<?php

declare(strict_types=1);

namespace Modules\Payment\Persistence\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Payment\Domain\RefundStatus;

/**
 * @property int $id
 * @property string $public_id
 * @property int $payment_id
 * @property int $amount
 * @property string $status {@see RefundStatus}
 * @property string $reason
 * @property string $idempotency_key
 * @property string|null $gateway_reference
 * @property string|null $requested_by_type
 * @property int|null $requested_by_id
 * @property bool $owed tiền của nghiệp vụ đã chốt (đổi/trả): từ chối thì cửa hàng vẫn còn nợ khách
 * @property int|null $decided_by_id nhân viên duyệt hoặc từ chối
 * @property Carbon|null $decided_at
 * @property string|null $decision_note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class Refund extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['payment_id' => 'integer', 'amount' => 'integer', 'requested_by_id' => 'integer', 'decided_by_id' => 'integer', 'owed' => 'boolean', 'decided_at' => 'datetime'];
    }
}
