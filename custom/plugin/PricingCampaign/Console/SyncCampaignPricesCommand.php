<?php

declare(strict_types=1);

namespace Plugin\PricingCampaign\Console;

use Illuminate\Console\Command;
use Plugin\PricingCampaign\Application\PricingCampaigns;

/**
 * Hằng đêm: tính lại giá chiến dịch lệch với giá niêm yết (sự kiện đổi giá bị mất). Exit 1 khi còn chiến dịch không tính được.
 */
final class SyncCampaignPricesCommand extends Command
{
    protected $signature = 'vani:pricing-campaign:sync';

    protected $description = 'Tính lại giá của chiến dịch chưa kết thúc khi giá niêm yết đã đổi mà giá chiến dịch chưa theo';

    public function handle(PricingCampaigns $campaigns): int
    {
        $result = $campaigns->syncStale();
        foreach ($result['failed'] as $name => $message) {
            $this->warn("{$name}: {$message}");
        }
        $this->info("Đã tính lại giá {$result['synced']} chiến dịch, ".count($result['failed']).' chiến dịch không tính được.');

        return $result['failed'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
