<?php

declare(strict_types=1);

namespace Plugin\EInvoice\Persistence;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Plugin\EInvoice\Contracts\Data\IssuedInvoice;
use Plugin\EInvoice\Domain\InvoiceStatus;

/**
 * Hoá đơn điện tử của đơn (gốc, điều chỉnh, thay thế).
 *
 * @property int $id
 * @property int $order_id
 * @property string $order_public_id
 * @property string $order_number
 * @property string $kind
 * @property int|null $parent_id
 * @property int|null $return_id
 * @property string $reference
 * @property string|null $provider
 * @property InvoiceStatus $status
 * @property array<string, mixed> $buyer
 * @property array<string, mixed>|null $draft
 * @property string|null $template_code
 * @property string|null $series
 * @property string|null $number
 * @property string|null $lookup_code
 * @property string|null $lookup_url
 * @property string|null $authority_code
 * @property CarbonImmutable|null $issued_at
 * @property int $total_amount
 * @property int $tax_amount
 * @property int $attempts
 * @property CarbonImmutable|null $next_attempt_at
 * @property string|null $error
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Invoice|null $parent
 */
final class Invoice extends Model
{
    protected $table = 'plg_einvoice_invoices';

    protected $fillable = [
        'order_id', 'order_public_id', 'order_number', 'kind', 'parent_id', 'return_id', 'reference', 'provider', 'status', 'buyer', 'draft', 'template_code', 'series', 'number',
        'lookup_code', 'lookup_url', 'authority_code', 'issued_at', 'total_amount', 'tax_amount', 'attempts', 'next_attempt_at', 'error',
    ];

    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'parent_id' => 'integer',
            'return_id' => 'integer',
            'status' => InvoiceStatus::class,
            'buyer' => 'array',
            'draft' => 'array',
            'issued_at' => 'immutable_datetime',
            'total_amount' => 'integer',
            'tax_amount' => 'integer',
            'attempts' => 'integer',
            'next_attempt_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<InvoiceEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(InvoiceEvent::class, 'invoice_id')->orderBy('id');
    }

    public function issued(): IssuedInvoice
    {
        return new IssuedInvoice((string) $this->provider, (string) $this->number, $this->template_code, $this->series, $this->lookup_code, $this->lookup_url,
            $this->authority_code, $this->issued_at?->toIso8601String());
    }

    /** "1C26TAA 0000123" — ký hiệu + số như in trên hoá đơn. */
    public function label(): string
    {
        return trim(($this->template_code ?? '').($this->series ?? '').' '.($this->number ?? ''));
    }
}
