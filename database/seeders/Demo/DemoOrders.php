<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Support\Facades\DB;
use Modules\Cart\Contracts\Carts;
use Modules\Catalog\Persistence\Models\Variant;
use Modules\Checkout\Contracts\Checkout;
use Modules\Checkout\Contracts\Data\CheckoutRequest;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Inventory\Contracts\AvailabilityReader;
use Modules\Ordering\Application\OrderCommands;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Contracts\OrderTransitions;
use Modules\Payment\Contracts\Data\PaymentContext;
use Modules\Payment\Contracts\Payments;
use Modules\Shared\Contracts\ShippingAddresses;
use Modules\Shared\Domain\Money\Money;

/**
 * Đặt đơn demo qua đúng luồng thật (giỏ → checkout → giữ hàng) và đưa đơn tới trạng thái cần minh hoạ. Dùng chung cho
 * OrderSeeder và AfterSalesSeeder.
 */
final class DemoOrders
{
    /** [họ tên, SĐT, email, địa chỉ]. */
    public const CUSTOMERS = [
        ['Nguyễn Thị Lan', '0912345678', 'lan.nguyen@example.com', '12 Lê Lợi'],
        ['Trần Minh Anh', '0987654321', 'minhanh@example.com', '45 Nguyễn Huệ'],
        ['Lê Hoàng Mai', '0903111222', null, '8 Pasteur'],
        ['Phạm Thu Hà', '0938555666', 'thuha@example.com', '120 Võ Văn Tần'],
        ['Đỗ Ngọc Linh', '0977123123', null, '3 Hai Bà Trưng'],
        ['Vũ Khánh Vy', '0966888999', 'khanhvy@example.com', '27 Điện Biên Phủ'],
    ];

    public function __construct(
        private readonly Carts $carts,
        private readonly Checkout $checkout,
        private readonly ShippingAddresses $shippingAddresses,
        private readonly AvailabilityReader $availability,
        private readonly OrderReader $orders,
        private readonly OrderCommands $commands,
        private readonly FulfillmentService $fulfillment,
        private readonly Payments $payments,
        private readonly OrderTransitions $transitions,
    ) {}

    /**
     * SKU demo (`VS-*`) đang mở bán còn hàng ở kho giao online.
     *
     * @return list<int>
     */
    public function sellable(int $minimum = 1): array
    {
        $ids = Variant::query()->whereHas('product', fn ($query) => $query->where('product_code', 'like', 'VS-%')->where('status', 'active'))->orderBy('id')->pluck('id')->all();
        $ats = $this->availability->forVariants($ids);

        return array_values(array_filter($ids, fn (int $id): bool => ($ats[$id] ?? 0) >= $minimum));
    }

    /**
     * @param  list<int>  $variantIds
     * @param  list<string>  $vouchers
     * @return int|null id đơn
     */
    public function place(int $customer, array $variantIds, string $idempotencyKey, string $note, string $payment = 'cod', array $vouchers = [], int $quantity = 1): ?int
    {
        [$name, $phone, $email, $street] = self::CUSTOMERS[$customer];
        $cart = $this->carts->create('VND');
        foreach ($variantIds as $variantId) {
            $this->carts->addLine($cart->key, $variantId, $quantity);
        }
        // Chuyển khoản cần tài khoản ngân hàng trong cấu hình plugin; chưa có thì dùng COD.
        $methods = array_column($this->payments->availableMethods(new PaymentContext(Money::vnd(500_000))), 'code');
        $result = $this->checkout->placeOrder(new CheckoutRequest(
            cart: $cart->key,
            contact: ['full_name' => $name, 'phone' => $phone, 'email' => $email],
            shippingAddress: [...(array) $this->address(), 'street_line' => $street],
            shippingMethod: 'standard', paymentMethod: in_array($payment, $methods, true) ? $payment : 'cod', voucherCodes: $vouchers, note: $note, expectedTotal: null,
        ), $idempotencyKey);

        return $this->orders->findByNumber((string) ($result->body['number'] ?? $result->body['data']['number'] ?? ''))?->id;
    }

    /** pending | cancelled | confirmed | shipping | failed_attempt | returned | delivered. */
    public function advance(int $orderId, string $stage): void
    {
        if ($stage === 'pending') {
            return;
        }
        if ($stage === 'cancelled') {
            $this->commands->cancel($orderId, 'Khách đổi ý (demo)', 'staff');

            return;
        }
        // Đơn có thể đã được xác nhận tự động (vd. khách quen) — chỉ xác nhận khi còn chờ.
        if ($this->transitions->can($orderId, OrderStatus::Confirmed)) {
            $this->commands->confirm($orderId, 'Xác nhận (demo)');
        }
        $shipmentId = $stage === 'confirmed' ? null : Shipment::query()->where('order_id', $orderId)->latest('id')->value('id');
        if ($shipmentId !== null) {
            $this->ship((int) $shipmentId, $stage);
        }
    }

    /** Đặt mã vận đơn rồi chạy các mốc giao hàng tới `$stage`. */
    public function ship(int $shipmentId, string $stage): void
    {
        if (Shipment::query()->whereKey($shipmentId)->value('tracking_number') === null) {
            $this->fulfillment->book($shipmentId, 'DEMO'.$shipmentId);
        }
        $statuses = [ShipmentStatus::PickedUp, ShipmentStatus::InTransit, ...match ($stage) {
            'delivered' => [ShipmentStatus::Delivered],
            'failed_attempt' => [ShipmentStatus::OutForDelivery, ShipmentStatus::FailedAttempt],
            'returned' => [ShipmentStatus::OutForDelivery, ShipmentStatus::FailedAttempt, ShipmentStatus::Returning, ShipmentStatus::Returned],
            default => [],
        }];
        foreach ($statuses as $status) {
            $this->fulfillment->updateStatus($shipmentId, $status, "demo:{$shipmentId}:{$status->value}", 'staff',
                $status === ShipmentStatus::FailedAttempt ? 'Khách không nghe máy (demo)' : null);
        }
    }

    /** Lùi ngày đặt để báo cáo, danh sách đơn có dữ liệu nhiều ngày. */
    public function backdate(int $orderId, int $daysAgo, int $index): void
    {
        $at = now()->subDays($daysAgo)->setTime(9 + $index % 10, ($index * 17) % 60);
        $at = $at->isFuture() ? now() : $at;
        DB::table('orders')->where('id', $orderId)->update(['placed_at' => $at, 'created_at' => $at]);
    }

    /**
     * Phường đầu tiên của TP. Hồ Chí Minh (hoặc tỉnh đầu tiên) trong danh mục địa chỉ; null khi chưa có danh mục.
     *
     * @return array{province_code: string, province_name: string, ward_code: string, ward_name: string}|null
     */
    public function address(): ?array
    {
        $addresses = $this->shippingAddresses->directory();
        if ($addresses === null) {
            return null;
        }
        $provinces = $addresses->provinces();
        $province = collect($provinces)->first(fn (array $item): bool => str_contains($item['name'], 'Hồ Chí Minh')) ?? ($provinces[0] ?? null);
        $ward = $province === null ? null : ($addresses->wards($province['code'])[0] ?? null);

        return $province === null || $ward === null ? null
            : ['province_code' => $province['code'], 'province_name' => $province['name'], 'ward_code' => $ward['code'], 'ward_name' => $ward['name']];
    }
}
