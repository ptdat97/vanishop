<?php

declare(strict_types=1);

namespace Modules\Ordering\Contracts;

use Modules\Shared\Contracts\PluginApi;

/**
 * Extension point (L132): nhãn cho mã lý do mà plugin ghi vào lịch sử đơn (vd. `OrderActions::confirm($id, 'cod_auto_confirm')`).
 * Trang đơn Admin hiện nhãn; mã lưu trong `order_events` và payload tích hợp giữ nguyên. Core thắng khi trùng mã; plugin tắt
 * hoặc không khai → hiện nguyên mã.
 *
 * Đăng ký: `$this->contribute(OrderReasonLabels::TAG, MyReasonLabels::class)` trong PluginServiceProvider.
 */
#[PluginApi]
interface OrderReasonLabels
{
    public const string TAG = 'vani.ordering.reason_labels';

    /**
     * Mã → nhãn đã dịch theo ngôn ngữ hiện tại.
     *
     * @return array<string, string>
     */
    public function labels(): array;
}
