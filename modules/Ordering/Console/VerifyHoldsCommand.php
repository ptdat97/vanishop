<?php

declare(strict_types=1);

namespace Modules\Ordering\Console;

use Illuminate\Console\Command;
use Modules\Ordering\Application\OrphanedHolds;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

/**
 * Tìm hàng còn giữ cho đơn đã đóng (hằng ngày, chỉ báo cáo). Exit 1 khi có. Kết quả nằm ở màn "Đối soát tồn kho".
 */
final class VerifyHoldsCommand extends Command
{
    protected $signature = 'vani:orders:verify-holds {--grace=10 : Bỏ qua đơn vừa đổi trong N phút qua}';

    protected $description = 'Tìm hàng còn giữ cho đơn đã huỷ, hoàn tất hoặc đã rời kho (chỉ ghi chênh lệch, không tự nhả)';

    public function handle(OrphanedHolds $holds, CurrentContext $context): int
    {
        $result = $context->runAs(ContextScope::system('vani:orders:verify-holds'), fn (): array => $holds->report(max(0, (int) $this->option('grace'))));
        $this->info("Đã rà {$result['checked']} lượt giữ hàng, {$result['issues']} chênh lệch.");

        return $result['issues'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
