<?php

declare(strict_types=1);

namespace Modules\Pricing\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\Repository as Cache;
use Modules\Pricing\Application\ListPriceSync;
use Modules\Pricing\Application\PriceListScheduler;
use Modules\Pricing\Persistence\Models\Price;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

/**
 * Giá bán đổi theo lịch bảng giá (sale/chiến dịch bắt đầu, kết thúc, mở/đóng theo lịch tuần) mà không có sự kiện nào:
 * chạy mỗi phút, tính lại giá bán thấp nhất sang Catalog cho sản phẩm có giá trong các bảng giá vừa qua mốc kể từ lần
 * chạy trước (bộ lọc giá, bộ sưu tập tự động theo khoảng giá cập nhật theo). Không bảng giá nào qua mốc thì không làm gì. Lần chạy đầu (hoặc mất
 * cache) chỉ xét phút vừa qua — lệnh `vani:pricing:sync-list-prices` hằng ngày tự sửa lệch.
 */
final class SyncSalePricesCommand extends Command
{
    public const string LAST_RUN_KEY = 'pricing.sale_prices.last_run';

    protected $signature = 'vani:pricing:sync-sale-prices';

    protected $description = 'Tính lại giá bán thấp nhất của sản phẩm khi đã qua mốc lịch bảng giá (chạy mỗi phút)';

    public function handle(ListPriceSync $sync, PriceListScheduler $schedule, CurrentContext $context, Cache $cache): int
    {
        $now = now()->getTimestamp();
        $since = (int) $cache->get(self::LAST_RUN_KEY, $now - 60);
        $lists = $schedule->listsChangedBetween($since, $now);
        if ($lists === []) {
            $cache->forever(self::LAST_RUN_KEY, $now);
            $this->info('Không có bảng giá nào vừa qua mốc lịch.');

            return self::SUCCESS;
        }

        $variantIds = Price::query()->whereIn('price_list_id', $lists)->distinct()->pluck('variant_id')->map(fn (mixed $id): int => (int) $id)->all();
        $context->runAs(ContextScope::system('vani:pricing:sync-sale-prices'), fn () => $sync->forVariants($variantIds));
        $cache->forever(self::LAST_RUN_KEY, $now);
        $this->info('Đã tính lại giá bán cho '.count($variantIds).' biến thể của '.count($lists).' bảng giá vừa qua mốc lịch.');

        return self::SUCCESS;
    }
}
