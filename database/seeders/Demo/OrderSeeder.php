<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Contracts\OrderTransitions;
use Throwable;

/**
 * Khách + đơn hàng đi đúng luồng thật (giỏ → checkout → giữ hàng → vận đơn → giao/huỷ) ở nhiều trạng thái: đang xử lý
 * (COD tự xác nhận khi đặt), đang giao, đã giao (COD đã thu), hoàn tất, đã huỷ. Ngày đặt rải trong 20 ngày để báo cáo, "Bán chạy", "Đã bán N" có số.
 * Chỉ chạy khi chưa có đơn demo (ghi chú "[demo]").
 */
final class OrderSeeder extends Seeder
{
    private const NOTE = '[demo] Đơn mẫu';

    /** [khách, số dòng, phương thức, trạng thái, số ngày trước]. */
    private const ORDERS = [
        [0, 2, 'cod', 'delivered', 18], [1, 1, 'cod', 'delivered', 15], [2, 3, 'cod', 'delivered', 12], [3, 1, 'cod', 'delivered', 9],
        [4, 2, 'cod', 'delivered', 6], [5, 1, 'cod', 'shipping', 4], [0, 1, 'cod', 'shipping', 3], [1, 2, 'cod', 'confirmed', 2],
        [2, 1, 'manual_bank_transfer', 'pending', 1], [3, 2, 'cod', 'pending', 0], [4, 1, 'cod', 'cancelled', 5], [5, 2, 'cod', 'delivered', 2],
    ];

    public function run(DemoOrders $demo, OrderTransitions $transitions): void
    {
        if (DB::table('orders')->where('note', self::NOTE)->exists()) {
            return;
        }
        if ($demo->address() === null) {
            $this->command?->warn('Bỏ qua đơn demo: chưa có danh mục tỉnh/phường (bật plugin vani.provinces-vn).');

            return;
        }

        foreach (self::ORDERS as $index => [$customer, $lines, $payment, $stage, $daysAgo]) {
            // Đọc lại tồn trước mỗi đơn: chỉ chọn SKU còn bán được (đơn trước đã giữ / trừ hàng).
            $sellable = $demo->sellable();
            if ($sellable === []) {
                $this->command?->warn('Dừng tạo đơn demo: hết SKU còn hàng ở kho giao online.');

                break;
            }
            try {
                $variantIds = array_values(array_unique(array_map(fn (int $line): int => $sellable[($index * 3 + $line * 7) % count($sellable)], range(0, $lines - 1))));
                $orderId = $demo->place($customer, $variantIds, "demo-order-{$index}", self::NOTE, $payment);
                if ($orderId === null) {
                    continue;
                }
                $demo->advance($orderId, $stage);
                // Đơn đã giao lâu (quá hạn đổi trả) → hoàn tất.
                if ($stage === 'delivered' && $daysAgo >= 9 && $transitions->can($orderId, OrderStatus::Completed)) {
                    $transitions->transition($orderId, OrderStatus::Completed, 'Hoàn tất (demo)', 'staff');
                }
                $demo->backdate($orderId, $daysAgo, $index);
            } catch (Throwable $exception) {
                $this->command?->warn("Đơn demo #{$index} bỏ qua: {$exception->getMessage()}");
            }
        }
    }
}
