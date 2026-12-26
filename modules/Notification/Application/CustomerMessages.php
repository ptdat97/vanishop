<?php

declare(strict_types=1);

namespace Modules\Notification\Application;

use Closure;
use Illuminate\Contracts\Database\Query\Builder;
use Modules\Customer\Contracts\Customers;
use Modules\Notification\Application\Listeners\AlertStaffOfNewOrder;
use Modules\Notification\Persistence\Models\NotificationLog;

/**
 * Dữ liệu cá nhân của khách trong nhật ký gửi tin (L157). Ẩn danh giữ dòng nhật ký (loại tin, kênh, trạng thái, thời gian,
 * khoá idempotency để không gửi trùng) và xoá người nhận, tiêu đề, nội dung. Mọi hàm chạy lại được.
 */
final class CustomerMessages
{
    /** Lý do bỏ qua của tin chưa gửi được lúc khách bị ẩn danh. */
    public const string ANONYMIZED = 'customer.anonymized';

    private const int ORDER_CHUNK = 200;

    public function __construct(private readonly Customers $customers) {}

    /**
     * @param  list<int>  $orderIds  đơn của khách: tin báo nhân viên có tên khách nhưng không gắn mã khách
     */
    public function forget(int $customerId, array $orderIds): void
    {
        $this->erase(fn (Builder $query) => $query->where('customer_id', $customerId));

        $prefix = AlertStaffOfNewOrder::TYPE;
        foreach (array_chunk($orderIds, self::ORDER_CHUNK) as $chunk) {
            $this->erase(fn (Builder $query) => $query->where('type', $prefix)->where(function (Builder $query) use ($chunk, $prefix): void {
                foreach ($chunk as $orderId) {
                    $query->orWhere('idempotency_key', 'like', "{$prefix}:{$orderId}:%");
                }
            }));
        }
    }

    /** Hồ sơ gộp: nhật ký đi theo hồ sơ được giữ, để lần ẩn danh sau không sót. */
    public function reassign(int $sourceId, int $targetId): void
    {
        NotificationLog::query()->where('customer_id', $sourceId)->update(['customer_id' => $targetId]);
    }

    /** Tin gửi xong sau khi khách đã bị ẩn danh (vd. hoàn tiền cho đơn cũ). */
    public function forgetIfAnonymized(NotificationLog $log): void
    {
        if ($log->customer_id !== null && $this->customers->find($log->customer_id)?->status === 'anonymized') {
            $this->erase(fn (Builder $query) => $query->where('id', $log->id));
        }
    }

    /**
     * Tin chưa gửi được chuyển sang "bỏ qua": không còn nội dung nên không được gửi hay gửi lại.
     *
     * @param  Closure(Builder): mixed  $scope
     */
    private function erase(Closure $scope): void
    {
        NotificationLog::query()->where($scope)->whereIn('status', [NotificationLog::QUEUED, NotificationLog::STANDBY, NotificationLog::FAILED])
            ->update(['status' => NotificationLog::SKIPPED, 'error' => self::ANONYMIZED]);
        NotificationLog::query()->where($scope)->update(['recipient' => '', 'subject' => null, 'body' => null, 'meta' => null]);
    }
}
