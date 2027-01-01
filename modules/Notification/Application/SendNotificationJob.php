<?php

declare(strict_types=1);

namespace Modules\Notification\Application;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Notification\Contracts\Data\NotificationRequest;
use Modules\Notification\Contracts\Data\OutgoingMessage;
use Modules\Notification\Contracts\Data\PendingNotification;
use Modules\Notification\Contracts\Data\Recipient;
use Modules\Notification\Contracts\Data\SendResult;
use Modules\Notification\Contracts\NotificationCatalog;
use Modules\Notification\Persistence\Models\NotificationLog;
use Modules\Notification\Persistence\Models\NotificationTemplate;
use Throwable;

/**
 * Gửi một dòng notification_logs. Idempotent: dòng đã `sent`/`failed`/`skipped` thì bỏ qua.
 * Lỗi tạm thời → thử lại theo backoff; hết lượt hoặc lỗi vĩnh viễn → `failed`.
 */
final class SendNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Bên tạo tin báo điều kiện của tin không còn đúng (`RelevanceCheck`). */
    public const string OUTDATED = 'notification.outdated';

    /** Bản không gửi tin thật (`vanishop.live_delivery`): kênh ngoài email không được gọi. */
    public const string NOT_LIVE = 'delivery.not_live';

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public readonly int $logId)
    {
        $this->onQueue('notifications');
    }

    public function handle(ChannelRegistry $channels, CustomerMessages $messages, DeliveryFallback $fallback): void
    {
        $log = NotificationLog::query()->find($this->logId);
        if ($log === null || $log->status !== NotificationLog::QUEUED) {
            return;
        }
        // Khách bị ẩn danh giữa hai lần thử: nội dung đã xoá.
        if ($log->recipient === '') {
            $log->update(['status' => NotificationLog::SKIPPED, 'error' => CustomerMessages::ANONYMIZED]);

            return;
        }
        $reason = app(NotificationService::class)->skipReason($log->category, $log->channel, $log->customer_id, $log->recipient)
            ?? ($log->channel !== 'mail' && ! config('vanishop.live_delivery') ? self::NOT_LIVE : null);
        if ($reason !== null) {
            $log->update(['status' => NotificationLog::SKIPPED, 'error' => $reason]);
            $fallback->promote($log);
            $messages->forgetIfAnonymized($log);

            return;
        }

        if ($log->category === NotificationRequest::MARKETING && ! app(DeliverySettings::class)->marketingAllowedNow()) {
            // Giữ "chờ gửi", không tính là một lần thử; `MarketingWindow` xếp hàng lại khi tới giờ.
            $log->update(['error' => MarketingWindow::WAITING]);

            return;
        }

        $channel = $channels->all()[$log->channel] ?? null;
        $attempt = $log->attempts + 1;
        // Khung email (liên hệ cuối thư, `lang`) theo ngôn ngữ của mẫu tin, không theo ngôn ngữ của worker.
        $workerLocale = App::getLocale();
        App::setLocale((string) (NotificationTemplate::query()->whereKey($log->template_id)->value('locale') ?? $workerLocale));

        try {
            $result = match (true) {
                $channel === null => SendResult::permanent("channel.unavailable:{$log->channel}"),
                ! $this->stillRelevant($log) => null,
                default => $channel->send($this->message($log, $attempt)),
            };
        } catch (Throwable $exception) {
            report($exception);
            $result = SendResult::retryable($exception::class.': '.$exception->getMessage());
        } finally {
            App::setLocale($workerLocale);
        }

        if ($result === null) {
            $log->update(['status' => NotificationLog::SKIPPED, 'error' => self::OUTDATED]);
            $fallback->discard($log, self::OUTDATED);
            $messages->forgetIfAnonymized($log);

            return;
        }

        if ($result->isSent()) {
            $log->update(['status' => NotificationLog::SENT, 'attempts' => $attempt, 'sent_at' => now(), 'provider_message_id' => $result->providerMessageId, 'error' => null]);
            $fallback->discard($log);
            $messages->forgetIfAnonymized($log);

            return;
        }

        $retry = $result->isRetryable() && $attempt < ($fallback->available($log) ? DeliveryFallback::TRIES_BEFORE_FALLBACK : $this->tries);
        // Kênh sau nhận thay thì tin này không còn là việc phải gửi lại.
        $replaced = ! $retry && $fallback->promote($log);
        $log->update([
            'status' => match (true) {
                $retry => NotificationLog::QUEUED,
                $replaced => NotificationLog::SKIPPED,
                default => NotificationLog::FAILED,
            },
            'attempts' => $attempt,
            'error' => mb_substr(($replaced ? DeliveryFallback::REPLACED : '').$result->error, 0, 500),
        ]);

        if ($retry) {
            $this->release($this->backoff[$attempt - 1] ?? end($this->backoff));

            return;
        }

        Log::warning('Gửi thông báo thất bại.', ['log_id' => $log->id, 'channel' => $log->channel, 'type' => $log->type, 'error' => $result->error]);
        $messages->forgetIfAnonymized($log);
    }

    private function stillRelevant(NotificationLog $log): bool
    {
        $check = (app(NotificationCatalog::class)->types()[$log->type] ?? null)?->relevance;

        return $check === null || app($check)->stillRelevant(
            new PendingNotification($log->type, Str::beforeLast($log->idempotency_key, ":{$log->channel}"), $log->customer_id),
        );
    }

    private function message(NotificationLog $log, int $attempt): OutgoingMessage
    {
        $recipient = $log->channel === 'mail'
            ? new Recipient(email: $log->recipient, customerId: $log->customer_id)
            : new Recipient(phone: $log->recipient, customerId: $log->customer_id);

        return new OutgoingMessage($log->id, $log->idempotency_key, $log->type, $recipient, $log->subject, $log->body, $log->meta ?? [], $attempt);
    }
}
