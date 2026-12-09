<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Cart\Contracts\Carts;

/**
 * Đặt mã giảm giá của giỏ — Storefront API `PUT /carts/{id}/vouchers` (`voucher_codes[]`: cả danh sách) và ô mã của Blade
 * `POST /gio-hang/ma-giam-gia` (ADR-044 §2, §5). Blade (0.5.194, tối đa một mã mỗi loại): `code` thêm một mã (`replace`: mã
 * đang gắn khách chủ động đổi sang `code`), `remove` bỏ một mã, `code` rỗng không kèm `remove` = bỏ hết.
 */
final class CartVouchersRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (! $this->has('voucher_codes')) {
            $code = trim((string) $this->input('code', ''));
            $this->merge(['voucher_codes' => $code === '' ? [] : [$code]]);
        }
    }

    /** Ô mã của Blade (`POST /gio-hang/ma-giam-gia`), không phải Storefront API. */
    private function fromBlade(): bool
    {
        return ! $this->routeIs('api.*');
    }

    /** Mã cần bỏ (Blade). */
    public function removing(): ?string
    {
        $code = trim((string) ($this->validated()['remove'] ?? ''));

        return $code === '' ? null : $code;
    }

    /** Mã đang gắn được đổi sang `code` (Blade, nút "Đổi sang mã này"). */
    public function replacing(): ?string
    {
        $code = trim((string) ($this->validated()['replace'] ?? ''));

        return $code === '' ? null : $code;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'voucher_codes' => ['present', 'array', 'max:'.Carts::MAX_VOUCHER_CODES],
            'voucher_codes.*' => ['string', 'max:64'],
            // Chỉ ô mã của Blade (API đặt cả danh sách bằng `voucher_codes`).
            ...($this->fromBlade() ? ['remove' => ['nullable', 'string', 'max:64'], 'replace' => ['nullable', 'string', 'max:64']] : []),
        ];
    }

    /**
     * @return list<string>
     */
    public function codes(): array
    {
        return array_values(array_map('strval', (array) $this->validated('voucher_codes')));
    }
}
