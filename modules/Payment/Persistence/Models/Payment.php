<?php

declare(strict_types=1);

namespace Modules\Payment\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Payment\Domain\PaymentStatus;
use Modules\Payment\Domain\RefundRules;

/**
 * @property int $id
 * @property string $public_id
 * @property int $order_id
 * @property string $gateway_code
 * @property int $amount
 * @property int $refunded_amount
 * @property int $refund_pending_amount số đang chờ duyệt hoàn, chưa tính vào `refunded_amount`
 * @property string $currency_code
 * @property PaymentStatus $status
 * @property string|null $gateway_reference
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $paid_at
 * @property int $lock_version
 * @property Carbon|null $created_at
 */
final class Payment extends Model
{
    /** Khoá `meta`: mã công khai của khoản chuyển khoản mà khoản thu khi giao này thay thế. */
    public const string REPLACES_TRANSFER = 'replaces_transfer';

    /**
     * Liệt kê cột thay vì `$guarded`: `$guarded` khiến Eloquent đọc danh sách cột từ CSDL ở lần gán đầu tiên của mỗi
     * tiến trình — mỗi request đặt hàng thêm một truy vấn information_schema (§6b L95).
     */
    protected $fillable = [
        'public_id', 'order_id', 'gateway_code', 'amount', 'refunded_amount', 'refund_pending_amount', 'currency_code', 'status',
        'gateway_reference', 'expires_at', 'paid_at', 'meta', 'lock_version',
    ];

    /**
     * Khoản thu thêm khi giao của đơn đã trả trước (tổng đơn tăng sau khi trả, L117) — cộng với khoản chính mới đủ tổng
     * đơn, không phải lượt thanh toán trùng.
     */
    public function isSupplement(): bool
    {
        return ($this->meta['supplement'] ?? false) === true;
    }

    /** Khoản thu khi giao thay cho khoản chuyển khoản khách đã đổi (`Payments::switchToCod()`); truyền khoản cũ để hỏi đúng cặp. */
    public function replacesTransfer(?self $transfer = null): bool
    {
        $replaced = $this->meta[self::REPLACES_TRANSFER] ?? null;

        return $replaced !== null && ($transfer === null || $replaced === $transfer->public_id);
    }

    /** Số còn tạo được khoản hoàn: đã thu, trừ phần đã hoàn và phần đang chờ duyệt. */
    public function refundable(): int
    {
        return RefundRules::refundable((int) $this->amount, (int) $this->refunded_amount + (int) $this->refund_pending_amount);
    }

    protected function casts(): array
    {
        return [
            'order_id' => 'integer', 'amount' => 'integer', 'refunded_amount' => 'integer', 'refund_pending_amount' => 'integer',
            'status' => PaymentStatus::class, 'expires_at' => 'immutable_datetime', 'paid_at' => 'immutable_datetime', 'meta' => 'array', 'lock_version' => 'integer',
        ];
    }
}
