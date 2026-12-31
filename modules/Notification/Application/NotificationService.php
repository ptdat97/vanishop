<?php

declare(strict_types=1);

namespace Modules\Notification\Application;

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Modules\Customer\Contracts\CustomerAccounts;
use Modules\Customer\Contracts\Customers;
use Modules\Extension\Facades\Hook;
use Modules\Notification\Application\Channels\MailChannel;
use Modules\Notification\Contracts\Data\NotificationRequest;
use Modules\Notification\Contracts\Data\Recipient;
use Modules\Notification\Contracts\NotificationCatalog;
use Modules\Notification\Contracts\NotificationChannel;
use Modules\Notification\Contracts\Notifier;
use Modules\Notification\Domain\TemplateRenderer;
use Modules\Notification\Persistence\Models\NotificationLog;
use Modules\Notification\Persistence\Models\NotificationTemplate;
use Modules\Shared\Support\StoreLocale;

/**
 * Chọn template cho từng kênh, render, ghi nhật ký rồi xếp hàng gửi. Render lúc xếp hàng
 * để mọi lần thử gửi cùng một nội dung.
 */
final class NotificationService implements Notifier
{
    public function __construct(
        private readonly ChannelRegistry $channels,
        private readonly Customers $customers,
        private readonly NotificationCatalog $catalog,
        private readonly CustomerAccounts $accounts,
        private readonly DeliverySettings $delivery,
    ) {}

    public function notify(NotificationRequest $request): array
    {
        $request = Hook::filter('vani.service.notification.request', $request);
        $oneByOne = $this->delivery->mode() === DeliverySettings::FIRST;
        $queued = [];

        foreach ($oneByOne ? $this->recordInTurn($request) : $this->recordAll($request) as $channelCode => $log) {

            if ($log->status === NotificationLog::QUEUED && $log->dispatched_at === null) {
                SendNotificationJob::dispatch($log->id)->afterCommit();
                $log->update(['dispatched_at' => now()]);
                $queued[] = $channelCode;
            }
        }

        return $queued;
    }

    /**
     * Nội dung tin theo mẫu đang bật của một kênh, không gửi và không ghi nhật ký: cho nhân viên chép tay (L151). Cùng bộ lọc
     * `vani.service.notification.request` với tin gửi thật. null khi loại tin không có mẫu đang bật ở kênh đó.
     */
    public function text(NotificationRequest $request, string $channel = 'mail'): ?string
    {
        $request = Hook::filter('vani.service.notification.request', $request);
        $template = $this->templates($request)[$channel] ?? null;

        return $template === null ? null : trim((string) TemplateRenderer::render($template->body, $request->variables));
    }

    /**
     * Template đang bật theo kênh. Thiếu locale → ngôn ngữ mặc định của cửa hàng.
     *
     * @return array<string, NotificationTemplate> channel => template
     */
    private function templates(NotificationRequest $request): array
    {
        $locale = $request->recipient->locale ?? StoreLocale::default();
        $rows = NotificationTemplate::query()
            ->where('type', $request->type)
            ->whereIn('locale', array_unique([$locale, StoreLocale::default()]))
            ->get()
            ->sortBy(fn (NotificationTemplate $template): int => $template->locale === $locale ? 0 : 1);
        // Cửa hàng đã tắt mẫu của kênh thì kênh đó im, không quay về mẫu mặc định.
        $off = $rows->where('active', false)->pluck('channel')->diff($rows->where('active', true)->pluck('channel'))->all();

        $picked = [];
        foreach ($rows->where('active', true) as $template) {
            $picked[$template->channel] ??= $template;
        }

        // Kênh chưa có mẫu trong DB → mẫu mặc định do Core/plugin khai báo (NotificationCatalog).
        foreach ($this->catalog->types()[$request->type]->defaults ?? [] as $channel => $default) {
            if (in_array($channel, $off, true)) {
                continue;
            }
            $language = $this->defaultLanguage($default, $locale);
            $picked[$channel] ??= new NotificationTemplate([
                'type' => $request->type, 'channel' => $channel, 'locale' => $language,
                // Mẫu mặc định có thể là khoá dịch (khai báo lúc boot, ADR-049).
                'subject' => isset($default['subject']) ? __($default['subject'], [], $language) : null,
                'body' => isset($default['body']) ? __($default['body'], [], $language) : null,
                'meta' => $default['meta'] ?? null, 'active' => true,
            ]);
        }

        return $picked;
    }

    /**
     * Ngôn ngữ của mẫu mặc định: ngôn ngữ người nhận khi tiêu đề và nội dung đều có bản dịch, không thì ngôn ngữ mặc định của
     * cửa hàng cho cả hai (không trộn hai ngôn ngữ trong một tin).
     *
     * @param  array{subject?: ?string, body?: ?string, meta?: array<string, mixed>|null}  $default
     */
    private function defaultLanguage(array $default, string $locale): string
    {
        foreach (['subject', 'body'] as $field) {
            if (isset($default[$field]) && ! Lang::hasForLocale($default[$field], $locale)) {
                return StoreLocale::default();
            }
        }

        return $locale;
    }

    /**
     * Kênh có mẫu đang bật và liên lạc được với người nhận, theo thứ tự ưu tiên của cửa hàng.
     *
     * @return array<string, array{NotificationChannel, NotificationTemplate}>
     */
    private function reachable(NotificationRequest $request): array
    {
        $available = $this->channels->all();
        $templates = $this->templates($request);
        $reachable = [];
        foreach ($this->delivery->order() as $code) {
            if (isset($available[$code], $templates[$code]) && $available[$code]->canReach($request->recipient)) {
                $reachable[$code] = [$available[$code], $templates[$code]];
            }
        }

        return $reachable;
    }

    /**
     * @return array<string, NotificationLog> kênh => tin chờ gửi (bỏ tin đã gửi/xếp hàng trước đó với cùng key)
     */
    private function recordAll(NotificationRequest $request): array
    {
        return array_filter(array_map(fn (array $target): ?NotificationLog => $this->record($request, ...$target), $this->reachable($request)));
    }

    /**
     * Gửi lần lượt: kênh đầu tiên được phép gửi thì xếp hàng, các kênh sau nằm chờ. Tin đã ghi từ lần trước thì giữ nguyên
     * nhóm kênh lúc đó dù cửa hàng vừa đổi thứ tự, chỉ đẩy lại tin chưa từng vào hàng đợi.
     *
     * @return array<string, NotificationLog>
     */
    private function recordInTurn(NotificationRequest $request): array
    {
        return DB::transaction(function () use ($request): array {
            $group = mb_substr($request->key, 0, 160);
            $existing = NotificationLog::query()->where('group_key', $group)->get();
            if ($existing->isNotEmpty()) {
                return $existing->where('status', NotificationLog::QUEUED)->whereNull('dispatched_at')->keyBy('channel')->all();
            }

            $queued = [];
            $position = 0;
            foreach ($this->reachable($request) as $code => $target) {
                $log = $this->record($request, ...$target, ...['group' => $group, 'position' => $position++, 'standby' => $queued !== []]);
                if ($log?->status === NotificationLog::QUEUED) {
                    $queued[$code] = $log;
                }
            }

            return $queued;
        });
    }

    private function record(NotificationRequest $request, NotificationChannel $channel, NotificationTemplate $template, ?string $group = null, int $position = 0, bool $standby = false): ?NotificationLog
    {
        $skipReason = $this->skipReason($request->category, $channel->code(), $request->recipient->customerId, $request->recipient->email);
        $key = mb_substr("{$request->key}:{$channel->code()}", 0, 160);
        $variables = $this->variables($request, $channel->code(), $skipReason !== null);
        $body = TemplateRenderer::render($template->body, $variables);
        if (isset($variables['unsubscribe_url']) && $body !== null && ! str_contains($body, (string) $variables['unsubscribe_url'])) {
            $body = rtrim($body)."\n\n—\n".__('notification::messages.unsubscribe_footer', ['url' => $variables['unsubscribe_url']], $request->recipient->locale ?? StoreLocale::default());
        }

        $meta = $template->meta === null ? null : TemplateRenderer::renderArray($template->meta, $variables);
        if ($channel->code() === 'mail' && $request->itemImages !== []) {
            $meta[MailChannel::ITEM_IMAGES] = $request->itemImages;
        }

        $inserted = DB::table('notification_logs')->insertOrIgnore([
            'idempotency_key' => $key,
            'group_key' => $group,
            'position' => $position,
            'type' => $request->type,
            'category' => $request->category,
            'channel' => $channel->code(),
            'template_id' => $template->id,
            'customer_id' => $request->recipient->customerId,
            'recipient' => $this->address($request->recipient, $channel->code()),
            'subject' => TemplateRenderer::render($template->subject, $variables),
            'body' => $body,
            'meta' => $meta === null ? null : json_encode($meta, JSON_UNESCAPED_UNICODE),
            'status' => match (true) {
                $skipReason !== null => NotificationLog::SKIPPED,
                $standby => NotificationLog::STANDBY,
                default => NotificationLog::QUEUED,
            },
            'error' => $skipReason,
            'correlation_id' => Context::get('correlation_id'),
            'created_at' => now(),
        ]);

        if ($inserted === 1) {
            return NotificationLog::query()->where('idempotency_key', $key)->first();
        }

        // Đã có bản ghi cùng key: chỉ trả lại khi vẫn `queued` mà chưa từng đẩy job (queue lỗi ở lần trước) để đẩy lại.
        $existing = NotificationLog::query()->where('idempotency_key', $key)->first();

        return $existing !== null && $existing->status === NotificationLog::QUEUED && $existing->dispatched_at === null ? $existing : null;
    }

    /**
     * Biến của mẫu. Tin marketing gửi qua email có thêm `unsubscribe_url` (link huỷ nhận tin); mẫu không
     * đặt biến này thì Core tự thêm một dòng cuối email — tin marketing không bao giờ thiếu cách huỷ.
     *
     * @return array<string, scalar|null>
     */
    private function variables(NotificationRequest $request, string $channel, bool $skipped): array
    {
        $variables = $request->variables;
        if (! $skipped && $request->category === NotificationRequest::MARKETING && $channel === 'mail' && $request->recipient->customerId !== null) {
            $variables['unsubscribe_url'] = $this->accounts->unsubscribeUrl($request->recipient->customerId, 'email');
        }

        return $variables;
    }

    /**
     * Tin marketing: bắt buộc consent theo kênh (mail ↔ consent `email`).
     */
    public function skipReason(string $category, string $channel, ?int $customerId, ?string $email): ?string
    {
        if ($category !== NotificationRequest::MARKETING) {
            return null;
        }
        if ($customerId === null || ! $this->customers->hasConsent($customerId, $channel === 'mail' ? 'email' : $channel, 'marketing')) {
            return 'consent.missing';
        }
        if ($channel === 'mail') {
            $customer = $this->customers->find($customerId);
            if (! $customer?->emailVerified || $customer->email === null || $email === null || strcasecmp($customer->email, $email) !== 0) {
                return 'email.unverified';
            }
        }

        return null;
    }

    private function address(Recipient $recipient, string $channel): string
    {
        return (string) ($channel === 'mail' ? $recipient->email : $recipient->phone);
    }
}
