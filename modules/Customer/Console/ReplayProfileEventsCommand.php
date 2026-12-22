<?php

declare(strict_types=1);

namespace Modules\Customer\Console;

use Illuminate\Console\Command;
use Modules\Customer\Application\MissedProfileEvents;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

/**
 * Hằng ngày: phát lại sự kiện gộp và ẩn danh hồ sơ khách. Exit 1 khi có listener lỗi.
 */
final class ReplayProfileEventsCommand extends Command
{
    protected $signature = 'vani:customers:replay {--days=7 : Hồ sơ gộp hoặc ẩn danh trong N ngày qua; tăng lên khi plugin đã tắt lâu hơn}';

    protected $description = 'Phát lại sự kiện gộp và ẩn danh hồ sơ khách để điểm, voucher, lượt dùng mã không nằm lại hồ sơ cũ';

    public function handle(MissedProfileEvents $events, CurrentContext $context): int
    {
        $result = $context->runAs(ContextScope::system('vani:customers:replay'), fn (): array => $events->replay(max(1, (int) $this->option('days'))));
        $this->info("Đã phát lại {$result['merged']} hồ sơ gộp, {$result['anonymized']} hồ sơ ẩn danh.");
        if ($result['failed'] !== []) {
            $this->error('Lỗi ở hồ sơ khách: '.implode(', ', $result['failed']).' (xem log).');
        }

        return $result['failed'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
