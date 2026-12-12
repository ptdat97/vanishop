<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\Application\StockAdjustmentService;
use Modules\Inventory\Application\StockCountService;
use Modules\Inventory\Application\StockReceiptService;
use Modules\Inventory\Contracts\IncomingStock;
use Modules\Inventory\Persistence\Models\Location;
use Modules\Inventory\Persistence\Models\StockReceipt;

/**
 * Nghiệp vụ kho: phiếu nhập (đã nhập, nháp, huỷ), kiểm kê (đã áp dụng có lệch, đang đếm dở), điều chỉnh hàng lỗi, tồn an
 * toàn, hàng đang về cho SKU hết hàng và một phiên đối soát sổ kho. Chỉ dùng SKU `VS-*` đã có tồn, không nhập thêm cho SKU hết
 * hàng (storefront cần mẫu "Hết hàng"). Chạy sau đơn demo.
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
        $warehouse = Location::query()->where('status', 'active')->where('ships_online_orders', true)->where('stock_authority', Location::AUTHORITY_VANISHOP)
            ->orderByDesc('priority')->orderBy('id')->first();
        if ($warehouse === null) {
            return;
        }
        $this->seedIncoming($warehouse);

        if (StockReceipt::query()->where('note', 'like', self::NOTE.'%')->exists()) {
            return;
        }
        $available = $this->levels($warehouse)->filter(fn (object $level): bool => $level->on_hand - $level->reserved >= 4)->pluck('variant_id')->map(fn (mixed $id): int => (int) $id)->values();
        if ($available->isEmpty()) {
            return;
        }
        $this->seedReceipts($warehouse, $available);
        $this->seedCounts($warehouse, $available);
        $this->adjustments->adjust($warehouse, $available->last(), -1, 'Hàng lỗi đường may, chuyển về xưởng (demo)');
        $this->adjustments->setSafetyStock($warehouse, $available->last(), 1);
        Artisan::call('vani:inventory:verify');
    }

    /** @param  Collection<int, int>  $available */
    private function seedReceipts(Location $warehouse, Collection $available): void
    {
        $lines = fn (int $offset, int $quantity): array => $available->slice($offset % $available->count(), 4)->mapWithKeys(fn (int $id): array => [$id => $quantity])->all();

        $received = $this->receipts->saveDraft(null, $warehouse, 'Xưởng may Gò Vấp', self::NOTE.'Nhập bổ sung hàng bán chạy', $lines(0, 10));
        $this->receipts->receive($received);
        $this->receipts->saveDraft(null, $warehouse, 'Xưởng may Tân Bình', self::NOTE.'Chờ xưởng giao đợt 2', $lines(4, 20));
        $cancelled = $this->receipts->saveDraft(null, $warehouse, 'Xưởng may Gò Vấp', self::NOTE.'Tạo nhầm nhà cung cấp', $lines(2, 5));
        $this->receipts->cancel($cancelled);
    }

    /** @param  Collection<int, int>  $available */
    private function seedCounts(Location $warehouse, Collection $available): void
    {
        $onHand = fn (Location $location): array => $this->levels($location)->pluck('on_hand', 'variant_id')->map(fn (mixed $quantity): int => (int) $quantity)->all();

        // Kiểm kê xong: dòng đầu thiếu 1 so với sổ, các dòng còn lại khớp.
        $warehouseStock = $onHand($warehouse);
        $counted = $available->take(5)->mapWithKeys(fn (int $id, int $index): array => [$id => $warehouseStock[$id] - ($index === 0 ? 1 : 0)])->all();
        $applied = $this->counts->start($warehouse, self::NOTE.'Kiểm kê cuối tháng — kệ A');
        $this->counts->record($applied, $counted, add: false);
        $this->counts->apply($applied);

        // Đang đếm dở ở cửa hàng: còn lệch chờ kiểm lại.
        $store = Location::query()->where('code', StoreSeeder::STORE_CODE)->first();
        $storeStock = $store === null ? [] : $onHand($store);
        if ($store !== null && $storeStock !== []) {
            $counting = $this->counts->start($store, self::NOTE.'Kiểm kê cửa hàng Quận 1');
            $this->counts->record($counting, array_map(fn (int $quantity): int => $quantity + 1, array_slice($storeStock, 0, 1, true)) + array_slice($storeStock, 1, 2, true), add: false);
        }
    }

    /** SKU hết hàng có ngày dự kiến về; ngày đã qua thì dời tiếp để bản demo chạy lại vẫn đúng. */
    private function seedIncoming(Location $warehouse): void
    {
        $soldOut = $this->levels($warehouse)->filter(fn (object $level): bool => $level->on_hand - $level->reserved <= 0)->take(6);
        foreach ($soldOut->values() as $index => $level) {
            $expectedOn = DB::table('incoming_stock')->where('variant_id', $level->variant_id)->first()?->expected_on;
            if ($expectedOn === null || (string) $expectedOn < now()->toDateString()) {
                $this->incoming->set((int) $level->variant_id, 20, now()->addDays(10 + $index * 3)->toDateString(), 'demo');
            }
        }
    }

    /** @return Collection<int, \stdClass> */
    private function levels(Location $location): Collection
    {
        return DB::table('stock_levels')->join('variants', 'variants.id', '=', 'stock_levels.variant_id')->join('products', 'products.id', '=', 'variants.product_id')
            ->where('stock_levels.location_id', $location->id)->where('products.product_code', 'like', 'VS-%')->orderBy('stock_levels.variant_id')
            ->get(['stock_levels.variant_id', 'stock_levels.on_hand', 'stock_levels.reserved']);
    }
}
