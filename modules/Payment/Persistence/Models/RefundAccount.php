<?php

declare(strict_types=1);

namespace Modules\Payment\Persistence\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Payment\Contracts\Data\RefundAccountData;

/**
 * @property int $id
 * @property int $order_id
 * @property string $bank_name
 * @property string $account_number
 * @property string $account_holder
 * @property string $source customer | staff
 * @property Carbon|null $updated_at
 */
final class RefundAccount extends Model
{
    protected $fillable = ['order_id', 'bank_name', 'account_number', 'account_holder', 'source'];

    protected $hidden = ['account_number', 'account_holder'];

    public function toData(): RefundAccountData
    {
        return new RefundAccountData($this->bank_name, $this->account_number, $this->account_holder);
    }

    protected function casts(): array
    {
        return ['order_id' => 'integer', 'account_number' => 'encrypted', 'account_holder' => 'encrypted'];
    }
}
