<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Lịch sử bán 45 ngày, theo thứ tự thời gian: đơn lẻ, đơn nhiều món, đơn có set; COD và chuyển khoản; đơn cũ đã hoàn tất, đơn mới
 * đang giao, xen đơn huỷ và đơn hoàn về. Báo cáo, "Bán chạy", "Đã bán N", hồ sơ khách, điểm thưởng và hoá đơn lấy số từ đây.
 * Chỉ chạy khi chưa có đơn demo (ghi chú "[demo] Đơn mẫu").
 */
final class OrderSeeder extends Seeder
{
    public const NOTE = '[demo] Đơn mẫu';

    /** Giỏ xoay vòng; mẫu đứng nhiều lần là mẫu bán chạy. Không dùng SKU đang giữ số tồn minh hoạ (DemoProducts). */
    private const BASKETS = [
        ['VS-A02-BRK-M' => 1], ['VS-S01-M' => 1], ['VS-A06-STR-S' => 1, 'VS-V03-WHT-S' => 1], ['VS-D03-FLR-M' => 1], ['VS-S04-S' => 1, 'VS-K01' => 1],
        ['VS-A01-SKY-M' => 1, 'VS-Q01-CRM-M' => 1], ['VS-S02-M' => 1], ['VS-A04-NUD-L' => 1], ['VS-A02-BRK-S' => 1, 'VS-K01' => 2], ['VS-S05-M' => 1],
        ['VS-D03-FLR-S' => 1, 'VS-K01' => 1], ['VS-V02-CRM-M' => 1, 'VS-A05-CRM-M' => 1], ['VS-S01-S' => 1], ['VS-A02-BRK-L' => 2], ['VS-V01-CRM-M' => 1], ['VS-S03-M' => 1, 'VS-K01' => 1],
    ];

    /** Số ngày trước => trạng thái, khi khác mặc định (≥ 12 ngày: hoàn tất, còn lại: đã giao). */
    private const STAGES = [40 => 'cancelled', 33 => 'returned', 27 => 'cancelled', 16 => 'cancelled', 4 => 'shipping', 3 => 'shipping', 2 => 'shipping', 1 => 'confirmed'];

    public function run(DemoOrders $demo): void
    {
        if (DB::table('orders')->where('note', self::NOTE)->exists()) {
            return;
        }
        if ($demo->address() === null) {
            $this->command?->warn('Bỏ qua đơn demo: chưa có danh mục tỉnh/phường (bật plugin vani.provinces-vn).');

            return;
        }

        foreach ($this->schedule() as $index => [$daysAgo, $hour, $stage]) {
            $orderId = $demo->place($index % 10, self::BASKETS[$index % count(self::BASKETS)], "demo-order-{$index}", self::NOTE,
                DemoClock::daysAgo($daysAgo, $hour, $index * 17 % 60), $index % 4 === 1 && $stage !== 'cancelled' ? DemoOrders::BANK_TRANSFER : 'cod');
            $demo->advance($orderId, $stage);
        }
    }

    /**
     * Cứ bốn ngày có ba ngày có đơn; cuối tuần thêm một đơn buổi tối.
     *
     * @return list<array{int, int, string}> [số ngày trước, giờ, trạng thái]
     */
    private function schedule(): array
    {
        $rows = [];
        for ($daysAgo = 44; $daysAgo >= 1; $daysAgo--) {
            $default = $daysAgo >= 12 ? 'completed' : 'delivered';
            if ($daysAgo % 4 !== 0 || isset(self::STAGES[$daysAgo])) {
                $rows[] = [$daysAgo, 9 + $daysAgo % 9, self::STAGES[$daysAgo] ?? $default];
            }
            if ($daysAgo > 4 && DemoClock::daysAgo($daysAgo, 12)->isWeekend()) {
                $rows[] = [$daysAgo, 20, $default];
            }
        }

        return $rows;
    }
}
