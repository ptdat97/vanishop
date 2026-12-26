<?php

declare(strict_types=1);

namespace Modules\Customer\Contracts\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Khách đồng ý phiên bản chính sách đang xem — `PUT /me/terms` và form Blade. */
final class AcceptTermsRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            // Phiên bản khách vừa đọc: đã có bản mới hơn thì từ chối, không ghi nhầm bản khách chưa thấy.
            'version' => ['required', 'integer', 'min:1'],
            'accept_terms' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['accept_terms.accepted' => __('customer::messages.terms_required_again')];
    }
}
