<?php

declare(strict_types=1);

namespace Plugin\SizeChart\Database;

use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\Contracts\DemoStore;
use Modules\Shared\Support\StoreLocale;
use Plugin\SizeChart\Infrastructure\SizeCharts;
use Plugin\SizeChart\Persistence\SizeChart;

/** Bảng size nữ mặc định kèm gợi ý size theo chiều cao, cân nặng; chỉ tạo khi cửa hàng chưa có bảng nào. */
final class SizeChartDemoContent implements DemoContent
{
    public function __construct(private readonly SizeCharts $charts) {}

    public function seed(DemoStore $store): void
    {
        if (SizeChart::query()->exists()) {
            return;
        }
        $this->charts->save([
            'names' => [StoreLocale::default() => 'Bảng size nữ Vani Studio'], 'base_unit' => 'cm', 'display_unit' => null,
            'blocks' => [
                ['type' => 'table', 'rows' => [['Size', 'Ngực', 'Eo', 'Mông', 'Chiều cao'], ['S', '80–84', '62–66', '86–90', '150–158'], ['M', '84–88', '66–70', '90–94', '155–163'], ['L', '88–92', '70–74', '94–98', '160–168']]],
                ['type' => 'text', 'markdown' => 'Đo sát người, thước dây không siết. **Giữa hai size, chọn size lớn hơn** với dáng ôm.'],
            ],
            'advisor_enabled' => true, 'advisor_rules' => [
                ['size' => 'S', 'height_min' => 148, 'height_max' => 158, 'weight_min' => 40, 'weight_max' => 48, 'note' => ''],
                ['size' => 'M', 'height_min' => 155, 'height_max' => 165, 'weight_min' => 47, 'weight_max' => 55, 'note' => ''],
                ['size' => 'L', 'height_min' => 160, 'height_max' => 172, 'weight_min' => 54, 'weight_max' => 63, 'note' => ''],
            ],
            'is_default' => true, 'active' => true,
        ]);
    }

    public function links(): array
    {
        return [];
    }

    public function homeBlocks(DemoStore $store): array
    {
        return [];
    }
}
