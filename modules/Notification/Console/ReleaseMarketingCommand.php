<?php

declare(strict_types=1);

namespace Modules\Notification\Console;

use Illuminate\Console\Command;
use Modules\Notification\Application\MarketingWindow;

final class ReleaseMarketingCommand extends Command
{
    protected $signature = 'vani:notifications:release-marketing';

    protected $description = 'Gửi các tin quảng cáo đang chờ tới khung giờ được phép';

    public function handle(MarketingWindow $window): int
    {
        $this->info("Đã xếp hàng {$window->release()} tin.");

        return self::SUCCESS;
    }
}
