<?php

declare(strict_types=1);

namespace Plugin\EInvoice\Persistence;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Nhật ký phát hành hoá đơn (chỉ insert).
 *
 * @property int $id
 * @property int $invoice_id
 * @property string $type
 * @property string|null $message
 * @property string|null $actor
 * @property CarbonImmutable $created_at
 */
final class InvoiceEvent extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'plg_einvoice_events';

    protected $fillable = ['invoice_id', 'type', 'message', 'actor'];

    protected function casts(): array
    {
        return ['invoice_id' => 'integer', 'created_at' => 'immutable_datetime'];
    }
}
