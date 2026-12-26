<?php

declare(strict_types=1);

namespace Modules\Ordering\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Domain\OrderPolicy;
use Modules\Shared\Support\Countries;

/**
 * @property int $id
 * @property string $public_id
 * @property string $number
 * @property string $source
 * @property int|null $customer_id
 * @property string $currency_code
 * @property int|null $fx_rate_micros
 * @property OrderStatus $order_status
 * @property string $payment_status
 * @property string $fulfillment_status
 * @property string|null $delivery_issue
 * @property string $return_status
 * @property string $payment_method
 * @property int $subtotal_amount
 * @property int $discount_amount
 * @property int $shipping_amount
 * @property int $fee_amount phí (khắc tên, gói quà…) đã gồm trong total_amount (0.5.185)
 * @property int $tax_amount
 * @property int $total_amount
 * @property int $supplement_due_amount phần thu thêm khi giao của đơn đã trả trước (L117); Payment ghi
 * @property array<string, mixed> $customer_snapshot
 * @property string|null $customer_phone
 * @property string|null $access_token_hash
 * @property array<string, string> $shipping_address
 * @property array<string, mixed> $shipping_method
 * @property string|null $note
 * @property string $reservation_key
 * @property string|null $source_cart_id
 * @property int|null $parent_order_id
 * @property int|null $assignee_id
 * @property array<string, mixed>|null $meta
 * @property int $lock_version
 * @property CarbonImmutable $placed_at
 * @property string|null $locale ngôn ngữ khách dùng khi đặt (0.3.59)
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class Order extends Model
{
    /**
     * Liệt kê cột thay vì `$guarded`: `$guarded` khiến Eloquent đọc danh sách cột từ CSDL ở lần gán đầu tiên của mỗi
     * tiến trình — mỗi request đặt hàng thêm một truy vấn information_schema (§6b L95).
     */
    protected $fillable = [
        'public_id', 'number', 'source', 'locale', 'customer_id', 'currency_code', 'fx_rate_micros', 'order_status', 'payment_status',
        'fulfillment_status', 'delivery_issue', 'return_status', 'payment_method', 'subtotal_amount',
        'discount_amount', 'shipping_amount', 'fee_amount', 'tax_amount', 'total_amount', 'supplement_due_amount', 'customer_snapshot', 'customer_phone',
        'access_token_hash', 'shipping_address', 'shipping_method', 'note', 'reservation_key', 'source_cart_id',
        'parent_order_id', 'meta', 'lock_version', 'placed_at', 'assignee_id',
    ];

    protected function casts(): array
    {
        return [
            'order_status' => OrderStatus::class,
            'subtotal_amount' => 'integer', 'discount_amount' => 'integer', 'shipping_amount' => 'integer', 'fee_amount' => 'integer', 'tax_amount' => 'integer', 'total_amount' => 'integer', 'supplement_due_amount' => 'integer',
            'customer_snapshot' => 'array', 'shipping_address' => 'array', 'shipping_method' => 'array', 'meta' => 'array',
            'fx_rate_micros' => 'integer', 'lock_version' => 'integer', 'placed_at' => 'immutable_datetime',
        ];
    }

    /**
     * Đơn đặt trước khi địa chỉ có quốc gia (ADR-061 §6) không có `country_code`: là nước của cửa hàng.
     *
     * @return array<string, string>
     */
    public function getShippingAddressAttribute(?string $value): array
    {
        $address = $value === null ? [] : (array) $this->fromJson($value);

        return ($address['country_code'] ?? '') === '' ? [...$address, 'country_code' => Countries::store()] : $address;
    }

    /** Chờ nhân viên xác nhận (đơn trả trước chưa nhận được tiền thì chờ tiền, chưa chờ xác nhận). */
    public function awaitsConfirmation(): bool
    {
        return OrderPolicy::canConfirm($this->order_status, (string) $this->payment_status, (int) $this->total_amount);
    }

    /**
     * Số tiền người giao hàng phải thu: cả đơn khi trả khi nhận hàng, phần thu thêm khi đơn đã trả trước rồi tăng tổng (L117).
     */
    public function dueOnDelivery(): int
    {
        return $this->payment_status === 'cod_pending' ? $this->total_amount : (int) $this->supplement_due_amount;
    }

    /**
     * @return HasMany<OrderLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class)->orderBy('id');
    }

    /**
     * @return HasMany<OrderAdjustment, $this>
     */
    public function adjustments(): HasMany
    {
        return $this->hasMany(OrderAdjustment::class)->orderBy('id');
    }

    /**
     * @return HasMany<OrderFee, $this>
     */
    public function fees(): HasMany
    {
        return $this->hasMany(OrderFee::class)->orderBy('id');
    }
}
