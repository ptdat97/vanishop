<?php

declare(strict_types=1);

namespace Modules\Ordering\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Shared\Contracts\ShippingAddresses;
use Modules\Shared\Support\ContactMask;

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
        $format = $addresses->format($addresses->country($order instanceof Order ? $order->shipping_address : []));
        // Có danh mục địa giới: bắt buộc mã, tên lấy theo mã. Không có: nhập tay.
        $code = $format['directory'] ? 'required' : 'nullable';

        return [
            'region_code' => [$code, 'string', 'max:16'],
            'region' => [! $format['directory'] && $format['region_required'] ? 'required' : 'nullable', 'string', 'max:120'],
            'city_code' => [$code, 'string', 'max:16'],
            'city' => [$format['directory'] ? 'nullable' : 'required', 'string', 'max:120'],
            'postal_code' => [$format['postal_code_required'] ? 'required' : 'nullable', 'string', 'max:16'],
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
