<?php

declare(strict_types=1);

namespace Modules\Ordering\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Shared\Contracts\ShippingAddresses;
use Modules\Shared\Support\ContactMask;
use Modules\Shared\Support\Countries;

final class ShippingAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('orders.manage');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(ShippingAddresses $addresses): array
    {
        $order = $this->route('order');
        // Đổi địa chỉ giữ nguyên nước của đơn, nên trường bắt buộc theo nước đó.
        $international = $order instanceof Order && $addresses->country($order->shipping_address) !== Countries::store();
        // Có danh mục địa giới: bắt buộc mã, tên lấy theo mã. Không có: bắt buộc tên nhập tay.
        $directory = $addresses->directory() !== null;
        $code = ! $international && $directory ? 'required' : 'nullable';
        $name = ! $international && ! $directory ? 'required' : 'nullable';

        return [
            'province_code' => [$code, 'string', 'max:16'],
            'province_name' => [$name, 'string', 'max:120'],
            'ward_code' => [$code, 'string', 'max:16'],
            'ward_name' => [$name, 'string', 'max:120'],
            'city' => [$international ? 'required' : 'nullable', 'string', 'max:120'],
            'region' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:16'],
            // Người không có `customers.pii` chỉ thấy bản che: không được lưu đè lên số nhà thật (L149).
            'street_line' => ['required', 'string', 'max:255', Rule::notIn([ContactMask::HIDDEN])],
            'reason' => ['required', 'string', 'max:255'],
            'lock_version' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['street_line.not_in' => __('ordering::messages.street_line_hidden')];
    }
}
