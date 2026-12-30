<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Storefront\Application\CartLink;

/**
 * Tham số của link giỏ dựng sẵn — một hợp đồng cho lệnh xem và lệnh thêm, ở cả Blade và Storefront API: `items` =
 * `<variant>:<số lượng>` cách nhau bằng dấu phẩy (thiếu số lượng = 1), `voucher` tuỳ chọn.
 */
final class CartLinkRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'string', 'max:300', 'regex:/^[1-9]\d{0,17}(:[1-9]\d{0,2})?(,[1-9]\d{0,17}(:[1-9]\d{0,2})?)*$/D'],
            'voucher' => ['nullable', 'string', 'max:64'],
        ];
    }

    /**
     * @return list<\Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && count($this->parsed((string) $this->input('items'))) > CartLink::MAX_ITEMS) {
                $validator->errors()->add('items', __('storefront::messages.cart_link_invalid'));
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $invalid = __('storefront::messages.cart_link_invalid');

        return ['items.required' => $invalid, 'items.string' => $invalid, 'items.max' => $invalid, 'items.regex' => $invalid];
    }

    /**
     * @return array<int, int> variant id => số lượng; SKU lặp lại trong link được cộng dồn
     */
    public function quantities(): array
    {
        return $this->parsed((string) $this->validated('items'));
    }

    public function voucher(): ?string
    {
        $code = trim((string) $this->validated('voucher'));

        return $code === '' ? null : $code;
    }

    /** Link hỏng (bị cắt khi chép): về trang giỏ kèm câu báo, không quay lại chính link đó. */
    protected function getRedirectUrl(): string
    {
        if ($this->routeIs('api.*')) {
            return parent::getRedirectUrl();
        }
        $this->session()->flash('error', __('storefront::messages.cart_link_invalid'));

        return LocalizedUrls::route('storefront.cart');
    }

    /**
     * @return array<int, int>
     */
    private function parsed(string $items): array
    {
        $quantities = [];
        foreach (explode(',', $items) as $item) {
            [$id, $quantity] = [...explode(':', $item), '1'];
            $quantities[(int) $id] = ($quantities[(int) $id] ?? 0) + (int) $quantity;
        }

        return $quantities;
    }
}
