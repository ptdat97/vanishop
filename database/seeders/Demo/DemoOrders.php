<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Cart\Contracts\Carts;
use Modules\Cart\Contracts\Data\CartKey;
use Modules\Checkout\Contracts\Checkout;
use Modules\Checkout\Contracts\Data\CheckoutRequest;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Ordering\Application\OrderCommands;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Contracts\OrderTransitions;
use Modules\Payment\Contracts\Payments;
use Modules\Shared\Contracts\ShippingAddresses;
use RuntimeException;

/**
 * Đặt đơn demo qua đúng luồng thật (giỏ → checkout → giữ hàng) và đưa đơn tới trạng thái cần minh hoạ, mỗi bước ở đúng thời điểm
 * của nó ({@see DemoClock}): xác nhận sau 2 giờ, gửi sau 4 giờ, giao sau 2 ngày, hoàn tất sau 10 ngày.
 */
final class DemoOrders
{
    /** [họ tên, SĐT, email, địa chỉ]. Khách 10 nằm trong danh sách đen COD. */
    public const CUSTOMERS = [
        ['Nguyễn Thị Lan', '0912345678', self::LAN, '12 Lê Lợi'],
        ['Trần Minh Anh', '0987654321', 'minhanh@example.com', '45 Nguyễn Huệ'],
        ['Lê Hoàng Mai', '0903111222', null, '8 Pasteur'],
        ['Phạm Thu Hà', '0938555666', 'thuha@example.com', '120 Võ Văn Tần'],
        ['Đỗ Ngọc Linh', '0977123123', null, '3 Hai Bà Trưng'],
        ['Vũ Khánh Vy', '0966888999', 'khanhvy@example.com', '27 Điện Biên Phủ'],
        ['Bùi Thanh Trúc', '0909222333', 'thanhtruc@example.com', '61 Cách Mạng Tháng Tám'],
        ['Hoàng Yến Nhi', '0933444555', null, '204 Nguyễn Trãi'],
        ['Đặng Bảo Châu', '0918777666', 'baochau@example.com', '15 Trần Hưng Đạo'],
        ['Ngô Phương Thảo', '0971222111', null, '88 Lý Tự Trọng'],
        ['Khách hay bom hàng', StoreSeeder::BLACKLISTED_PHONE, null, '1 Đinh Tiên Hoàng'],
    ];

    public const LAN = 'lan.nguyen@example.com';

    public const BANK_TRANSFER = 'manual_bank_transfer';

    public function __construct(
        private readonly Carts $carts,
        private readonly Checkout $checkout,
        private readonly ShippingAddresses $shippingAddresses,
        private readonly OrderReader $orders,
        private readonly OrderCommands $commands,
        private readonly FulfillmentService $fulfillment,
        private readonly Payments $payments,
        private readonly OrderTransitions $transitions,
    ) {}

    /**
     * @param  array<string, int>  $items  SKU => số lượng (SKU của set cũng được)
     * @param  list<string>  $vouchers
     * @param  array<string, array<string, scalar|null>>  $extra  trường plugin thu ở checkout
     */
    public function place(int $customer, array $items, string $key, string $note, Carbon $at, string $payment = 'cod', array $vouchers = [], array $extra = []): int
    {
        return DemoClock::at($at, function () use ($customer, $items, $key, $note, $payment, $vouchers, $extra): int {
            $cart = $this->carts->create('VND')->key;
            foreach (DemoCatalog::variantIds(array_keys($items)) as $sku => $variantId) {
                $this->carts->addLine($cart, $variantId, $items[$sku]);
            }

            return $this->checkout($cart, $customer, $key, $note, $payment, $vouchers, $extra);
        });
    }

    /**
     * @param  list<string>|null  $vouchers
     * @param  array<string, array<string, scalar|null>>  $extra
     */
    private function checkout(CartKey $cart, int $customer, string $key, string $note, string $payment, ?array $vouchers, array $extra): int
    {
        [, , , $street] = self::CUSTOMERS[$customer];
        $result = $this->checkout->placeOrder(new CheckoutRequest(
            cart: $cart, contact: self::contact($customer), shippingAddress: [...(array) $this->address(), 'street_line' => $street],
            shippingMethod: 'standard', paymentMethod: $payment, voucherCodes: $vouchers, note: $note, expectedTotal: null, extra: $extra,
        ), $key);

        return $this->orders->findByNumber((string) ($result->body['number'] ?? ''))->id
            ?? throw new RuntimeException('Không đặt được đơn demo: '.json_encode($result->body, JSON_UNESCAPED_UNICODE));
    }

    /** @return array{full_name: string, phone: string, email: string|null} */
    public static function contact(int $customer): array
    {
        [$name, $phone, $email] = self::CUSTOMERS[$customer];

        return ['full_name' => $name, 'phone' => $phone, 'email' => $email];
    }

    /** pending | cancelled | confirmed | shipping | failed_attempt | returned | delivered | completed. */
    public function advance(int $orderId, string $stage): void
    {
        $placed = $this->placedAt($orderId);
        if ($stage === 'cancelled') {
            DemoClock::at($placed->copy()->addHour(), fn () => $this->commands->cancel($orderId, 'Khách đổi ý (demo)', 'staff'));
        }
        if (in_array($stage, ['pending', 'cancelled'], true)) {
            return;
        }
        DemoClock::at($placed->copy()->addHours(2), function () use ($orderId): void {
            $payment = $this->payments->latestForOrder($orderId);
            $paymentId = $payment === null || $payment->gatewayCode !== self::BANK_TRANSFER || $payment->status !== 'pending' ? null : $this->payments->paymentId($payment->publicId);
            if ($paymentId !== null) {
                $this->payments->confirmManually($paymentId, 'Đã thấy tiền vào tài khoản (demo)');
            }
            // Đơn có thể đã được xác nhận tự động (đã nhận tiền).
            if ($this->transitions->can($orderId, OrderStatus::Confirmed)) {
                $this->commands->confirm($orderId, 'Đã gọi khách xác nhận (demo)');
            }
        });
        $shipmentId = $stage === 'confirmed' ? null : Shipment::query()->where('order_id', $orderId)->where('status', '!=', 'cancelled')->latest('id')->value('id');
        if ($shipmentId !== null) {
            $this->ship((int) $shipmentId, $stage);
        }
        if ($stage === 'completed') {
            DemoClock::at($placed->copy()->addDays(10), fn () => $this->commands->complete($orderId, 'Quá hạn đổi trả (demo)'));
        }
    }

    /** Đặt mã vận đơn rồi chạy các mốc giao hàng tới `$stage`. */
    public function ship(int $shipmentId, string $stage): void
    {
        $shipment = Shipment::query()->findOrFail($shipmentId);
        $placed = $this->placedAt($shipment->order_id);
        if ($shipment->tracking_number === null) {
            DemoClock::at($placed->copy()->addHours(4), fn () => $this->fulfillment->book($shipmentId, 'DEMO'.str_pad((string) $shipmentId, 5, '0', STR_PAD_LEFT)));
        }
        $failed = [[ShipmentStatus::OutForDelivery, 48], [ShipmentStatus::FailedAttempt, 52]];
        $steps = [[ShipmentStatus::PickedUp, 8], [ShipmentStatus::InTransit, 20], ...match ($stage) {
            'delivered', 'completed' => [[ShipmentStatus::OutForDelivery, 48], [ShipmentStatus::Delivered, 52]],
            'failed_attempt' => $failed,
            'returned' => [...$failed, [ShipmentStatus::Returning, 96], [ShipmentStatus::Returned, 144]],
            default => [],
        }];
        foreach ($steps as [$status, $hours]) {
            DemoClock::at($placed->copy()->addHours($hours), fn () => $this->fulfillment->updateStatus($shipmentId, $status, "demo:{$shipmentId}:{$status->value}", 'staff',
                $status === ShipmentStatus::FailedAttempt ? 'Khách không nghe máy (demo)' : null));
        }
    }

    public function placedAt(int $orderId): Carbon
    {
        return Carbon::parse((string) DB::table('orders')->where('id', $orderId)->value('placed_at'), 'UTC');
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
