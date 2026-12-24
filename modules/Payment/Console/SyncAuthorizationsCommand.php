<?php

declare(strict_types=1);

namespace Modules\Payment\Console;

use Illuminate\Console\Command;
use Modules\Payment\Application\AuthorizationSweep;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

/**
 * Gửi lại lệnh thu/huỷ khoản giữ tiền còn dở và thu khoản của đơn đã rời kho mà chưa thu.
 */
final class SyncAuthorizationsCommand extends Command
{
    protected $signature = 'vani:payment:authorizations';

    protected $description = 'Gửi lại lệnh thu hoặc huỷ khoản cổng đang giữ tiền';

    public function handle(CurrentContext $context, AuthorizationSweep $sweep): int
    {
        $handled = $context->runAs(ContextScope::system('vani:payment:authorizations'), fn (): int => $sweep->run());

        $this->info("Đã xử lý {$handled} khoản giữ tiền.");

        return self::SUCCESS;
    }
}
