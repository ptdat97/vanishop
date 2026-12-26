<?php

declare(strict_types=1);

namespace Modules\Customer\Contracts\Data;

use DateTimeInterface;
use Modules\Shared\Contracts\PluginApi;

/**
 * Một dòng trong bản sao dữ liệu cá nhân (`PersonalDataProvider`): chữ đã dịch, khách đọc được.
 */
#[PluginApi]
final readonly class PersonalDataEntry
{
    public function __construct(
        public string $item,
        public string $content,
        public ?DateTimeInterface $at = null,
    ) {}

    /**
     * Ghép các phần có nội dung thành một dòng.
     *
     * @param  list<string|null>  $parts
     */
    public static function of(string $item, array $parts, ?DateTimeInterface $at = null): self
    {
        return new self($item, implode(' · ', array_filter($parts, fn (?string $part): bool => $part !== null && $part !== '')), $at);
    }
}
