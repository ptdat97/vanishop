<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\Application\StockAdjustmentService;
use Modules\Inventory\Application\StockCountService;
use Modules\Inventory\Application\StockReceiptService;
use Modules\Inventory\Contracts\IncomingStock;
use Modules\Inventory\Domain\ReductionCause;
use Modules\Inventory\Persistence\Models\Location;
use Modules\Inventory\Persistence\Models\StockReceipt;

/**
 * Nghiệp vụ kho: phiếu nhập (đã nhập, nháp, huỷ), kiểm kê (đã áp dụng có lệch, đang đếm dở ở cửa hàng), điều chỉnh hàng lỗi, tồn an
 * toàn, hàng đang về cho {@see DemoProducts::INCOMING} và một phiên đối soát sổ kho. Không nhập thêm cho SKU đang giữ số tồn minh hoạ.
 * Chạy sau đơn demo.
 */
final class InventorySeeder extends Seeder
{
    private const NOTE = '[demo] ';

    public function __construct(
        private readonly StockReceiptService $receipts,
        private readonly StockCountService $counts,
        private readonly StockAdjustmentService $adjustments,
        private readonly IncomingStock $incoming,
    ) {}

    public function run(): void
    {
        $this->seedIncoming();
        if (StockReceipt::query()->where('note', 'like', self::NOTE.'%')->exists()) {
            return;
        }
        $warehouse = Location::query()->where('status', 'active')->where('ships_online_orders', true)->where('stock_authority', Location::AUTHORITY_VANISHOP)
            ->orderByDesc('priority')->orderBy('id')->firstOrFail();

        $this->seedReceipts($warehouse);
        $this->seedCounts($warehouse, Location::query()->where('code', StoreSeeder::STORE_CODE)->firstOrFail());
        $faulty = DemoCatalog::variantIds(['VS-D04-ESP-L'])['VS-D04-ESP-L'];
        $this->adjustments->adjust($warehouse, $faulty, -1, 'Hàng lỗi đường may, chuyển về xưởng (demo)', ReductionCause::Damaged);
        $this->adjustments->setSafetyStock($warehouse, $faulty, 2);
        Artisan::call('vani:inventory:verify');
    }

    private function seedReceipts(Location $warehouse): void
    {
        $lines = fn (int $quantity, string ...$skus): array => array_fill_keys(array_values(DemoCatalog::variantIds(array_values($skus))), $quantity);

        $this->receipts->receive($this->receipts->saveDraft(null, $warehouse, 'Xưởng may Gò Vấp', self::NOTE.'Nhập bổ sung hàng bán chạy',
            $lines(20, 'VS-A02-BRK-S', 'VS-A02-BRK-M', 'VS-A02-BRK-L', DemoProducts::SINGLE_SKU)));
        $this->receipts->saveDraft(null, $warehouse, 'Xưởng may Tân Bình', self::NOTE.'Chờ xưởng giao, mẫu đang hết hàng', $lines(15, 'VS-D06-BLK-S', 'VS-D06-BLK-M', 'VS-D06-BLK-L'));
        $this->receipts->cancel($this->receipts->saveDraft(null, $warehouse, 'Xưởng may Gò Vấp', self::NOTE.'Tạo nhầm nhà cung cấp', $lines(5, 'VS-V02-CRM-S', 'VS-V02-CRM-M')));
    }

    private function seedCounts(Location $warehouse, Location $store): void
    {
        $onHand = fn (Location $location, string ...$skus): array => DB::table('stock_levels')->where('location_id', $location->id)
            ->whereIn('variant_id', DemoCatalog::variantIds(array_values($skus)))->orderBy('variant_id')->pluck('on_hand', 'variant_id')->map(fn (mixed $quantity): int => (int) $quantity)->all();

        // Kiểm kê xong: dòng đầu thiếu 1 so với sổ, các dòng còn lại khớp.
        $counted = $onHand($warehouse, 'VS-D01-BUT-S', 'VS-D01-BUT-M', 'VS-D01-BUT-L', 'VS-V01-CRM-S', 'VS-V01-CRM-M');
        $counted[array_key_first($counted)]--;
        $applied = $this->counts->start($warehouse, self::NOTE.'Kiểm kê cuối tháng — kệ A');
        $this->counts->record($applied, $counted, add: false);
        $this->counts->apply($applied);

        // Đang đếm dở ở cửa hàng: còn lệch chờ kiểm lại.
        $counted = $onHand($store, 'VS-A01-SKY-S', 'VS-A01-SKY-M', 'VS-A01-SKY-L');
        $counted[array_key_first($counted)]++;
        $this->counts->record($this->counts->start($store, self::NOTE.'Kiểm kê cửa hàng Quận 1'), $counted, add: false);
    }

    /** Ngày đã qua thì dời tiếp để bản demo chạy lại vẫn đúng. */
    private function seedIncoming(): void
    {
        $skus = array_map(fn (string $size): string => DemoProducts::INCOMING."-CRM-{$size}", ['S', 'M', 'L']);
        foreach (DemoCatalog::variantIds($skus) as $variantId) {
            $expectedOn = DB::table('incoming_stock')->where('variant_id', $variantId)->value('expected_on');
            if ($expectedOn === null || (string) $expectedOn < now()->toDateString()) {
                $this->incoming->set($variantId, 20, now()->addDays(12)->toDateString(), 'demo');
            }
        }
    }
}
