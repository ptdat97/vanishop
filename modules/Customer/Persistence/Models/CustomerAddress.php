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
 * @property string $province_code
 * @property string $province_name
 * @property string $ward_code
 * @property string $ward_name
 * @property string $street_line
 * @property string $country_code
 * @property string|null $city
 * @property string|null $region
 * @property string|null $postal_code
 * @property bool $is_default
 */
final class CustomerAddress extends Model
{
    protected $fillable = ['customer_id', 'label', 'full_name', 'phone', 'province_code', 'province_name', 'ward_code', 'ward_name', 'street_line', 'country_code', 'city', 'region', 'postal_code', 'is_default'];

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
            'province_code' => $this->province_code, 'province_name' => $this->province_name,
            'ward_code' => $this->ward_code, 'ward_name' => $this->ward_name, 'street_line' => $this->street_line,
            'country_code' => $this->country_code, 'city' => $this->city, 'region' => $this->region, 'postal_code' => $this->postal_code,
            'is_default' => $this->is_default,
        ];

        return [...$address, 'formatted' => AddressLines::inline($address)];
    }
}
