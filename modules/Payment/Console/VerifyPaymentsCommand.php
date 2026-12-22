<?php

declare(strict_types=1);

namespace Modules\Payment\Console;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Modules\Payment\Application\PaymentVerifier;
use Modules\Payment\Application\UnrefundedPayments;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

/**
 * Đối soát khoản đã thu (hằng ngày, chỉ báo cáo): so với cổng, và tìm tiền phải trả lại khách mà chưa có lệnh hoàn.
 * Exit 1 khi có chênh lệch mới.
 */
final class VerifyPaymentsCommand extends Command
{
    protected $signature = 'vani:payment:verify {--days=7 : Khoản đã thu cập nhật trong N ngày qua}';

    protected $description = 'Đối soát khoản đã thu với cổng thanh toán và với đơn (chỉ ghi chênh lệch, không tự sửa)';

    public function handle(PaymentVerifier $verifier, UnrefundedPayments $unrefunded, CurrentContext $context): int
    {
        $days = max(1, (int) $this->option('days'));
        [$held, $result] = $context->runAs(ContextScope::system('vani:payment:verify'), fn (): array => [
            $unrefunded->report(CarbonImmutable::now()->subDays($days)),
            $verifier->verify($days),
        ]);
        $this->info("Đã đối chiếu {$result['checked']} khoản, bỏ qua {$result['skipped']}, chênh lệch mới {$result['issues']} (phiên #{$result['id']}).");
        if ($held > 0) {
            $this->warn("{$held} khoản còn giữ tiền phải trả lại khách — xem \"Đối soát lệch\" ở trang Thanh toán.");
        }

        return $result['issues'] + $held === 0 ? self::SUCCESS : self::FAILURE;
    }
}
