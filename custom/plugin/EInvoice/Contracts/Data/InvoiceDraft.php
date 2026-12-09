<?php

declare(strict_types=1);

namespace Plugin\EInvoice\Contracts\Data;

use Modules\Shared\Domain\Money\Money;

/**
 * Dữ liệu gửi nhà cung cấp. `reference` là khoá idempotent: gửi lại cùng `reference` không được phát hành hoá đơn thứ hai.
 * `kind`: `original` | `adjustment` (điều chỉnh giảm khi trả hàng) | `replacement`.
 */
final readonly class InvoiceDraft
{
    public const string ORIGINAL = 'original';

    public const string ADJUSTMENT = 'adjustment';

    public const string REPLACEMENT = 'replacement';

    /**
     * @param  list<InvoiceLine>  $lines
     */
    public function __construct(
        public string $reference,
        public string $kind,
        public string $orderNumber,
        public InvoiceParty $issuer,
        public InvoiceParty $buyer,
        public array $lines,
        public string $currencyCode,
        public Money $total,
        public Money $tax,
        public string $issueDate,
        public ?string $templateCode = null,
        public ?string $series = null,
        public ?string $note = null,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'reference' => $this->reference, 'kind' => $this->kind, 'order_number' => $this->orderNumber,
            'issuer' => $this->issuer->toArray(), 'buyer' => $this->buyer->toArray(),
            'lines' => array_map(fn (InvoiceLine $line): array => $line->toArray(), $this->lines),
            'currency' => $this->currencyCode, 'total' => $this->total->amount, 'tax' => $this->tax->amount, 'issue_date' => $this->issueDate,
            'template_code' => $this->templateCode, 'series' => $this->series, 'note' => $this->note,
        ];
    }

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        $currency = (string) $data['currency'];

        return new self((string) $data['reference'], (string) $data['kind'], (string) $data['order_number'], InvoiceParty::fromArray((array) $data['issuer']),
            InvoiceParty::fromArray((array) $data['buyer']), array_map(fn (array $line): InvoiceLine => InvoiceLine::fromArray($line, $currency), array_values((array) $data['lines'])),
            $currency, Money::of((int) $data['total'], $currency), Money::of((int) $data['tax'], $currency), (string) $data['issue_date'],
            $data['template_code'] ?? null, $data['series'] ?? null, $data['note'] ?? null);
    }
}
