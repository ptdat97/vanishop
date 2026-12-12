<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Persistence\Models\Variant;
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
use Throwable;

/**
 * Việc hằng ngày của nhân viên sau khi có đơn: đổi trả đủ trạng thái (chờ duyệt, đang gửi về, đã hoàn tiền, chờ chuyển trả tiền,
 * từ chối, đổi size ra đơn thay thế), đơn dùng mã giảm giá, huỷ bớt món, tách hai kiện, giao không được, hãng hoàn hàng; phân
 * công, nhãn, ghi chú nội bộ; sao kê COD có dòng khớp và dòng lệch. Mọi bước đi qua service thật; chỉ chạy khi chưa có đơn ghi chú
 * "[demo] Đơn sau bán". Một tình huống lỗi không chặn các tình huống khác.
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

        // Đổi trả. [khách, trạng thái giao, số ngày trước, xử lý].
        $this->scenario('trả hàng chờ duyệt', 3, 'delivered', 4, function (int $orderId): void {
            $this->requestReturn($orderId, 'wrong_size', 'Áo hơi rộng vai, em muốn trả lại.');
        });
        $this->scenario('trả hàng đang gửi về', 0, 'delivered', 6, function (int $orderId): void {
            $return = $this->requestReturn($orderId, 'not_as_described', 'Màu ngoài đậm hơn ảnh.');
            $this->returns->transition($return->id, ReturnStatus::Approved, 'Đồng ý trả, khách gửi qua bưu cục.', 'staff');
            $this->returns->markShipped($orderId, $return->public_id, 'DEMO-TRA-01', 'customer');
        });
        $this->scenario('trả hàng đã hoàn tiền', 1, 'delivered', 8, function (int $orderId): void {
            $this->resolveReturn($orderId, 'defective', 'Bung chỉ ở lai áo.', 'damaged');
            foreach ($this->pendingRefunds($orderId) as $refundId) {
                $this->refunds->completeManualRefund($refundId, 'Đã chuyển khoản trả khách (demo)');
            }
        });
        $this->scenario('trả hàng chờ chuyển tiền', 5, 'delivered', 5, fn (int $orderId) => $this->resolveReturn($orderId, 'changed_mind', null, 'sellable'));
        $this->scenario('từ chối trả hàng', 4, 'delivered', 7, function (int $orderId): void {
            $return = $this->requestReturn($orderId, 'other', 'Mặc rồi mới thấy không hợp.');
            $this->returns->transition($return->id, ReturnStatus::Rejected, 'Sản phẩm đã qua sử dụng, không còn tem mác.', 'staff');
        });
        $this->scenario('đổi size', 1, 'delivered', 3, $this->exchangeSize(...), sibling: true);

        // Xử lý đơn và giao hàng.
        $this->scenario('đơn dùng mã giảm giá', 5, 'confirmed', 1, function (int $orderId): void {
            $this->commands->addNote($orderId, 'Khách nhờ gói quà, kèm thiệp sinh nhật.');
        }, lines: 2, vouchers: ['CHAO10'], labels: ['Gói quà', 'Ưu tiên']);
        $this->scenario('huỷ bớt một món', 2, 'confirmed', 1, function (int $orderId): void {
            $lines = $this->orders->lines($orderId);
            if (count($lines) > 1) {
                $this->commands->cancelLines($orderId, [$lines[1]->id => 1], 'Khách bớt một món qua điện thoại (demo)', (int) Order::query()->whereKey($orderId)->value('lock_version'));
            }
        }, lines: 2, labels: ['Đã gọi khách']);
        $this->scenario('giao hai kiện', 3, 'confirmed', 2, $this->splitShipment(...), lines: 2, labels: ['Giao nhiều kiện']);
        $this->scenario('giao không được', 4, 'failed_attempt', 3, function (int $orderId): void {
            $this->commands->addNote($orderId, 'Khách hẹn giao lại sau 18h.');
        }, labels: ['Giao lại']);
        $this->scenario('hãng hoàn hàng', 2, 'returned', 9, null, labels: ['Hoàn hàng']);

        $this->importCodStatement();
    }

    /**
     * @param  (Closure(int): mixed)|null  $handle
     * @param  list<string>  $vouchers
     * @param  list<string>  $labels
     * @param  bool  $sibling  chỉ chọn SKU còn size khác cùng sản phẩm để đổi
     */
    private function scenario(string $name, int $customer, string $stage, int $daysAgo, ?Closure $handle, int $lines = 1, array $vouchers = [], array $labels = [], bool $sibling = false): void
    {
        $index = $this->index++;
        $sellable = $this->demo->sellable(2);
        if ($sibling) {
            $sellable = array_values(array_filter($sellable, fn (int $id): bool => $this->siblingOf($id, $sellable) !== null));
        }
        if ($sellable === []) {
            $this->command?->warn("Bỏ qua tình huống \"{$name}\": không còn SKU phù hợp.");

            return;
        }
        try {
            $variantIds = array_values(array_unique(array_map(fn (int $line): int => $sellable[($index * 5 + $line) % count($sellable)], range(0, $lines - 1))));
            $orderId = $this->demo->place($customer, $variantIds, "demo-after-sales-{$index}", self::NOTE, vouchers: $vouchers);
            if ($orderId === null) {
                return;
            }
            $this->demo->advance($orderId, $stage);
            if ($handle !== null) {
                $handle($orderId);
            }
            if ($labels !== []) {
                $assignee = StaffUser::query()->where('email', StaffSeeder::ORDER_OPS)->where('status', StaffUser::STATUS_ACTIVE)->value('id');
                $this->work->apply([$orderId], [...($assignee === null ? [] : ['assignee_id' => (int) $assignee]), 'add_labels' => $labels]);
            }
            $this->demo->backdate($orderId, $daysAgo, $index);
        } catch (Throwable $exception) {
            $this->command?->warn("Tình huống \"{$name}\" bỏ qua: {$exception->getMessage()}");
        }
    }

    /** @param  array<int, int>  $exchanges  order_line_id => variant_id */
    private function requestReturn(int $orderId, string $reason, ?string $note, array $exchanges = []): ReturnRequest
    {
        $lines = [$this->orders->lines($orderId)[0]->id => 1];
        $this->returns->request($orderId, $lines, $reason, $note, 'customer', $exchanges);

        return ReturnRequest::query()->where('order_id', $orderId)->latest('id')->firstOrFail();
    }

    /** Duyệt → nhận hàng → hoàn tất. */
    private function resolveReturn(int $orderId, string $reason, ?string $note, string $condition, array $exchanges = []): void
    {
        $return = $this->requestReturn($orderId, $reason, $note, $exchanges);
        $this->returns->transition($return->id, ReturnStatus::Approved, null, 'staff');
        $this->returns->receive($return->id, $return->lines()->pluck('id')->mapWithKeys(fn (mixed $id): array => [(int) $id => $condition])->all(), 'Đã kiểm hàng (demo)');
        $this->returns->resolve($return->id, null, 'Hoàn tất (demo)');
    }

    private function exchangeSize(int $orderId): void
    {
        $line = $this->orders->lines($orderId)[0];
        $sibling = $this->siblingOf($line->variantId, $this->demo->sellable());
        if ($sibling !== null) {
            $this->resolveReturn($orderId, 'wrong_size', 'Đổi sang size khác giúp em.', 'sellable', [$line->id => $sibling]);
        }
    }

    /** @param  list<int>  $sellable */
    private function siblingOf(int $variantId, array $sellable): ?int
    {
        $id = Variant::query()->whereIn('id', $sellable)->whereKeyNot($variantId)
            ->where('product_id', Variant::query()->whereKey($variantId)->value('product_id'))->orderBy('id')->value('id');

        return $id === null ? null : (int) $id;
    }

    /** Kiện đầu đã giao, kiện tách ra còn trên đường. */
    private function splitShipment(int $orderId): void
    {
        $shipment = Shipment::query()->where('order_id', $orderId)->latest('id')->first();
        $line = $shipment === null ? null : ShipmentLine::query()->where('shipment_id', $shipment->id)->latest('id')->first();
        if ($shipment === null || $line === null || ShipmentLine::query()->where('shipment_id', $shipment->id)->count() < 2) {
            return;
        }
        $second = $this->fulfillment->split($shipment->id, [$line->order_line_id => $line->quantity]);
        $this->demo->ship($shipment->id, 'delivered');
        $this->demo->ship($second, 'shipping');
    }

    /** @return list<int> */
    private function pendingRefunds(int $orderId): array
    {
        return DB::table('refunds')->join('payments', 'payments.id', '=', 'refunds.payment_id')->where('payments.order_id', $orderId)
            ->where('refunds.status', '!=', 'completed')->pluck('refunds.id')->map(fn (mixed $id): int => (int) $id)->values()->all();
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
