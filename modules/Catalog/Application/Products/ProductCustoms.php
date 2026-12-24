<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Products;

use Illuminate\Validation\Rule;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Shared\Support\Countries;

/**
 * Dữ liệu hải quan nhập ở form sản phẩm, thao tác hàng loạt và file sản phẩm; null = chưa nhập. Luật của từng ô nằm ở đây để
 * ba nơi nhập cùng nhận và cùng từ chối.
 */
final readonly class ProductCustoms
{
    public function __construct(
        public ?string $hsCode = null,
        public ?string $originCountry = null,
        public ?string $description = null,
    ) {}

    /**
     * @return array{hs_code: list<mixed>, origin_country: list<mixed>, description: list<mixed>}
     */
    public static function rules(): array
    {
        return [
            'hs_code' => ['nullable', 'string', 'regex:/^\d{6,10}$/'],
            'origin_country' => ['nullable', 'string', Rule::in(Countries::codes())],
            // In lên chứng từ hải quan nên chỉ nhận chữ không dấu.
            'description' => ['nullable', 'string', 'max:255', 'ascii'],
        ];
    }

    /** Mã HS hay viết có dấu chấm (6204.43.40): lưu chữ số. */
    public static function normalizeHsCode(string $value): string
    {
        return str_replace(['.', ' '], '', $value);
    }

    public function isEmpty(): bool
    {
        return $this->hsCode === null && $this->originCountry === null && $this->description === null;
    }

    /** Ô để trống (null) lấy dữ liệu sản phẩm đang có. */
    public function filledFrom(Product $product): self
    {
        return new self($this->hsCode ?? $product->hs_code, $this->originCountry ?? $product->origin_country, $this->description ?? $product->customs_description);
    }

    /** Có ô nào khác dữ liệu sản phẩm đang có không (ô để trống không tính). */
    public function changes(Product $product): bool
    {
        return $this->filledFrom($product)->columns() !== (new self)->filledFrom($product)->columns();
    }

    /**
     * @return array{hs_code: string|null, origin_country: string|null, customs_description: string|null}
     */
    public function columns(): array
    {
        return ['hs_code' => $this->hsCode, 'origin_country' => $this->originCountry, 'customs_description' => $this->description];
    }
}
