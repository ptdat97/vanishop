<?php

declare(strict_types=1);

namespace Modules\Pricing\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\Repository as Cache;
use Modules\Pricing\Application\ListPriceSync;
use Modules\Pricing\Contracts\PriceListSchedule;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

/**
 * Giá bán đổi theo lịch bảng giá (sale/chiến dịch bắt đầu, kết thúc, mở/đóng theo lịch tuần) mà không có sự kiện nào:
 * chạy mỗi phút, nếu đã qua một mốc lịch kể từ lần chạy trước thì tính lại giá bán thấp nhất của mọi sản phẩm sang
 * Catalog (bộ sưu tập tự động theo khoảng giá cập nhật theo). Không qua mốc nào thì không làm gì. Lần chạy đầu (hoặc mất
 * cache) chỉ xét phút vừa qua — lệnh `vani:pricing:sync-list-prices` hằng ngày tự sửa lệch.
 */
final class SyncSalePricesCommand extends Command
{
    public const string LAST_RUN_KEY = 'pricing.sale_prices.last_run';

    protected $signature = 'vani:pricing:sync-sale-prices';

    protected $description = 'Tính lại giá bán thấp nhất của sản phẩm khi đã qua mốc lịch bảng giá (chạy mỗi phút)';

    public function handle(ListPriceSync $sync, PriceListSchedule $schedule, CurrentContext $context, Cache $cache): int
    {
        $now = now()->getTimestamp();
        $since = (int) $cache->get(self::LAST_RUN_KEY, $now - 60);
        $boundary = $schedule->nextChangeAfter($since);
        if ($boundary === null || $boundary > $now) {
            $cache->forever(self::LAST_RUN_KEY, $now);
            $this->info('Không có mốc lịch giá nào vừa qua.');

            return self::SUCCESS;
        }

        $context->runAs(ContextScope::system('vani:pricing:sync-sale-prices'), fn (): int => $sync->all());
        $cache->forever(self::LAST_RUN_KEY, $now);
        $this->info('Đã tính lại giá bán sau mốc lịch giá.');

        return self::SUCCESS;
    }
}
