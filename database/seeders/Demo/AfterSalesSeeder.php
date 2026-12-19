<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Checkout\Application\AdminOrders;
use Modules\Fulfillment\Application\CodStatement;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Fulfillment\Persistence\Models\ShipmentLine;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Ordering\Application\OrderCommands;
use Modules\Ordering\Application\OrderWork;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Payment\Application\RefundService;
use Modules\Returns\Application\ReturnService;
use Modules\Returns\Domain\ReturnStatus;
use Modules\Returns\Persistence\Models\ReturnRequest;

/**
 * Việc hằng ngày của nhân viên sau khi có đơn: đổi trả đủ trạng thái (chờ duyệt, đang gửi về, đã hoàn tiền, chờ chuyển trả tiền,
 * từ chối, đổi size ra đơn thay thế, set trả hỏng một món), đơn dùng mã giảm giá, huỷ bớt món, đổi size trước khi gửi, tách hai kiện,
 * giao không được, hãng hoàn hàng, đơn tạo hộ qua điện thoại; phân công, nhãn, ghi chú nội bộ; sao kê COD có dòng khớp và dòng lệch.
 * Mọi bước đi qua service thật; chỉ chạy khi chưa có đơn ghi chú "[demo] Đơn sau bán".
 */
final class AfterSalesSeeder extends Seeder
{
    public const NOTE = '[demo] Đơn sau bán';

    private int $index = 0;

    public function __construct(
        private readonly DemoOrders $demo,
        private readonly OrderReader $orders,
        private readonly OrderCommands $commands,
        private readonly OrderWork $work,
        private readonly AdminOrders $adminOrders,
        private readonly FulfillmentService $fulfillment,
        private readonly ReturnService $returns,
        private readonly RefundService $refunds,
        private readonly CodStatement $codStatement,
    ) {}

    public function run(): void
    {
        if ($this->demo->address() === null || DB::table('orders')->where('note', self::NOTE)->exists()) {
            return;
        }

        // Đổi trả: khách, giỏ, trạng thái giao, số ngày trước, xử lý. Yêu cầu trả ghi 3 ngày sau khi đặt.
        $this->scenario(3, ['VS-A01-SKY-L' => 1], 'delivered', 4, function (int $orderId): void {
            $this->requestReturn($orderId, 'wrong_size', 'Áo hơi rộng vai, em muốn trả lại.');
        });
        $this->scenario(0, ['VS-D03-FLR-L' => 1], 'delivered', 6, function (int $orderId): void {
            $return = $this->requestReturn($orderId, 'not_as_described', 'Màu ngoài đậm hơn ảnh.');
            $this->returns->transition($return->id, ReturnStatus::Approved, 'Đồng ý trả, khách gửi qua bưu cục.', 'staff');
            $this->returns->markShipped($orderId, $return->public_id, 'DEMO-TRA-01', 'customer');
        });
        $this->scenario(1, ['VS-A04-NUD-M' => 1], 'delivered', 8, function (int $orderId): void {
            $this->resolveReturn($orderId, 'defective', 'Bung chỉ ở lai áo.', 'damaged');
            $this->payRefunds($orderId);
        });
        $this->scenario(5, ['VS-V02-CRM-S' => 1], 'delivered', 5, fn (int $orderId) => $this->resolveReturn($orderId, 'changed_mind', null, 'sellable'));
        $this->scenario(4, ['VS-A05-CRM-S' => 1], 'delivered', 7, function (int $orderId): void {
            $return = $this->requestReturn($orderId, 'other', 'Mặc rồi mới thấy không hợp.');
            $this->returns->transition($return->id, ReturnStatus::Rejected, 'Sản phẩm đã qua sử dụng, không còn tem mác.', 'staff');
        });
        $this->scenario(1, ['VS-V01-CRM-S' => 1], 'delivered', 4, function (int $orderId): void {
            $line = $this->orders->lines($orderId)[0];
            $this->resolveReturn($orderId, 'wrong_size', 'Đổi sang size M giúp em.', 'sellable', [$line->id => DemoCatalog::variantIds(['VS-V01-CRM-M'])['VS-V01-CRM-M']]);
        });
        // Set trả nguyên bộ: khăn hỏng, hai món còn lại nhập kho bán tiếp.
        $this->scenario(6, ['VS-S01-L' => 1], 'delivered', 9, function (int $orderId): void {
            $this->resolveReturn($orderId, 'defective', 'Khăn trong set bị rút sợi.', 'partial', damaged: DemoCatalog::variantIds([DemoProducts::SINGLE_SKU]));
            $this->payRefunds($orderId);
        }, labels: ['Set']);

        // Xử lý đơn và giao hàng.
        $this->scenario(5, ['VS-D04-ESP-M' => 1, 'VS-K01' => 1], 'confirmed', 1, function (int $orderId): void {
            $this->commands->addNote($orderId, 'Khách nhờ gói quà, kèm thiệp sinh nhật.');
        }, vouchers: ['CHAO10'], labels: ['Gói quà', 'Ưu tiên']);
        $this->scenario(2, ['VS-A02-BRK-M' => 1, 'VS-Q01-CRM-M' => 1], 'confirmed', 1, function (int $orderId): void {
            $this->commands->cancelLines($orderId, [$this->orders->lines($orderId)[1]->id => 1], 'Khách bớt một món qua điện thoại (demo)', $this->lockVersion($orderId));
        }, labels: ['Đã gọi khách']);
        $this->scenario(8, ['VS-A01-SKY-S' => 1], 'confirmed', 1, function (int $orderId): void {
            $this->commands->changeLineVariant($orderId, $this->orders->lines($orderId)[0]->id, DemoCatalog::variantIds(['VS-A01-SKY-M'])['VS-A01-SKY-M'], 1, 'Khách gọi đổi sang size M (demo)', $this->lockVersion($orderId));
        }, labels: ['Đã gọi khách']);
        $this->scenario(3, ['VS-V03-WHT-M' => 1, 'VS-A06-STR-M' => 1], 'confirmed', 3, $this->splitShipment(...), labels: ['Giao nhiều kiện']);
        $this->scenario(4, ['VS-A02-BRK-S' => 1], 'failed_attempt', 3, function (int $orderId): void {
            $this->commands->addNote($orderId, 'Khách hẹn giao lại sau 18h.');
        }, labels: ['Giao lại']);
        $this->scenario(7, ['VS-V01-CRM-L' => 1], 'returned', 9, null, labels: ['Hoàn hàng']);

        $this->phoneOrder();
        $this->importCodStatement();
    }

    /**
     * @param  array<string, int>  $items  SKU => số lượng
     * @param  (Closure(int): mixed)|null  $handle
     * @param  list<string>  $vouchers
     * @param  list<string>  $labels
     */
    private function scenario(int $customer, array $items, string $stage, int $daysAgo, ?Closure $handle, array $vouchers = [], array $labels = []): void
    {
        $index = $this->index++;
        $orderId = $this->demo->place($customer, $items, "demo-after-sales-{$index}", self::NOTE, DemoClock::daysAgo($daysAgo, 9 + $index % 8, $index * 13 % 60), vouchers: $vouchers);
        $this->demo->advance($orderId, $stage);
        DemoClock::at($this->demo->placedAt($orderId)->addDays(3), function () use ($orderId, $handle, $labels): void {
            if ($handle !== null) {
                $handle($orderId);
            }
            if ($labels !== []) {
                $this->assign($orderId, $labels);
            }
        });
    }

    /** @param  list<string>  $labels */
    private function assign(int $orderId, array $labels): void
    {
        $assignee = StaffUser::query()->where('email', StaffSeeder::ORDER_OPS)->where('status', StaffUser::STATUS_ACTIVE)->value('id');
        $this->work->apply([$orderId], [...($assignee === null ? [] : ['assignee_id' => (int) $assignee]), 'add_labels' => $labels]);
    }

    private function lockVersion(int $orderId): int
    {
        return (int) Order::query()->whereKey($orderId)->value('lock_version');
    }

    /** @param  array<int, int>  $exchanges  order_line_id => variant_id */
    private function requestReturn(int $orderId, string $reason, ?string $note, array $exchanges = []): ReturnRequest
    {
        $this->returns->request($orderId, [$this->orders->lines($orderId)[0]->id => 1], $reason, $note, 'customer', $exchanges);

        return ReturnRequest::query()->where('order_id', $orderId)->latest('id')->firstOrFail();
    }

    /**
     * Duyệt → nhận hàng → hoàn tất.
     *
     * @param  array<int, int>  $exchanges  order_line_id => variant_id
     * @param  array<string, int>  $damaged  SKU => id món hỏng trong set, mỗi món một cái
     */
    private function resolveReturn(int $orderId, string $reason, ?string $note, string $condition, array $exchanges = [], array $damaged = []): void
    {
        $return = $this->requestReturn($orderId, $reason, $note, $exchanges);
        $this->returns->transition($return->id, ReturnStatus::Approved, null, 'staff');
        $lineId = (int) $return->lines()->value('id');
        $this->returns->receive($return->id, [$lineId => $condition], 'Đã kiểm hàng (demo)', damaged: $damaged === [] ? [] : [$lineId => array_fill_keys(array_values($damaged), 1)]);
        $this->returns->resolve($return->id, null, 'Hoàn tất (demo)');
    }

    /** Kiện đầu đã giao, kiện tách ra còn trên đường. */
    private function splitShipment(int $orderId): void
    {
        $shipment = Shipment::query()->where('order_id', $orderId)->latest('id')->firstOrFail();
        $line = ShipmentLine::query()->where('shipment_id', $shipment->id)->latest('id')->firstOrFail();
        $second = $this->fulfillment->split($shipment->id, [$line->order_line_id => $line->quantity]);
        $this->demo->ship($shipment->id, 'delivered');
        $this->demo->ship($second, 'shipping');
    }

    private function payRefunds(int $orderId): void
    {
        $ids = DB::table('refunds')->join('payments', 'payments.id', '=', 'refunds.payment_id')->where('payments.order_id', $orderId)
            ->where('refunds.status', '!=', 'completed')->pluck('refunds.id');
        foreach ($ids as $refundId) {
            $this->refunds->completeManualRefund((int) $refundId, 'Đã chuyển khoản trả khách (demo)');
        }
    }

    /** Khách gọi điện đặt hàng, nhân viên tạo đơn trong Admin (nguồn đơn `admin`). */
    private function phoneOrder(): void
    {
        DemoClock::at(DemoClock::daysAgo(1, 15, 20), function (): void {
            $customer = 9;
            $contact = DemoOrders::contact($customer);
            $address = [...(array) $this->demo->address(), 'street_line' => DemoOrders::CUSTOMERS[$customer][3]];
            $cart = $this->adminOrders->syncCart(null, [DemoCatalog::variantIds(['VS-S04-M'])['VS-S04-M'] => 1]);
            $quote = $this->adminOrders->quote($cart, $contact, $address, 'standard', 'cod', self::NOTE);
            $orderId = $this->adminOrders->place($cart, $contact, $address, 'standard', 'cod', self::NOTE, $quote->totals->grandTotal->amount, 'demo-phone-order');
            $this->commands->addNote($orderId, 'Khách gọi hotline, nhờ tư vấn size trước khi đặt.');
            $this->assign($orderId, ['Đơn điện thoại']);
        });
    }

    /** Sao kê hãng: ba vận đơn khớp tiền kèm phí, một vận đơn thiếu 20.000 ₫, một mã cửa hàng không có. */
    private function importCodStatement(): void
    {
        $shipments = Shipment::query()->where('status', 'delivered')->where('cod_amount', '>', 0)->where('tracking_number', 'like', 'DEMO%')->orderBy('id')->limit(4)->get();
        if ($shipments->isEmpty()) {
            return;
        }
        $rows = [['Mã vận đơn', 'Tiền thu hộ', 'Phí']];
        foreach ($shipments as $position => $shipment) {
            $rows[] = [(string) $shipment->tracking_number, (string) ($shipment->cod_amount - ($position === 3 ? 20_000 : 0)), '22000'];
        }
        $rows[] = ['DEMO-KHONG-RO-DON', '350000', '22000'];
        $token = $this->codStatement->preview($rows, 'sao-ke-cod-demo.csv')['token'];
        if ($token !== null) {
            $this->codStatement->apply($token);
        }
    }
}
