<?php

declare(strict_types=1);

namespace Modules\Customer\Contracts\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** SĐT nhận mã đăng nhập — `POST /auth/phone/code` và form Blade (ADR-044 §2). Số sai → `customer.phone_invalid`. */
final class PhoneCodeRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:20'],
        ];
    }
}
