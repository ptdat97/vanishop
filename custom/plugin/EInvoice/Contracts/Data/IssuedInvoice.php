<?php

declare(strict_types=1);

namespace Plugin\EInvoice\Contracts\Data;

/**
 * Hoá đơn đã phát hành: ký hiệu mẫu, ký hiệu, số; mã tra cứu + URL tra cứu cho khách; mã của cơ quan thuế (nếu có).
 */
final readonly class IssuedInvoice
{
    public function __construct(
        public string $provider,
        public string $number,
        public ?string $templateCode = null,
        public ?string $series = null,
        public ?string $lookupCode = null,
        public ?string $lookupUrl = null,
        public ?string $authorityCode = null,
        public ?string $issuedAt = null,
    ) {}
}
