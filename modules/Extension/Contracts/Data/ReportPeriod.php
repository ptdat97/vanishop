<?php

declare(strict_types=1);

namespace Modules\Extension\Contracts\Data;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Modules\Shared\Contracts\PluginApi;
use Modules\Shared\Support\StoreClock;

/**
 * Khoảng thời gian báo cáo [from, to) theo múi giờ cửa hàng. Core dựng từ lựa chọn trên Admin.
 */
#[PluginApi]
final readonly class ReportPeriod
{
    /**
     * @deprecated 0.3.41 — múi giờ lấy từ cấu hình cửa hàng (`vanishop.locale.timezone`); không truyền `$timezone` là
     * dùng giá trị đó. Gỡ ở 1.0.
     */
    #[\Deprecated(message: 'múi giờ lấy từ cấu hình cửa hàng (vanishop.locale.timezone); gỡ ở Extension API 2.0', since: '0.3.41')]
    public const string TIMEZONE = 'Asia/Ho_Chi_Minh';

    public string $timezone;

    public const array PRESETS = ['today' => 'extension::texts.report_period.today', '7d' => 'extension::texts.report_period.text_7_days', '30d' => 'extension::texts.report_period.text_30_days', 'this_month' => 'extension::texts.report_period.month', 'last_month' => 'extension::texts.report_period.previous_month', 'custom' => 'extension::texts.report_period.custom'];

    public function __construct(
        public DateTimeImmutable $from,
        public DateTimeImmutable $to,
        public string $preset = 'custom',
        ?string $timezone = null,
    ) {
        $this->timezone = $timezone ?? StoreClock::timezone();
        if ($to <= $from) {
            throw new InvalidArgumentException('Ngày kết thúc phải sau ngày bắt đầu.');
        }
    }

    /**
     * `custom`: `$start`/`$end` là ngày Y-m-d (bao gồm cả ngày kết thúc).
     */
    public static function fromPreset(string $preset, ?string $start = null, ?string $end = null, ?DateTimeImmutable $now = null, ?string $timezone = null): self
    {
        $timezone ??= StoreClock::timezone();
        $zone = new DateTimeZone($timezone);
        // CarbonImmutable::now() theo đồng hồ của ứng dụng (test cố định được giờ).
        $today = DateTimeImmutable::createFromInterface($now ?? CarbonImmutable::now())->setTimezone($zone)->setTime(0, 0);

        return match ($preset) {
            'today' => new self($today, $today->modify('+1 day'), $preset, $timezone),
            '7d' => new self($today->modify('-6 days'), $today->modify('+1 day'), $preset, $timezone),
            '30d' => new self($today->modify('-29 days'), $today->modify('+1 day'), $preset, $timezone),
            'this_month' => new self($today->modify('first day of this month'), $today->modify('+1 day'), $preset, $timezone),
            'last_month' => new self($today->modify('first day of last month'), $today->modify('first day of this month'), $preset, $timezone),
            'custom' => self::custom($start, $end, $zone, $timezone),
            default => throw new InvalidArgumentException("Khoảng thời gian [{$preset}] không hợp lệ."),
        };
    }

    private static function custom(?string $start, ?string $end, DateTimeZone $zone, string $timezone): self
    {
        $from = $start === null ? false : DateTimeImmutable::createFromFormat('!Y-m-d', $start, $zone);
        $to = $end === null ? false : DateTimeImmutable::createFromFormat('!Y-m-d', $end, $zone);
        if ($from === false || $to === false) {
            throw new InvalidArgumentException('Ngày phải theo dạng YYYY-MM-DD.');
        }

        return new self($from, $to->modify('+1 day'), 'custom', $timezone);
    }

    /** Ngày cuối (bao gồm), Y-m-d. */
    public function lastDay(): string
    {
        return $this->to->modify('-1 second')->format('Y-m-d');
    }

    public function days(): int
    {
        return (int) $this->from->diff($this->to)->days;
    }

    /**
     * @return array{preset: string, start: string, end: string}
     */
    public function toArray(): array
    {
        return ['preset' => $this->preset, 'start' => $this->from->format('Y-m-d'), 'end' => $this->lastDay()];
    }
}
