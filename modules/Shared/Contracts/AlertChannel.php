<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

/**
 * Extension point: kênh nhận cảnh báo vận hành, là **kênh Laravel Notification** (custom channel). Core gửi email qua kênh
 * `mail` của Laravel (VANI_ALERT_EMAILS); plugin đóng góp kênh khác (Telegram, Slack, Zalo…) qua
 * `contribute(AlertChannel::TAG, …)`. Core gửi `Notification::route(TênClass::class, code())->notifyNow(AlertNotification)`;
 * cảnh báo nằm ở `$notification->alert`.
 *
 * Gửi đồng bộ từ `vani:alerts:check` (scheduler) — không qua queue, vì queue có thể chính là thứ đang hỏng. Lỗi của một
 * kênh được cô lập (ghi log), các kênh khác vẫn nhận.
 */
#[PluginApi]
interface AlertChannel
{
    public const string TAG = 'vani.alert-channels';

    public function code(): string;

    public function send(object $notifiable, AlertNotification $notification): void;
}
