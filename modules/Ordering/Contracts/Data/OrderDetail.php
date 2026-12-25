<?php

declare(strict_types=1);

namespace Modules\Ordering\Contracts\Data;

use Modules\Shared\Contracts\PluginApi;

/**
 * Đơn đầy đủ để hiển thị (khách hoặc Admin), từ snapshot — không đọc catalog hiện tại.
 */
#[PluginApi]
final readonly class OrderDetail
{
    /**
     * @param  array{code: string, label: string}  $customerStatus
     * @param  array{full_name: string, phone: string, email: ?string}  $customer
     * @param  array<string, string>  $shippingAddress
     * @param  array<string, mixed>  $shippingMethod
     * @param  list<array<string, mixed>>  $lines
     * @param  list<array<string, mixed>>  $adjustments
     * @param  list<array<string, mixed>>  $events
     * @param  array<string, int>  $amounts  subtotal, discount, shipping, fees, tax, total, due_on_delivery (còn phải thu khi giao)
     */
    public function __construct(
        public int $id,
        public string $publicId,
        public string $number,
        public string $orderStatus,
        public string $paymentStatus,
        public string $fulfillmentStatus,
        public string $returnStatus,
        public string $paymentMethod,
        public array $customerStatus,
        public string $currencyCode,
        public array $amounts,
        public array $customer,
        public array $shippingAddress,
        public array $shippingMethod,
        public ?string $note,
        public string $placedAt,
        public array $lines,
        public array $adjustments,
        public array $events,
        public bool $cancellableByCustomer,
        public int $lockVersion,
        public string $source = 'web',
        /** @var array<string, mixed> Tầng giá (0.3.37): PriceBreakdown::toArray(). */
        public array $pricing = [],
        /**
         * Khách xác nhận đã nhận hàng (0.3.78): `confirmed_at`, `returns_waived`, `can_confirm`.
         *
         * @var array{confirmed_at?: ?string, returns_waived?: bool, can_confirm?: bool}
         */
        public array $receipt = [],
        /**
         * Phí của đơn (0.5.185): khắc tên, gói quà… — `order_line_id` null = phí cả đơn; `amount` đã trừ phần huỷ.
         *
         * @var list<array{code: string, label: string, source: string, amount: int, tax_amount: int, order_line_id: ?int, refundable: bool}>
         */
        public array $fees = [],
    ) {}
}
