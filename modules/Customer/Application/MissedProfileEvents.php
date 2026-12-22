<?php

declare(strict_types=1);

namespace Modules\Customer\Application;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Modules\Customer\Domain\CustomerStatus;
use Modules\Customer\Events\CustomerAnonymized;
use Modules\Customer\Events\CustomerMerged;
use Modules\Customer\Persistence\Models\Customer;
use Throwable;

/**
 * Phát lại CustomerMerged/CustomerAnonymized của hồ sơ vừa đổi (R40, L125): event đi sau commit nên mất khi tiến trình dừng
 * đúng lúc đó hoặc plugin đang tắt, để điểm, voucher và lượt dùng mã nằm lại hồ sơ cũ. Listener của hai event này phải
 * chạy lại được: chỉ xử lý phần còn ở hồ sơ nguồn.
 */
final class MissedProfileEvents
{
    /** Listener của việc vừa commit có thể còn đang chạy. */
    private const int GRACE_MINUTES = 10;

    /**
     * Gộp trước, ẩn danh sau: phần kẹt ở hồ sơ đã gộp vào khách nay ẩn danh được chuyển sang rồi mới huỷ.
     *
     * @return array{merged: int, anonymized: int, failed: list<int>} số hồ sơ đã phát lại; `failed` là id hồ sơ có listener lỗi
     */
    public function replay(int $days): array
    {
        $failed = [];
        $merged = $this->each($days, CustomerStatus::Merged, function (Customer $customer): void {
            $target = $this->survivor($customer);
            if ($target !== null) {
                event(new CustomerMerged($customer->id, $target, 0));
            }
        }, $failed);
        $anonymized = $this->each($days, CustomerStatus::Anonymized, fn (Customer $customer) => event(new CustomerAnonymized($customer->id)), $failed);

        return ['merged' => $merged, 'anonymized' => $anonymized, 'failed' => $failed];
    }

    /**
     * @param  Closure(Customer): mixed  $dispatch
     * @param  list<int>  $failed
     */
    private function each(int $days, CustomerStatus $status, Closure $dispatch, array &$failed): int
    {
        $count = 0;
        $customers = Customer::query()->where('status', $status)
            ->whereBetween('updated_at', [CarbonImmutable::now()->subDays($days), CarbonImmutable::now()->subMinutes(self::GRACE_MINUTES)])
            ->when($status === CustomerStatus::Merged, fn (Builder $query): Builder => $query->whereNotNull('merged_into_id'));
        foreach ($customers->lazyById(200) as $customer) {
            try {
                $dispatch($customer);
                $count++;
            } catch (Throwable $exception) {
                report($exception);
                $failed[] = $customer->id;
            }
        }

        return $count;
    }

    /** Hồ sơ cuối cùng được giữ: A gộp vào B, B lại gộp vào C → C. */
    private function survivor(Customer $customer): ?int
    {
        $seen = [$customer->id];
        $next = $customer->merged_into_id;
        while ($next !== null && ! in_array($next, $seen, true)) {
            $seen[] = $next;
            $target = Customer::query()->find($next, ['id', 'status', 'merged_into_id']);
            if ($target === null || $target->status !== CustomerStatus::Merged) {
                return $target?->id;
            }
            $next = $target->merged_into_id;
        }

        return null;
    }
}
