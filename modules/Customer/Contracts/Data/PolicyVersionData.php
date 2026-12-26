<?php

declare(strict_types=1);

namespace Modules\Customer\Contracts\Data;

/**
 * Một phiên bản điều khoản và chính sách đã công bố. `documents` là bản chụp theo ngôn ngữ; `html` null = tài liệu chỉ có link.
 */
final readonly class PolicyVersionData
{
    /**
     * @param  array<string, list<array{label: string, url: string, html: ?string}>>  $documents
     */
    public function __construct(
        public int $number,
        public bool $important,
        public ?string $note,
        public string $publishedAt,
        public array $documents,
    ) {}
}
