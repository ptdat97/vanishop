<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Illuminate\Support\Facades\App;
use Modules\Returns\Contracts\Data\ReturnView;
use Modules\Returns\Contracts\Returns;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\MoneyFormatter;

/**
 * Yêu cầu đổi/trả cho khách: một hình dạng cho `returns[]` của đơn và `GET /me/returns`.
 */
final class ReturnPresenter
{
    public function __construct(
        private readonly MoneyFormatter $money,
        private readonly Returns $returns,
    ) {}

    /**
     * @param  array{id: string, number: string}  $order  mã công khai và số của đơn chứa yêu cầu
     * @return array<string, mixed>
     */
    public function present(ReturnView $return, array $order): array
    {
        return [
            'id' => $return->publicId,
            'number' => $return->number,
            'order' => $order,
            'status' => $return->status,
            // Nhãn trạng thái theo ngôn ngữ request (0.5.165, G37) — cùng chữ trang đơn Blade.
            'status_label' => __('storefront::messages.return_statuses.'.$return->status),
            'reason_code' => $return->reasonCode,
            'reason' => $this->returns->reasonLabel($return->reasonCode, App::getLocale()),
            'resolution' => $return->resolution,
            'return_tracking_number' => $return->returnTrackingNumber,
            'attachments' => $return->attachments,
            // Khách còn gửi thêm ảnh được (chờ duyệt/đã duyệt, chưa đủ 5 ảnh) — L16.
            'can_add_photos' => $return->acceptsAttachments,
            'refund' => $this->money->toArray(Money::of($return->refundedAmount ?? $return->refundAmount, $return->currencyCode)),
            'created_at' => $return->createdAt,
            'lines' => array_map(fn (array $line): array => ['order_line_id' => $line['order_line_id'], 'name' => $line['name'], 'quantity' => $line['quantity']], $return->lines),
        ];
    }
}
