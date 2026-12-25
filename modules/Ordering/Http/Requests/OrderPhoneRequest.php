<?php

declare(strict_types=1);

namespace Modules\Ordering\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Modules\Ordering\Contracts\Data\OrderPermissions;

final class OrderPhoneRequest extends FormRequest
{
    /** Form hiện số đang lưu, nên cần cả quyền xem liên hệ của khách. */
    public function authorize(): bool
    {
        return Gate::allows('orders.manage') && Gate::allows(OrderPermissions::CUSTOMER_CONTACTS);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:20'],
            'reason' => ['required', 'string', 'max:255'],
            'lock_version' => ['required', 'integer', 'min:0'],
        ];
    }
}
