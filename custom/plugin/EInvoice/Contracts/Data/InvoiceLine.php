<?php

declare(strict_types=1);

namespace Plugin\EInvoice\Contracts\Data;

use Modules\Shared\Domain\Money\Money;

/**
 * Dòng hoá đơn. Giá đã gồm thuế (bán lẻ): `total` = đơn giá × số lượng − chiết khấu; `tax` là thuế đã gồm trong `total`.
 * `kind`: `goods` (hàng), `fee` (phí dịch vụ — khắc tên, gói quà…), `shipping` (phí giao).
 */
final readonly class InvoiceLine
{
    public function __construct(
        public string $kind,
        public string $name,
        public string $unit,
        public int $quantity,
        public Money $unitPrice,
        public Money $discount,
        public Money $total,
        public int $taxRateBp,
        public Money $tax,
        public ?string $sku = null,
    ) {}

    /** @return array<string, scalar|null> */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind, 'name' => $this->name, 'unit' => $this->unit, 'quantity' => $this->quantity, 'sku' => $this->sku,
            'unit_price' => $this->unitPrice->amount, 'discount' => $this->discount->amount, 'total' => $this->total->amount,
            'tax_rate_bp' => $this->taxRateBp, 'tax' => $this->tax->amount,
        ];
    }

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data, string $currency): self
    {
        $money = fn (string $key): Money => Money::of((int) ($data[$key] ?? 0), $currency);

        return new self((string) $data['kind'], (string) $data['name'], (string) $data['unit'], (int) $data['quantity'], $money('unit_price'), $money('discount'),
            $money('total'), (int) $data['tax_rate_bp'], $money('tax'), isset($data['sku']) ? (string) $data['sku'] : null);
    }
}
