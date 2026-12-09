<?php

declare(strict_types=1);

namespace Plugin\EInvoice\Contracts\Data;

/**
 * Người bán hoặc người mua trên hoá đơn. Người mua cá nhân không yêu cầu hoá đơn: `company` false, chỉ họ tên/SĐT/email.
 */
final readonly class InvoiceParty
{
    public function __construct(
        public string $name,
        public bool $company = false,
        public ?string $taxCode = null,
        public ?string $address = null,
        public ?string $email = null,
        public ?string $phone = null,
    ) {}

    /** @return array<string, scalar|null> */
    public function toArray(): array
    {
        return ['name' => $this->name, 'company' => $this->company, 'tax_code' => $this->taxCode, 'address' => $this->address, 'email' => $this->email, 'phone' => $this->phone];
    }

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        $text = fn (string $key): ?string => isset($data[$key]) && trim((string) $data[$key]) !== '' ? trim((string) $data[$key]) : null;

        return new self((string) ($data['name'] ?? ''), (bool) ($data['company'] ?? false), $text('tax_code'), $text('address'), $text('email'), $text('phone'));
    }
}
