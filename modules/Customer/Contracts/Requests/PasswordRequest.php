<?php

declare(strict_types=1);

namespace Modules\Customer\Contracts\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Customer\Contracts\CustomerRejected;
use Modules\Customer\Contracts\CustomerSessions;

/**
 * Đặt/đổi mật khẩu khách — một hợp đồng đầu vào cho Storefront API (`PUT /me/password`) và form của Blade (ADR-044 §2).
 * Khách đã có mật khẩu thì phải nhập mật khẩu hiện tại (AuthService vẫn kiểm đúng/sai).
 */
final class PasswordRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $customer = $this->attributes->get(CustomerSessions::REQUEST_ATTRIBUTE) ?? throw CustomerRejected::unauthenticated();
        $hasPassword = data_get($customer, 'password') !== null;

        return [
            'current_password' => [$hasPassword ? 'required' : 'nullable', 'string', 'max:200'],
            'password' => ['required', 'string', 'min:8', 'max:200', 'confirmed'],
        ];
    }
}
