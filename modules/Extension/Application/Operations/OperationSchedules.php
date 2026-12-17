<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Operations;

use Carbon\CarbonImmutable;
use Cron\CronExpression;
use Illuminate\Console\Application as Artisan;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Str;

/**
 * Lịch chạy của tác vụ vận hành, đọc từ scheduler (một nguồn sự thật: module không khai lịch lần hai). Một tác vụ có thể
 * không có lịch (chỉ chạy tay) hoặc có lịch chỉ đăng ký theo cấu hình (vd. Pulse qua Redis).
 */
final class OperationSchedules
{
    /** @var array<string, Event>|null dòng lệnh => sự kiện lịch */
    private ?array $events = null;

    public function __construct(private readonly Application $app) {}

    public function event(string $command): ?Event
    {
        return $this->events()[$command] ?? null;
    }

    /**
     * Khoảng cách giữa hai lượt chạy (phút); null khi không có lịch.
     */
    public function intervalMinutes(string $command): ?int
    {
        $event = $this->event($command);
        if ($event === null) {
            return null;
        }
        $cron = new CronExpression($event->expression);
        $now = CarbonImmutable::now(self::timezone($event));
        $next = $cron->getNextRunDate($now);
        $after = $cron->getNextRunDate($next);

        return max(1, intdiv($after->getTimestamp() - $next->getTimestamp(), 60));
    }

    /**
     * Mô tả lịch để hiển thị: `['kind' => 'minutes', 'value' => 5]`, `['kind' => 'daily', 'value' => '03:30']`… Giờ theo
     * múi giờ của lịch (múi giờ cửa hàng).
     *
     * @return array{kind: 'every_minute'|'minutes'|'hourly'|'hourly_at'|'daily'|'cron', value: int|string|null}|null
     */
    public function describe(string $command): ?array
    {
        $event = $this->event($command);
        if ($event === null) {
            return null;
        }
        $parts = explode(' ', $event->expression);
        if (count($parts) !== 5 || array_slice($parts, 2) !== ['*', '*', '*']) {
            return ['kind' => 'cron', 'value' => $event->expression];
        }
        [$minute, $hour] = $parts;

        return match (true) {
            $minute === '*' && $hour === '*' => ['kind' => 'every_minute', 'value' => null],
            preg_match('/^\*\/(\d+)$/', $minute, $step) === 1 && $hour === '*' => ['kind' => 'minutes', 'value' => (int) $step[1]],
            $minute === '0' && $hour === '*' => ['kind' => 'hourly', 'value' => null],
            ctype_digit($minute) && $hour === '*' => ['kind' => 'hourly_at', 'value' => (int) $minute],
            ctype_digit($minute) && ctype_digit($hour) => ['kind' => 'daily', 'value' => sprintf('%02d:%02d', (int) $hour, (int) $minute)],
            default => ['kind' => 'cron', 'value' => $event->expression],
        };
    }

    /**
     * Lượt chạy theo lịch gần nhất đã đến hạn trước `$now - $graceMinutes`: tác vụ chưa bắt đầu từ thời điểm này là trễ lịch.
     */
    public function lastDueBefore(string $command, CarbonImmutable $now, int $graceMinutes): ?CarbonImmutable
    {
        $event = $this->event($command);
        if ($event === null) {
            return null;
        }
        $reference = $now->subMinutes($graceMinutes)->setTimezone(self::timezone($event));

        return CarbonImmutable::instance((new CronExpression($event->expression))->getPreviousRunDate($reference, 0, true));
    }

    /**
     * @return array<string, Event>
     */
    private function events(): array
    {
        if ($this->events !== null) {
            return $this->events;
        }
        $prefix = Artisan::artisanBinary().' ';
        $this->events = [];
        foreach ($this->app->make(Schedule::class)->events() as $event) {
            if (! is_string($event->command) || ! str_contains($event->command, $prefix)) {
                continue;
            }
            $this->events[trim(Str::after($event->command, $prefix))] ??= $event;
        }

        return $this->events;
    }

    private static function timezone(Event $event): string
    {
        $timezone = $event->timezone ?? config('app.schedule_timezone') ?? config('app.timezone');

        return $timezone instanceof \DateTimeZone ? $timezone->getName() : (string) $timezone;
    }
}
