<?php

declare(strict_types=1);

namespace Modules\Customer\Contracts\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Modules\Shared\Contracts\ShippingAddresses;
use Modules\Shared\Support\Phones;

/**
 * Hợp đồng đầu vào DUY NHẤT của sổ địa chỉ khách cho mọi kênh (ADR-044 §2): Storefront API `POST/PATCH /me/addresses` và
 * form địa chỉ của Blade. `country_code` trống = nước của cửa hàng. Nước có danh mục địa giới (vd. `vani.provinces-vn`) → bắt buộc mã
 * vùng, mã thành phố, tên lấy theo danh mục; không có → nhập tay, trường bắt buộc theo nước. `PATCH` của API là sửa một phần (trường
 * không gửi giữ nguyên); form Blade luôn gửi đủ.
 */
final class AddressRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $required = $this->partial() ? 'sometimes' : 'required';
        // Sửa một phần không gửi nước: nước nằm ở địa chỉ đã lưu, AddressBook kiểm lại số theo nước đó.
        $savedCountry = $this->partial() && ! $this->filled('country_code');
        $addresses = $this->container->make(ShippingAddresses::class);
        $country = $addresses->country(['country_code' => is_string($this->input('country_code')) ? $this->input('country_code') : '']);
        $format = $addresses->format($country);
        $code = $format['directory'] ? $required : 'nullable';

        return [
            'label' => ['nullable', 'string', 'max:32'],
            'full_name' => [$required, 'string', 'max:120'],
            'phone' => [$required, 'string', 'max:20', fn (string $attribute, mixed $value, Closure $fail) => ($savedCountry ? Phones::recognize((string) $value) : Phones::parse((string) $value, $country)) === null ? $fail(__('customer::messages.phone_invalid')) : null],
            'country_code' => ['nullable', 'string', 'size:2'],
            // Có danh mục: mã bắt buộc, tên lấy theo mã. Sửa một phần không gửi nước: AddressBook kiểm theo nước đã lưu.
            'region_code' => [$code, 'string', 'max:16'],
            'region' => [! $format['directory'] && $format['region_required'] && ! $savedCountry ? $required : 'nullable', 'string', 'max:120'],
            'city_code' => [$code, 'string', 'max:16'],
            'city' => [$format['directory'] || $savedCountry ? 'nullable' : $required, 'string', 'max:120'],
            'postal_code' => [$format['postal_code_required'] && ! $savedCountry ? $required : 'nullable', 'string', 'max:16'],
            'street_line' => [$required, 'string', 'max:255'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }

    /** Sửa một phần: `PATCH` của Storefront API. */
    public function partial(): bool
    {
        return $this->isMethod('PATCH');
    }

    /**
     * Dữ liệu cho `CustomerAccounts::addAddress()/updateAddress()`. Sửa một phần chỉ gồm trường đã gửi; còn lại đủ trường (`is_default` theo
     * ô chọn).
     *
     * @return array<string, mixed>
     */
    public function toAddressData(): array
    {
        $data = $this->validated();
        if (array_key_exists('is_default', $data) || ! $this->partial()) {
            $data['is_default'] = $this->boolean('is_default');
        }

        return $data;
    }
}
