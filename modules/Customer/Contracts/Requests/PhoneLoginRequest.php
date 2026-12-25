<?php

declare(strict_types=1);

namespace Modules\Customer\Contracts\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Mã đăng nhập — `POST /auth/phone/login` và form Blade; Blade giữ `challenge_id` trong phiên nên không bắt buộc ở đây. */
final class PhoneLoginRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'challenge_id' => ['nullable', 'string', 'size:26'],
            'code' => ['required', 'string', 'max:10'],
            'device' => ['nullable', 'string', 'max:64'],
            'cart_id' => ['nullable', 'string', 'size:26'],
        ];
    }
}
