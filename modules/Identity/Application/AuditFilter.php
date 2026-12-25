<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Modules\Shared\Context\ActorType;
use Modules\Shared\Support\StoreClock;

/**
 * Bộ lọc của màn Nhật ký thao tác, đọc từ query string; giá trị lạ bị bỏ qua.
 */
final readonly class AuditFilter
{
    public const string EVERYONE = 'all';

    private function __construct(
        /** Rỗng = mọi nhân viên; `all`; mã `ActorType`; hoặc id nhân viên. */
        public string $actor,
        public string $action,
        public string $subjectType,
        public string $subject,
        public ?string $from,
        public ?string $to,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $text = fn (string $key): string => is_string($value = $request->query($key)) ? trim($value) : '';
        $actor = $text('actor');
        $known = $actor === self::EVERYONE || ctype_digit($actor) || ActorType::tryFrom($actor) !== null;

        return new self($known ? $actor : '', $text('action'), $text('subject_type'), $text('subject'), self::date($text('from')), self::date($text('to')));
    }

    public function actorType(): ?ActorType
    {
        return $this->actor === self::EVERYONE ? null : ActorType::tryFrom($this->actor) ?? ActorType::Staff;
    }

    public function staffId(): ?int
    {
        return ctype_digit($this->actor) ? (int) $this->actor : null;
    }

    /** Đầu ngày "từ" theo giờ cửa hàng, đổi sang UTC. */
    public function since(): ?string
    {
        return $this->from === null ? null : StoreClock::fromInput($this->from)->toDateTimeString();
    }

    /** Đầu ngày kế tiếp ngày "đến" theo giờ cửa hàng, đổi sang UTC (không lấy mốc này). */
    public function before(): ?string
    {
        return $this->to === null ? null : StoreClock::fromInput(CarbonImmutable::parse($this->to)->addDay()->toDateString())->toDateTimeString();
    }

    /**
     * @return array{actor: string|null, action: string|null, subject_type: string|null, subject: string, from: string|null, to: string|null}
     */
    public function toArray(): array
    {
        return [
            'actor' => $this->actor ?: null,
            'action' => $this->action ?: null,
            'subject_type' => $this->subjectType ?: null,
            'subject' => $this->subject,
            'from' => $this->from,
            'to' => $this->to,
        ];
    }

    private static function date(string $value): ?string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) === 1 && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : null;
    }
}
