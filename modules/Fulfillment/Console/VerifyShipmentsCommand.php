<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Console;

use Illuminate\Console\Command;
use Modules\Fulfillment\Application\StaleShipments;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

/**
 * Tìm vận đơn chưa rời kho không còn khớp đơn (hằng ngày, chỉ báo cáo). Exit 1 khi có.
 */
final class VerifyShipmentsCommand extends Command
{
    protected $signature = 'vani:fulfillment:verify-shipments {--grace=10 : Bỏ qua đơn vừa đổi trong N phút qua}';

    protected $description = 'Tìm vận đơn chưa rời kho của đơn đã đóng, hoặc sai hàng, sai tiền thu hộ so với đơn (chỉ báo, không tự sửa)';

    public function handle(StaleShipments $shipments, CurrentContext $context): int
    {
        $result = $context->runAs(ContextScope::system('vani:fulfillment:verify-shipments'), fn (): array => $shipments->report(max(0, (int) $this->option('grace'))));
        foreach ($result['issues'] as $issue) {
            $this->line($issue['order'].': '.match ($issue['reason']) {
                StaleShipments::ORDER_CLOSED => 'đơn đã huỷ hoặc hoàn tất mà vận đơn còn mở',
                StaleShipments::LINES => 'hàng trong vận đơn khác hàng trong đơn',
                default => 'tiền thu hộ khác số phải thu',
            });
        }
        $this->info("Đã rà {$result['checked']} đơn có vận đơn chưa rời kho, ".count($result['issues']).' đơn lệch.');

        return $result['issues'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
