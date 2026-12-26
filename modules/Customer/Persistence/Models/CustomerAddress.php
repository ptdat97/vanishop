<?php

declare(strict_types=1);

namespace Modules\Customer\Persistence\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Shared\Support\AddressLines;

/**
 * @property int $id
 * @property int $customer_id
 * @property string|null $label
 * @property string $full_name
 * @property string $phone
 * @property string|null $region_code
 * @property string|null $region
 * @property string|null $city_code
 * @property string|null $city
 * @property string $street_line
 * @property string $country_code
 * @property string|null $postal_code
 * @property bool $is_default
 */
final class CustomerAddress extends Model
{
    protected $fillable = ['customer_id', 'label', 'full_name', 'phone', 'country_code', 'region_code', 'region', 'city_code', 'city', 'postal_code', 'street_line', 'is_default'];

    protected function casts(): array
    {
        return ['customer_id' => 'integer', 'is_default' => 'boolean'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toView(): array
    {
        $address = [
            'id' => $this->id, 'label' => $this->label, 'full_name' => $this->full_name, 'phone' => $this->phone,
            'country_code' => $this->country_code, 'region_code' => $this->region_code, 'region' => $this->region,
            'city_code' => $this->city_code, 'city' => $this->city, 'postal_code' => $this->postal_code, 'street_line' => $this->street_line,
            'is_default' => $this->is_default,
        ];

        return [...$address, 'formatted' => AddressLines::inline($address)];
    }
}
