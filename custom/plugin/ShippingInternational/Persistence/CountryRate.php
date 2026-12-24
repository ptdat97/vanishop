<?php

declare(strict_types=1);

namespace Plugin\ShippingInternational\Persistence;

use Illuminate\Database\Eloquent\Model;
use Plugin\ShippingInternational\Domain\WeightBands;

/**
 * Bảng phí của một nước.
 *
 * @property int $id
 * @property string $country_code
 * @property string $currency_code
 * @property list<array{max_grams: int, fee: int}> $bands
 * @property int $lock_version
 */
final class CountryRate extends Model
{
    protected $table = 'plg_shipping_international_rates';

    protected $fillable = ['country_code', 'currency_code', 'bands', 'lock_version'];

    protected function casts(): array
    {
        return ['bands' => 'array', 'lock_version' => 'integer'];
    }

    public function weightBands(): WeightBands
    {
        return new WeightBands($this->bands);
    }
}
