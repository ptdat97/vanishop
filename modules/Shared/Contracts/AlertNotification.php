<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Shared\Contracts\Data\Alert;
use Modules\Shared\Support\StoreClock;

/**
 * Cảnh báo vận hành dạng Laravel Notification (`vani:alerts:check`). Gửi on-demand, đồng bộ (`notifyNow`, không qua queue
 * vì queue có thể chính là thứ đang hỏng): email tới `VANI_ALERT_EMAILS` (kênh `mail`) và kênh của plugin (`AlertChannel`,
 * nhận `$notification->alert`).
 */
#[PluginApi]
final class AlertNotification extends Notification
{
    public function __construct(public readonly Alert $alert) {}

    /**
     * Gửi on-demand: kênh là các route của `Notification::route(...)`.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof AnonymousNotifiable ? array_keys($notifiable->routes) : ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('['.config('app.name').'] '.$this->alert->subject())
            ->greeting($this->alert->title)
            ->line($this->alert->detail)
            ->line(__('shared::texts.alert.mail_details', ['severity' => $this->alert->severity, 'key' => $this->alert->key]))
            ->line(__('shared::texts.alert.mail_since', ['at' => StoreClock::format($this->alert->since), 'timezone' => StoreClock::timezone()]))
            ->line(__('shared::texts.alert.mail_website', ['url' => config('app.url')]))
            ->salutation((string) config('app.name'));
    }
}
