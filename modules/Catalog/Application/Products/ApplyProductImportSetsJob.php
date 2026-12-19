<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Products;

use DateTimeInterface;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Support\BulkRun;
use Throwable;

/**
 * Bước cuối của lượt nhập file sản phẩm lớn: ghi món của các set (ADR-059). Nằm cùng batch với các lô sản phẩm nhưng chờ mọi
 * lô khác xong, vì món của set có thể là SKU vừa tạo ở lô khác.
 */
final class ApplyProductImportSetsJob implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable;

    /** Không giới hạn số lần thử: mỗi lượt chờ là một lần trả lại hàng đợi ({@see self::retryUntil()}). */
    public int $tries = 0;

    public int $maxExceptions = 1;

    public int $timeout = 600;

    private const int WAIT_SECONDS = 5;

    /**
     * @param  list<list<string>>  $rows  dòng tiêu đề + các dòng có ô của set
     */
    public function __construct(
        public readonly array $rows,
        public readonly ContextScope $scope,
    ) {}

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(6);
    }

    public function handle(CurrentContext $context, ProductFile $file): void
    {
        $batch = $this->batch();
        if ($batch?->cancelled()) {
            return;
        }
        if ($batch !== null && $batch->pendingJobs - $batch->failedJobs > 1) {
            $this->release(self::WAIT_SECONDS);

            return;
        }
        $batchId = (string) $batch?->id;
        try {
            $errors = $context->runAs($this->scope, fn (): array => $file->applySets($this->rows));
        } catch (Throwable $exception) {
            BulkRun::record($batchId, ['failed_rows' => count($this->rows) - 1], [$exception->getMessage()]);

            throw $exception;
        }
        BulkRun::record($batchId, [], $errors);
    }
}
