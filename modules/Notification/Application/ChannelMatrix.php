<?php

declare(strict_types=1);

namespace Modules\Notification\Application;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Notification\Contracts\Data\NotificationType;
use Modules\Notification\Contracts\NamedChannel;
use Modules\Notification\Contracts\NotificationCatalog;
use Modules\Notification\Persistence\Models\NotificationTemplate;
use Modules\Shared\Support\StoreLocale;

/**
 * Bảng sự kiện × kênh của Admin: sự kiện nào gửi qua kênh nào. Một ô bật khi kênh có mẫu tin đang dùng, nên bảng này và
 * màn Mẫu thông báo luôn nói cùng một điều.
 */
final class ChannelMatrix
{
    public const string ON = 'on';

    public const string OFF = 'off';

    /** Kênh chưa có nội dung cho sự kiện này: phải tạo mẫu trước. */
    public const string MISSING = 'missing';

    public function __construct(
        private readonly NotificationCatalog $catalog,
        private readonly ChannelRegistry $channels,
        private readonly DeliverySettings $delivery,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return list<array{code: string, label: string}> theo thứ tự ưu tiên
     */
    public function channels(): array
    {
        $channels = $this->channels->all();

        return array_map(fn (string $code): array => [
            'code' => $code, 'label' => $channels[$code] instanceof NamedChannel ? (string) __($channels[$code]->label()) : $code,
        ], $this->delivery->order());
    }

    /**
     * @return list<array{type: string, label: string, channels: array<string, self::*>}>
     */
    public function rows(): array
    {
        $templates = NotificationTemplate::query()->get(['type', 'channel', 'active'])->groupBy(fn (NotificationTemplate $template): string => "{$template->type}:{$template->channel}");
        $rows = [];
        foreach ($this->catalog->types() as $type) {
            $states = [];
            foreach ($this->delivery->order() as $channel) {
                $states[$channel] = $this->state($type, $channel, $templates->get("{$type->code}:{$channel}"));
            }
            $rows[] = ['type' => $type->code, 'label' => (string) __($type->label), 'channels' => $states];
        }

        return $rows;
    }

    /**
     * Bật/tắt một ô, cho mọi ngôn ngữ của mẫu.
     *
     * @return bool false khi chưa có mẫu để bật
     */
    public function toggle(string $typeCode, string $channel, bool $on): bool
    {
        $type = $this->catalog->types()[$typeCode] ?? null;
        if ($type === null || ! in_array($channel, $this->delivery->order(), true)) {
            return false;
        }

        return DB::transaction(function () use ($type, $channel, $on): bool {
            $templates = NotificationTemplate::query()->where('type', $type->code)->where('channel', $channel)->lockForUpdate()->get();
            if ($templates->isEmpty() && ! isset($type->defaults[$channel])) {
                return false;
            }
            if ($templates->isEmpty()) {
                if ($on) {
                    return true; // đang dùng mẫu mặc định
                }
                $this->storeDefault($type, $channel);
            }
            foreach ($templates->where('active', ! $on) as $template) {
                $template->update(['active' => $on, 'lock_version' => $template->lock_version + 1]);
            }
            $this->audit->record('notification.channel.toggled', 'notification_template', null, ['type' => $type->code, 'channel' => $channel, 'on' => $on]);

            return true;
        });
    }

    /** Tắt loại tin đang dùng mẫu mặc định: ghi mẫu đó ra ở trạng thái tắt, bật lại hay sửa tiếp được ngay. */
    private function storeDefault(NotificationType $type, string $channel): void
    {
        $default = $type->defaults[$channel];
        $locale = StoreLocale::default();
        NotificationTemplate::query()->create([
            'type' => $type->code, 'channel' => $channel, 'locale' => $locale,
            'subject' => isset($default['subject']) ? __($default['subject'], [], $locale) : null,
            'body' => isset($default['body']) ? __($default['body'], [], $locale) : null,
            'meta' => $default['meta'] ?? null, 'active' => false,
        ]);
    }

    /**
     * @param  Collection<int, NotificationTemplate>|null  $templates
     * @return self::*
     */
    private function state(NotificationType $type, string $channel, ?Collection $templates): string
    {
        return match (true) {
            $templates === null => isset($type->defaults[$channel]) ? self::ON : self::MISSING,
            default => $templates->contains('active', true) ? self::ON : self::OFF,
        };
    }
}
