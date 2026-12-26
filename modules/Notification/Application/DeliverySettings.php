<?php

declare(strict_types=1);

namespace Modules\Notification\Application;

use Modules\Identity\Contracts\AuditLogger;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\StoreClock;

/**
 * Cách gửi khi một tin có nhiều kênh dùng được (Admin → Thông báo → Kênh gửi): gửi mọi kênh, hoặc lần lượt theo thứ tự
 * ưu tiên và chỉ sang kênh sau khi kênh trước không gửi được. Kèm khung giờ được gửi tin quảng cáo.
 */
final class DeliverySettings
{
    public const string ALL = 'all';

    public const string FIRST = 'first';

    /** Khung giờ mặc định của tin quảng cáo (khoản 6 Điều 13 Nghị định 91/2020: tin nhắn từ 07 đến 22 giờ). */
    public const array DEFAULT_MARKETING_HOURS = ['from' => '07:00', 'to' => '22:00'];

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
     * Khung giờ được gửi tin quảng cáo, theo giờ cửa hàng (`H:i`).
     *
     * @return array{from: string, to: string}
     */
    public function marketingHours(): array
    {
        $hours = (array) ($this->state()['marketing_hours'] ?? []);

        return isset($hours['from'], $hours['to']) ? ['from' => (string) $hours['from'], 'to' => (string) $hours['to']] : self::DEFAULT_MARKETING_HOURS;
    }

    public function marketingAllowedNow(): bool
    {
        $now = StoreClock::now();
        $hours = $this->marketingHours();

        return $now >= $now->modify($hours['from']) && $now < $now->modify($hours['to']);
    }

    /**
     * @param  list<string>  $order
     * @param  array{from: string, to: string}|null  $marketingHours  null = giữ khung giờ đang lưu
     */
    public function save(string $mode, array $order, ?array $marketingHours = null): void
    {
        // Kênh của plugin đang tắt không có trong form: giữ vị trí cũ của nó ở cuối để bật lại không mất.
        $previous = array_map(strval(...), (array) ($this->state()['order'] ?? []));
        $state = ['mode' => $mode, 'order' => array_values(array_unique([...$order, ...$previous])), 'marketing_hours' => $marketingHours ?? $this->marketingHours()];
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
