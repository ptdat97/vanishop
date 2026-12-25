<?php

declare(strict_types=1);

namespace Plugin\ZaloZns\Messaging;

use Illuminate\Support\Carbon;
use Plugin\ZaloZns\Connection\ZaloAccount;
use Plugin\ZaloZns\Connection\ZaloSettings;
use Plugin\ZaloZns\Persistence\Message;
use Plugin\ZaloZns\Persistence\Template;

/**
 * Sự kiện Zalo gửi về. Nhận lại cùng một sự kiện không đổi kết quả.
 */
final class WebhookEvents
{
    public function __construct(private readonly ZaloSettings $settings, private readonly ZaloAccount $account) {}

    /** Chữ ký = sha256(app id + thân yêu cầu + timestamp + khoá bí mật OA); Zalo có thể gửi kèm tiền tố `mac=`. */
    public function authentic(string $body, string $signature): bool
    {
        $secret = $this->settings->webhookSecret();
        $payload = json_decode($body, true);
        $timestamp = is_array($payload) ? ($payload['timestamp'] ?? null) : null;
        if ($secret === '' || $signature === '' || ! is_scalar($timestamp)) {
            return false;
        }

        return hash_equals(
            hash('sha256', $this->settings->appId().$body.$timestamp.$secret),
            strtolower((string) preg_replace('/^mac=/i', '', trim($signature))),
        );
    }

    /**
     * @param  array<array-key, mixed>  $event
     */
    public function handle(array $event): void
    {
        match ($event['event_name'] ?? null) {
            'user_received_message' => $this->delivered(is_array($event['message'] ?? null) ? $event['message'] : []),
            'change_template_status' => $this->templateChanged($event),
            'change_oa_daily_quota' => $this->quotaChanged(is_array($event['quota'] ?? null) ? $event['quota'] : []),
            default => null,
        };
    }

    /**
     * @param  array<array-key, mixed>  $message
     */
    private function delivered(array $message): void
    {
        $trackingId = $message['tracking_id'] ?? null;
        if (! is_string($trackingId) || $trackingId === '') {
            return;
        }
        $time = $message['delivery_time'] ?? null;
        Message::query()->where('tracking_id', $trackingId)->whereNull('delivered_at')->update([
            'delivered_at' => is_numeric($time) ? Carbon::createFromTimestampMs((int) $time) : now(),
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $event
     */
    private function templateChanged(array $event): void
    {
        $id = $event['template_id'] ?? null;
        $status = is_array($event['status'] ?? null) ? ($event['status']['new_status'] ?? null) : null;
        if (! is_scalar($id) || ! is_string($status)) {
            return;
        }
        $reason = $event['reason'] ?? null;
        Template::query()->updateOrCreate(['template_id' => (string) $id], [
            'status' => strtoupper(mb_substr($status, 0, 30)), 'reason' => is_string($reason) && $reason !== '' ? mb_substr($reason, 0, 500) : null,
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $quota
     */
    private function quotaChanged(array $quota): void
    {
        if (is_numeric($quota['new_value'] ?? null)) {
            $this->account->connection()?->update(['daily_quota' => (int) $quota['new_value']]);
        }
    }
}
