<?php

declare(strict_types=1);

namespace Modules\Notification\Application;

use Closure;
use Modules\Notification\Contracts\Data\NotificationRequest;
use Modules\Notification\Contracts\Data\Recipient;
use Modules\Notification\Contracts\Notifier;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Support\StoreLocale;
use Throwable;

/**
 * Gửi tin báo việc mới cho nhân viên, mỗi địa chỉ một tin. Lỗi xếp hàng tin không làm hỏng nghiệp vụ đang chạy.
 */
final class StaffAlerts
{
    public function __construct(
        private readonly Notifier $notifier,
        private readonly StaffAlertSettings $settings,
        private readonly CurrentContext $context,
    ) {}

    /**
     * @param  StaffAlertSettings::*_EMAILS  $list
     * @param  string  $subject  phần khoá idempotency của việc được báo (id đơn, id khoản hoàn…)
     * @param  Closure(string): ?array<string, string>  $variables  nhận ngôn ngữ, trả biến của mẫu; null = không báo
     */
    public function send(string $list, string $type, string $subject, Closure $variables): void
    {
        try {
            $emails = $this->settings->emails($list);
            if ($emails !== []) {
                $this->context->runAs(ContextScope::system("notification {$type}"), fn () => $this->notify($emails, $type, $subject, $variables));
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * @param  list<string>  $emails
     * @param  Closure(string): ?array<string, string>  $variables
     */
    private function notify(array $emails, string $type, string $subject, Closure $variables): void
    {
        $locale = StoreLocale::default();
        $values = $variables($locale);
        if ($values === null) {
            return;
        }
        foreach ($emails as $email) {
            $this->notifier->notify(new NotificationRequest($type, "{$type}:{$subject}:".sha1($email), new Recipient(email: $email, locale: $locale), ['store_name' => (string) config('app.name'), ...$values]));
        }
    }
}
