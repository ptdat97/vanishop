<?php

declare(strict_types=1);

namespace Modules\Notification\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Notification\Application\AdminQueries;
use Modules\Notification\Application\ChannelRegistry;
use Modules\Notification\Application\DeliveryFallback;
use Modules\Notification\Application\FailedNotifications;
use Modules\Notification\Application\MarketingWindow;
use Modules\Notification\Application\SendNotificationJob;
use Modules\Notification\Application\TemplateAdmin;
use Modules\Notification\Application\TemplatePreview;
use Modules\Notification\Contracts\Data\NotificationType;
use Modules\Notification\Contracts\NotificationCatalog;
use Modules\Notification\Persistence\Models\NotificationLog;
use Modules\Notification\Persistence\Models\NotificationTemplate;
use Modules\Shared\Http\ListPage;
use Modules\Shared\Http\ListSort;
use Modules\Shared\Support\StoreClock;
use Modules\Shared\Support\StoreLocale;

/**
 * Mẫu tin & nhật ký gửi — cấp Owner.
 */
final class NotificationController
{
    public function __construct(private readonly AdminQueries $queries) {}

    /**
     * `?type=<mã loại tin>` (0.5.201): mở sẵn mẫu của loại tin đó — mẫu đã có theo ngôn ngữ mặc định thì sửa, chưa có thì
     * form tạo mới điền mẫu mặc định của loại tin. Dùng cho liên kết "Sửa nội dung" từ màn khác (vd. luật tự động hoá).
     */
    public function templates(Request $request, ChannelRegistry $channels, NotificationCatalog $catalog): Response
    {
        Gate::authorize('notifications.view');
        $types = $catalog->types();
        $focus = $types[(string) $request->query('type')] ?? null;

        return Inertia::render('Notification::Templates/Index', [
            'baseUrl' => route('admin.notifications.templates.index'),
            'types' => array_map(fn (NotificationType $type): array => ['label' => __($type->label), 'variables' => $type->variables], $catalog->types()),
            'channels' => array_keys($channels->all()),
            'templates' => $this->queries->templates()
                ->map(fn (NotificationTemplate $template): array => $this->present($template))->all(),
            'focus' => $focus === null ? null : $this->focus($focus, $request->query('channel')),
            'can' => ['manage' => Gate::allows('notifications.manage')],
        ]);
    }

    /**
     * Mẫu mặc định (khoá dịch, theo ngôn ngữ mặc định) của kênh được hỏi (`?channel=`), không hỏi thì kênh đầu tiên loại tin
     * khai báo; không khai báo → mail, rỗng.
     *
     * @return array{type: string, channel: string, exact: bool, subject: string, body: string}
     */
    private function focus(NotificationType $type, mixed $requested): array
    {
        $channel = is_string($requested) && $requested !== '' ? $requested : (string) (array_key_first($type->defaults) ?? 'mail');
        $default = $type->defaults[$channel] ?? [];
        $text = fn (?string $key): string => $key === null ? '' : (string) __($key, [], StoreLocale::default());

        return ['type' => $type->code, 'channel' => $channel, 'exact' => $channel === $requested, 'subject' => $text($default['subject'] ?? null), 'body' => $text($default['body'] ?? null)];
    }

    public function store(Request $request, TemplateAdmin $admin): RedirectResponse
    {
        Gate::authorize('notifications.manage');
        $admin->create($request->validate($this->rules(creating: true)));

        return back()->with('success', __('notification::messages.saved'));
    }

    /** Dựng mẫu đang soạn với dữ liệu mẫu; không lưu, không gửi. */
    public function preview(Request $request, TemplatePreview $preview): JsonResponse
    {
        Gate::authorize('notifications.manage');
        $data = $request->validate($this->rules(creating: true));

        return response()->json($preview->render($data['type'], $data['channel'], $data['locale'] ?? StoreLocale::default(), $data['subject'] ?? null, $data['body'] ?? null, $data['meta'] ?? null));
    }

    public function update(Request $request, NotificationTemplate $template, TemplateAdmin $admin): RedirectResponse
    {
        Gate::authorize('notifications.manage');
        $admin->update($template, $request->validate([...$this->rules(creating: false), 'lock_version' => ['required', 'integer']]));

        return back()->with('success', __('notification::messages.saved'));
    }

    public function destroy(NotificationTemplate $template, TemplateAdmin $admin): RedirectResponse
    {
        Gate::authorize('notifications.manage');
        $admin->delete($template);

        return back()->with('success', __('notification::messages.deleted'));
    }

    public function logs(Request $request, NotificationCatalog $catalog): Response
    {
        Gate::authorize('notifications.view');
        $perPage = ListPage::perPage($request);
        $status = is_string($request->query('status')) ? $request->query('status') : null;
        $q = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $sort = ListSort::fromRequest($request, ['created_at' => 'created_at', 'status' => 'status']);
        $page = $this->queries->logs($status ?? '', $q, $perPage, $sort);

        return Inertia::render('Notification::Logs/Index', [
            'baseUrl' => route('admin.notifications.logs'),
            'labels' => __('notification::labels'),
            // Tên loại thông báo (NotificationCatalog) thay cho mã thô — 0.3.101.
            'typeLabels' => array_map(fn (NotificationType $type): string => __($type->label), $catalog->types()),
            'filters' => ['status' => $status, 'q' => $q],
            'sort' => $sort?->toArray(),
            'statuses' => [NotificationLog::QUEUED, NotificationLog::SENT, NotificationLog::FAILED, NotificationLog::STANDBY, NotificationLog::SKIPPED],
            'logs' => collect($page->items())->map(fn (NotificationLog $log): array => [
                'id' => $log->id, 'type' => $log->type, 'channel' => $log->channel, 'recipient' => $this->mask($log->recipient),
                'status' => $log->status, 'attempts' => $log->attempts, 'error' => $this->error($log->error), 'subject' => $log->subject,
                'created_at' => StoreClock::format($log->created_at),
                'sent_at' => StoreClock::format($log->sent_at),
            ])->all(),
            'pagination' => ListPage::props($page),
            'can' => ['resend' => Gate::allows('notifications.manage')],
        ]);
    }

    /** Gửi lại tin lỗi đã chọn (vd. sau khi sửa cấu hình SMTP). */
    public function resend(Request $request, FailedNotifications $failed): RedirectResponse
    {
        Gate::authorize('notifications.manage');
        $data = $request->validate(['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['integer']]);
        $count = $failed->resend(array_values(array_unique(array_map(intval(...), $data['ids']))));

        return $count === 0
            ? back()->with('error', __('notification::messages.nothing_to_resend'))
            : back()->with('success', __('notification::messages.resent', ['count' => $count]));
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function rules(bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';

        return [
            'type' => [$required, 'string', 'max:64', 'regex:/^[a-z0-9_]+$/'],
            'channel' => [$required, 'string', 'max:32', 'regex:/^[a-z0-9_]+$/'],
            'locale' => ['nullable', Rule::in(StoreLocale::supported())],
            'subject' => ['nullable', 'string', 'max:190'],
            'body' => ['nullable', 'string', 'max:5000'],
            'meta' => ['nullable', 'array'],
            'active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(NotificationTemplate $template): array
    {
        return $template->only(['id', 'type', 'channel', 'locale', 'subject', 'body', 'meta', 'active', 'lock_version']);
    }

    /** Lý do nhường kênh khác hiện bằng chữ; lỗi của nhà cung cấp giữ nguyên. */
    private function error(?string $error): ?string
    {
        if (in_array($error, [DeliveryFallback::NOT_NEEDED, MarketingWindow::WAITING, SendNotificationJob::OUTDATED, SendNotificationJob::NOT_LIVE], true)) {
            return __('notification::labels.log_error')[$error];
        }
        if ($error !== null && str_starts_with($error, DeliveryFallback::REPLACED)) {
            return __('notification::labels.log_error')['fallback.used'].' ('.mb_substr($error, mb_strlen(DeliveryFallback::REPLACED)).')';
        }

        return $error;
    }

    private function mask(string $recipient): string
    {
        if (str_contains($recipient, '@')) {
            [$name, $domain] = explode('@', $recipient, 2);

            return mb_substr($name, 0, 2).'***@'.$domain;
        }

        return mb_strlen($recipient) > 6 ? mb_substr($recipient, 0, 5).'****'.mb_substr($recipient, -2) : '****';
    }
}
