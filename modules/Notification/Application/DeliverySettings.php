<?php

declare(strict_types=1);

namespace Modules\Notification\Application;

use Modules\Identity\Contracts\AuditLogger;
use Modules\Shared\Contracts\Settings;

/**
 * Cách gửi khi một tin có nhiều kênh dùng được (Admin → Thông báo → Kênh gửi): gửi mọi kênh, hoặc lần lượt theo thứ tự
 * ưu tiên và chỉ sang kênh sau khi kênh trước không gửi được.
 */
final class DeliverySettings
{
    public const string ALL = 'all';

    public const string FIRST = 'first';

    private const string KEY = 'notification.delivery';

    public function __construct(
        private readonly Settings $settings,
        private readonly ChannelRegistry $channels,
        private readonly AuditLogger $audit,
    ) {}

    public function mode(): string
    {
        return ($this->state()['mode'] ?? null) === self::FIRST ? self::FIRST : self::ALL;
    }

    /**
     * Mã các kênh đang có hiệu lực theo thứ tự ưu tiên; kênh chưa từng xếp thứ tự (plugin mới bật) đứng cuối.
     *
     * @return list<string>
     */
    public function order(): array
    {
        $available = array_map(strval(...), array_keys($this->channels->all()));
        $saved = array_values(array_intersect(array_map(strval(...), (array) ($this->state()['order'] ?? [])), $available));

        return [...$saved, ...array_values(array_diff($available, $saved))];
    }

    /**
     * @param  list<string>  $order
     */
    public function save(string $mode, array $order): void
    {
        // Kênh của plugin đang tắt không có trong form: giữ vị trí cũ của nó ở cuối để bật lại không mất.
        $previous = array_map(strval(...), (array) ($this->state()['order'] ?? []));
        $state = ['mode' => $mode, 'order' => array_values(array_unique([...$order, ...$previous]))];
        $this->settings->set('core', self::KEY, $state);
        $this->audit->record('notification.delivery.updated', 'setting', null, $state);
    }

    /**
     * @return array<string, mixed>
     */
    private function state(): array
    {
        return (array) $this->settings->get('core', self::KEY, []);
    }
}
